<?php

namespace App\Http\Controllers;

use App\Support\BorrowRequestScopes;
use App\Support\EquipmentCreator;
use App\Support\EquipmentImporter;
use App\Support\ActivityLog;
use App\EquipmentStock;
use App\Support\QrCodeSvg;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EquipmentController
{
    private const FIELDS = [
        'name' => 'required|string|max:255',
        'category_id' => 'nullable|integer|min:1',
        'specification' => 'nullable|string|max:5000',
    ];

    public function index(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $filter = $request->validate(['q' => 'nullable|string|max:255', 'room' => 'nullable|integer|min:1', 'category' => 'nullable|integer|min:1']);
        $rows = EquipmentStock::byLocation();
        if (isset($filter['q'])) {
            $rows->where(function ($query) use ($filter) {
                $query->whereLike('e.name', '%'.$filter['q'].'%')->orWhereLike('e.code', '%'.$filter['q'].'%')
                    ->orWhere('e.qr_code', $filter['q']);
            });
        }
        if (isset($filter['room'])) {
            $rows->where('r.id', $filter['room']);
        }
        if (isset($filter['category'])) {
            $rows->where('e.category_id', $filter['category']);
        }
        $items = $rows->get();
        $summary = [
            'types' => $items->pluck('code')->unique()->count(),
            'ready' => (int) $items->sum('ready'),
            'loaned' => (int) $items->sum('loaned'),
            'maintenance' => (int) $items->sum('maintenance'),
        ];
        $page = LengthAwarePaginator::resolveCurrentPage();
        $groups = $items->groupBy('id')->values();
        $pageRows = new LengthAwarePaginator($groups->forPage($page, 20)->values(), $groups->count(), 20, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
        return view('equipment.index', [
            'rows' => $pageRows,
            'summary' => $summary,
            'rooms' => DB::table('rooms')->orderBy('name')->get(),
            'filterCategories' => DB::table('equipment_categories')->orderBy('name')->get(['id', 'name']),
            'categories' => $this->categoryOptions(),
            'locations' => $this->activeLocations(),
            'createToken' => (string) Str::ulid(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        return view('equipment.form', ['equipment' => null, 'token' => (string) Str::ulid(), 'locations' => $this->activeLocations(), 'categories' => $this->categoryOptions()]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $isModal = $request->input('create_mode') === 'modal';
        $validator = Validator::make($request->all(), self::FIELDS + [
            'token' => 'required|ulid', 'location_id' => 'required|integer|min:1',
            'quantity' => 'required|integer|min:0|max:4294967295',
        ], $this->fieldMessages());
        if ($validator->fails()) {
            if ($isModal) {
                return redirect($this->modalReturnUrl($request))
                    ->withErrors($validator)
                    ->withInput($request->except('token'))
                    ->with('_equipment_modal', 'create');
            }
            throw new ValidationException($validator);
        }
        $data = $validator->validated();
        $code = 'TB-'.strtoupper($data['token']);
        try {
            $id = DB::transaction(function () use ($request, $data, $code) {
                $location = DB::table('locations as l')->join('rooms as r', 'r.id', '=', 'l.room_id')
                    ->where('l.id', $data['location_id'])->where('l.is_active', true)->where('r.is_active', true)
                    ->lockForUpdate()->first(['l.id']);
                if (!$location) {
                    throw ValidationException::withMessages(['location_id' => 'Vị trí đã ngừng sử dụng hoặc không tồn tại.']);
                }
                $this->ensureUniqueName($data['name'], fn ($q) => $q->where('code', '!=', $code));
                $fields = $this->submittedFields($request);
                $this->ensureUsableCategory($fields['category_id'] ?? null);

                return EquipmentCreator::create($fields, $code, $location->id, (int) $data['quantity'], $request->user()->id);
            });
        } catch (ValidationException $e) {
            if ($isModal) {
                return redirect($this->modalReturnUrl($request))
                    ->withErrors($e->errors())
                    ->withInput($request->except('token'))
                    ->with('_equipment_modal', 'create');
            }
            throw $e;
        } catch (UniqueConstraintViolationException $e) {
            $existing = DB::table('equipment_types')->where('code', $code)->first();
            if (!$existing) {
                throw $e;
            }
            $submitted = $this->submittedFields($request);
            $initialLocationId = null;
            $initialQuantity = null;
            $createLog = DB::table('activity_logs')
                ->where('subject_type', 'equipment_type')
                ->where('subject_id', $existing->id)
                ->where('action', 'create')
                ->orderBy('id')
                ->first(['details_json']);
            if ($createLog && $createLog->details_json !== null) {
                $details = json_decode((string) $createLog->details_json, true);
                if (is_array($details) && array_key_exists('location_id', $details) && array_key_exists('quantity', $details)) {
                    $initialLocationId = (int) $details['location_id'];
                    $initialQuantity = (int) $details['quantity'];
                }
            }
            if ($initialLocationId === null || $initialQuantity === null) {
                $opening = DB::table('stock_movements as sm')
                    ->join('stock_balances as sb', 'sb.id', '=', 'sm.to_balance_id')
                    ->where('sm.idempotency_key', 'opening-'.$code)
                    ->first(['sb.location_id', 'sm.quantity']);
                if ($opening) {
                    $initialLocationId = (int) $opening->location_id;
                    $initialQuantity = (int) $opening->quantity;
                } else {
                    $balance = DB::table('stock_balances')
                        ->where('equipment_type_id', $existing->id)
                        ->orderBy('id')
                        ->first(['location_id', 'quantity']);
                    if ($balance) {
                        $initialLocationId = (int) $balance->location_id;
                        $initialQuantity = (int) $balance->quantity;
                    }
                }
            }
            $samePayload = $existing->name === ($submitted['name'] ?? null)
                && $existing->category_id === ($submitted['category_id'] ?? null)
                && $existing->specification === ($submitted['specification'] ?? null)
                && $initialLocationId !== null
                && $initialQuantity !== null
                && $initialLocationId === (int) $data['location_id']
                && $initialQuantity === (int) $data['quantity'];
            if (!$samePayload) {
                $redirect = redirect($isModal ? $this->modalReturnUrl($request) : '/equipment/create')
                    ->withErrors(['token' => 'Biểu mẫu cũ đã được ghi cho một loại thiết bị trước đó nên hệ thống giữ nguyên dữ liệu cũ. Vui lòng kiểm tra lại và gửi dưới dạng yêu cầu mới.'])
                    ->withInput($request->except('token'));
                return $isModal ? $redirect->with('_equipment_modal', 'create') : $redirect;
            }
            return redirect($isModal ? $this->modalReturnUrl($request) : '/equipment')
                ->with('status', 'Yêu cầu này đã được ghi trước đó.');
        }

        if ($isModal) {
            $returnUrl = $this->modalReturnUrl($request);
            $returnQuery = trim((string) $request->input('return_q', ''));
            $returnRoom = trim((string) $request->input('return_room', ''));
            $returnCategory = trim((string) $request->input('return_category', ''));
            $matchesFilter = $returnCategory === '' || $returnCategory === (string) ($data['category_id'] ?? '');
            if ($returnRoom !== '' && is_numeric($returnRoom)) {
                $locationRoomId = (int) DB::table('locations')->where('id', (int) $data['location_id'])->value('room_id');
                if ($locationRoomId !== (int) $returnRoom) {
                    $matchesFilter = false;
                }
            }
            if ($matchesFilter && $returnQuery !== '') {
                $created = DB::table('equipment_types')->where('id', $id)->first(['name', 'code', 'qr_code']);
                $needle = mb_strtolower($returnQuery);
                $matchesQuery = $created && (
                    str_contains(mb_strtolower((string) $created->name), $needle)
                    || str_contains(mb_strtolower((string) $created->code), $needle)
                    || (string) $created->qr_code === $returnQuery
                );
                if (!$matchesQuery) {
                    $matchesFilter = false;
                }
            }

            if (!$matchesFilter) {
                return redirect($returnUrl)
                    ->with('status', 'Đã lưu loại thiết bị mới (không thuộc bộ lọc hiện tại).')
                    ->with('status_link_url', '/equipment/'.$id)
                    ->with('status_link_label', 'Xem chi tiết thiết bị');
            }

            return redirect($returnUrl)->with('status', 'Đã thêm loại thiết bị.');
        }

        return redirect('/equipment/'.$id)->with('status', 'Đã thêm loại thiết bị.');
    }

    public function import(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $validator = Validator::make($request->all(), [
            'lines' => 'nullable|string|max:200000',
            'file' => 'nullable|file|max:512|mimes:csv,txt|extensions:csv',
        ], [], ['lines' => 'danh sách', 'file' => 'tệp CSV']);
        try {
            if ($validator->fails()) {
                throw ValidationException::withMessages(['import' => $validator->errors()->all()]);
            }
            $text = $request->hasFile('file')
                ? (string) file_get_contents($request->file('file')->getRealPath())
                : (string) $request->input('lines', '');
            $count = EquipmentImporter::import($text, $request->user()->id);
        } catch (ValidationException $e) {
            return redirect('/equipment')
                ->withErrors($e->errors())
                ->withInput($request->only('lines'))
                ->with('_equipment_modal', 'import');
        }

        return redirect('/equipment')->with('status', $count > 0 ? "Đã nhập {$count} loại thiết bị." : 'Danh sách này đã được nhập trước đó.');
    }

    public function importTemplate(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $place = DB::table('locations as l')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->orderBy('l.id')
            ->first(['r.code as room', 'l.code as location']);
        $category = DB::table('equipment_categories')->where('is_active', true)->orderBy('name')->value('name');

        return response()->streamDownload(function () use ($place, $category): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, EquipmentImporter::COLUMNS, ',', '"', '');
            if ($place) {
                fputcsv($stream, ['Thiết bị mẫu', $category, 'Thông số mẫu', $place->room, $place->location, 1], ',', '"', '');
            }
            fclose($stream);
        }, 'mau-nhap-thiet-bi.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $equipment = DB::table('equipment_types as e')
            ->leftJoin('equipment_categories as c', 'c.id', '=', 'e.category_id')
            ->where('e.id', $id)
            ->first(['e.*', 'c.name as category']);
        abort_unless($equipment, 404);
        $balanceIds = DB::table('stock_balances')->where('equipment_type_id', $id)->select('id');
        $openings = DB::table('stock_movements')
            ->where('event_kind', 'opening')
            ->whereIn('to_balance_id', $balanceIds)
            ->groupBy('to_balance_id')
            ->selectRaw('to_balance_id, SUM(quantity) AS opening_quantity');
        $history = DB::table('activity_logs as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->leftJoin('stock_balances as sb', function ($join) {
                $join->on('sb.id', '=', 'a.subject_id')->where('a.subject_type', 'stock_balance');
            })
            ->leftJoinSub($openings, 'op', function ($join) {
                $join->on('op.to_balance_id', '=', 'sb.id')->where('a.action', 'opening');
            })
            ->where(function ($query) use ($id, $balanceIds) {
                $query->where(fn ($q) => $q->where('a.subject_type', 'equipment_type')->where('a.subject_id', $id))
                    ->orWhere(fn ($q) => $q->where('a.subject_type', 'stock_balance')->whereIn('a.subject_id', $balanceIds));
            })
            ->orderByDesc('a.happened_at')
            ->orderByDesc('a.id')
            ->get([
                'a.action',
                'a.happened_at',
                'u.full_name',
                'a.details_json',
                'sb.location_id as balance_location_id',
                'op.opening_quantity',
            ]);
        $locationLabels = DB::table('locations as l')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->selectRaw("l.id, CONCAT(r.name, ' / ', l.name) AS label")
            ->pluck('label', 'l.id');
        $locations = DB::table('locations as l')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->orderBy('r.name')
            ->orderBy('l.name')
            ->get(['l.id', 'l.name', 'r.name as room']);
        $transferSources = DB::table('stock_balances as b')
            ->join('locations as l', 'l.id', '=', 'b.location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('b.equipment_type_id', $id)
            ->where('b.physical_condition', 'good')
            ->where('b.use_state', 'ready')
            ->where('b.quantity', '>', 0)
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->orderBy('r.name')
            ->orderBy('l.name')
            ->get(['l.id', 'l.name', 'r.name as room', 'b.quantity as ready']);
        return view('equipment.show', [
            'equipment' => $equipment,
            'rows' => EquipmentStock::byLocation()->where('e.id', $id)->get(),
            'history' => $history,
            'locationLabels' => $locationLabels,
            'locations' => $locations,
            'transferSources' => $transferSources,
            'retireSources' => DB::table('stock_balances as b')
                ->join('locations as l', 'l.id', '=', 'b.location_id')
                ->join('rooms as r', 'r.id', '=', 'l.room_id')
                ->where('b.equipment_type_id', $id)
                ->whereIn('b.use_state', ['ready', 'blocked'])
                ->where('b.quantity', '>', 0)
                ->orderBy('r.name')
                ->orderBy('l.name')
                ->get(['b.id', 'b.quantity', 'b.use_state', 'l.name', 'r.name as room']),
            'retireToken' => (string) Str::ulid(),
            'receiptToken' => (string) Str::ulid(),
            'transferToken' => (string) Str::ulid(),
            'categories' => $this->categoryOptions($equipment->category_id),
            'editToken' => $this->revision($equipment),
            'qrSvg' => QrCodeSvg::render((string) $equipment->qr_code, 136),
        ]);
    }

    public function toggle(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        $active = DB::transaction(function () use ($request, $id) {
            $equipment = DB::table('equipment_types')->where('id', $id)->lockForUpdate()->first();
            abort_unless($equipment, 404);
            $open = $equipment->is_active && DB::table('borrow_request_items as bri')
                ->join('borrow_requests as br', 'br.id', '=', 'bri.request_id')
                ->where('bri.equipment_type_id', $id)
                ->whereIn('br.status', ['submitted', 'approved', 'handed_over'])
                ->whereNotExists(fn ($confirmed) => BorrowRequestScopes::confirmedReturnExists($confirmed))
                ->exists();
            if ($open) {
                throw ValidationException::withMessages(['equipment' => 'Còn phiếu mượn chưa kết thúc nên chưa thể ngừng sử dụng.']);
            }
            DB::table('equipment_types')->where('id', $id)->update(['is_active' => !$equipment->is_active]);
            ActivityLog::record($request->user()->id, 'equipment_type', $id, $equipment->is_active ? 'deactivate' : 'activate', [], now('UTC'));

            return !$equipment->is_active;
        });

        return redirect('/equipment/'.$id)->with('status', $active ? 'Đã dùng lại loại thiết bị.' : 'Đã ngừng sử dụng loại thiết bị.');
    }

    public function printQr(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $filter = $request->validate([
            'equipment_type_id' => 'nullable|integer|min:1',
            'q' => 'nullable|string|max:255',
            'room' => 'nullable|integer|min:1',
            'category' => 'nullable|integer|min:1',
            'copies' => 'nullable|integer|min:1|max:24',
        ], [
            'copies.max' => 'Mỗi loại in tối đa 24 tem.',
            'copies.min' => 'Số tem mỗi loại phải từ 1.',
        ]);
        $copies = (int) ($filter['copies'] ?? 1);
        $types = DB::table('equipment_types as e')->orderBy('e.code');
        if (isset($filter['equipment_type_id'])) {
            $types->where('e.id', $filter['equipment_type_id']);
        } else {
            $types->where('e.is_active', true);
            if (isset($filter['q'])) {
                $types->where(function ($query) use ($filter) {
                    $query->whereLike('e.name', '%'.$filter['q'].'%')->orWhereLike('e.code', '%'.$filter['q'].'%')
                        ->orWhere('e.qr_code', $filter['q']);
                });
            }
            if (isset($filter['category'])) {
                $types->where('e.category_id', $filter['category']);
            }
            if (isset($filter['room'])) {
                $types->whereExists(function ($query) use ($filter) {
                    $query->selectRaw('1')
                        ->from('stock_balances as sb')
                        ->join('locations as l', 'l.id', '=', 'sb.location_id')
                        ->whereColumn('sb.equipment_type_id', 'e.id')
                        ->where('sb.quantity', '>', 0)
                        ->where('l.room_id', $filter['room']);
                });
            }
        }
        $types = $types->limit(200)->get(['e.id', 'e.code', 'e.name', 'e.qr_code']);
        abort_if(isset($filter['equipment_type_id']) && $types->isEmpty(), 404);

        $places = $types->isEmpty() ? collect() : DB::table('stock_balances as sb')
            ->join('locations as l', 'l.id', '=', 'sb.location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->whereIn('sb.equipment_type_id', $types->pluck('id'))
            ->when(isset($filter['room']), fn ($query) => $query->where('r.id', $filter['room']))
            ->groupBy('sb.equipment_type_id', 'r.name', 'l.name')
            ->orderByRaw('SUM(sb.quantity) DESC')
            ->get(['sb.equipment_type_id', 'r.name as room', 'l.name as location'])
            ->groupBy('equipment_type_id')
            ->map(fn ($rows) => $rows->first()->room.' / '.$rows->first()->location);

        $labels = [];
        foreach ($types as $type) {
            $svg = QrCodeSvg::render((string) $type->qr_code, 112, 'Tem QR '.$type->code);
            for ($i = 0; $i < $copies; $i++) {
                $labels[] = ['code' => $type->code, 'name' => $type->name, 'place' => $places->get($type->id), 'svg' => $svg];
            }
        }

        return view('equipment.qr-print', [
            'labels' => $labels,
            'typeCount' => $types->count(),
            'copies' => $copies,
            'filter' => array_filter(['equipment_type_id' => $filter['equipment_type_id'] ?? null, 'q' => $filter['q'] ?? null, 'room' => $filter['room'] ?? null, 'category' => $filter['category'] ?? null]),
        ]);
    }

    public function edit(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $equipment = DB::table('equipment_types')->find($id);
        abort_unless($equipment, 404);
        return view('equipment.form', ['equipment' => $equipment, 'token' => $this->revision($equipment), 'categories' => $this->categoryOptions($equipment->category_id)]);
    }

    public function update(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $isModal = $request->input('edit_mode') === 'modal';
        $validator = Validator::make($request->all(), self::FIELDS + ['token' => 'required|string|size:64'], $this->fieldMessages());
        if ($validator->fails()) {
            if ($isModal) {
                return redirect('/equipment/'.$id)
                    ->withErrors($validator)
                    ->withInput()
                    ->with('_equipment_modal', 'edit');
            }
            throw new ValidationException($validator);
        }
        $data = $validator->validated();
        try {
            DB::transaction(function () use ($request, $data, $id) {
                $equipment = DB::table('equipment_types')->where('id', $id)->lockForUpdate()->first();
                abort_unless($equipment, 404);
                if (!hash_equals($this->revision($equipment), $data['token'])) {
                    throw ValidationException::withMessages(['token' => 'Thông tin đã thay đổi. Mở lại biểu mẫu để xem bản mới nhất.']);
                }
                $this->ensureUniqueName($data['name'], fn ($q) => $q->where('id', '!=', $id));
                $changes = $this->submittedFields($request);
                if (($changes['category_id'] ?? null) !== $equipment->category_id) {
                    $this->ensureUsableCategory($changes['category_id'] ?? null);
                }
                $old = array_intersect_key((array) $equipment, $changes);
                if ($changes != $old) {
                    DB::table('equipment_types')->where('id', $id)->update($changes);
                    $this->log($id, $request->user()->id, 'update', ['before' => $old, 'after' => $changes]);
                }
            });
        } catch (ValidationException $e) {
            if ($isModal) {
                return redirect('/equipment/'.$id)
                    ->withErrors($e->errors())
                    ->withInput()
                    ->with('_equipment_modal', 'edit');
            }
            throw $e;
        }
        return redirect('/equipment/'.$id)->with('status', 'Đã lưu thông tin thiết bị.');
    }

    private function ensureUniqueName(string $name, callable $except): void
    {
        if (EquipmentCreator::nameTaken($name, $except)) {
            throw ValidationException::withMessages(['name' => 'Đã có loại thiết bị cùng tên.']);
        }
    }

    private function submittedFields(Request $request): array
    {
        $fields = $request->only(array_keys(self::FIELDS));
        if (isset($fields['category_id'])) {
            $fields['category_id'] = (int) $fields['category_id'];
        }

        return $fields;
    }

    private function ensureUsableCategory(?int $categoryId): void
    {
        if ($categoryId !== null && !DB::table('equipment_categories')->where('id', $categoryId)->where('is_active', true)->sharedLock()->exists()) {
            throw ValidationException::withMessages(['category_id' => 'Nhóm thiết bị đã ngừng sử dụng hoặc không tồn tại.']);
        }
    }

    private function categoryOptions(?int $currentId = null)
    {
        return DB::table('equipment_categories')
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $currentId))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private function fieldMessages(): array
    {
        return [
            'name.required' => 'Nhập tên loại thiết bị.',
            'name.string' => 'Tên loại thiết bị không hợp lệ.',
            'name.max' => 'Tên loại thiết bị tối đa 255 ký tự.',
            'category_id.integer' => 'Nhóm thiết bị không hợp lệ.',
            'category_id.min' => 'Nhóm thiết bị không hợp lệ.',
            'specification.string' => 'Thông số không hợp lệ.',
            'specification.max' => 'Thông số tối đa 5000 ký tự.',
            'location_id.required' => 'Chọn vị trí lưu giữ.',
            'location_id.integer' => 'Vị trí lưu giữ không hợp lệ.',
            'location_id.min' => 'Vị trí lưu giữ không hợp lệ.',
            'quantity.required' => 'Nhập số lượng nguyên từ 0 trở lên.',
            'quantity.integer' => 'Nhập số lượng nguyên từ 0 trở lên.',
            'quantity.min' => 'Nhập số lượng nguyên từ 0 trở lên.',
            'quantity.max' => 'Số lượng không được vượt quá 4294967295.',
            'token.required' => 'Biểu mẫu không hợp lệ hoặc đã hết hạn.',
            'token.ulid' => 'Biểu mẫu không hợp lệ hoặc đã hết hạn.',
            'token.string' => 'Biểu mẫu không hợp lệ hoặc đã hết hạn.',
            'token.size' => 'Biểu mẫu không hợp lệ hoặc đã hết hạn.',
        ];
    }

    private function revision(object $equipment): string
    {
        return hash('sha256', json_encode([$equipment->name, $equipment->category_id, $equipment->specification], JSON_THROW_ON_ERROR));
    }

    private function log(int $id, int $actorId, string $action, array $details): void
    {
        ActivityLog::record(
            $actorId,
            'equipment_type',
            $id,
            $action,
            $details,
            now('UTC')
        );
    }

    private function activeLocations()
    {
        return DB::table('locations as l')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->orderBy('r.name')
            ->orderBy('l.name')
            ->get(['l.id', 'l.name', 'r.name as room']);
    }

    private function modalReturnUrl(Request $request): string
    {
        $params = array_filter([
            'q' => $request->input('return_q'),
            'room' => $request->input('return_room'),
            'category' => $request->input('return_category'),
        ], fn ($value) => is_string($value) && trim($value) !== '');

        return $params === [] ? '/equipment' : '/equipment?'.http_build_query($params);
    }
}
