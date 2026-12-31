<?php

namespace App\Http\Controllers;

use App\Support\BorrowLimit;
use App\Support\BorrowRequestScopes;
use App\Support\ExpectedReturns;
use App\Support\LocalTime;
use App\Support\StockLedger;
use App\Support\ActivityLog;
use App\Support\BorrowActivityFormatter;
use App\Support\WebNotifier;
use App\Support\BorrowRequestStatus;
use App\Support\MailQueue;
use App\Support\ReportableHandoverItems;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Illuminate\Support\defer;

class BorrowingController
{
    public function create(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $isPersonal = $this->isPersonalContext($request);
        if (BorrowLimit::status($user)['blocked']) {
            return redirect()->route('appeals.create');
        }
        $debtRequestIds = BorrowLimit::openDebtRequestIds((int) $user->id);
        if ($debtRequestIds !== []) {
            return redirect()->route($isPersonal || !$user->canManageEquipment() ? 'personal.borrowing.show' : 'borrowing.show', $debtRequestIds[0])
                ->withErrors(['request' => BorrowLimit::debtMessage($debtRequestIds)]);
        }

        $items = [['equipment_type_id' => '', 'source_location_id' => '', 'quantity' => 1]];
        $requestedEquipmentTypeId = $request->query('equipment_type_id');
        if (is_string($requestedEquipmentTypeId) && ctype_digit($requestedEquipmentTypeId)
            && DB::table('equipment_types')->where('id', (int) $requestedEquipmentTypeId)->where('is_active', true)->exists()) {
            $items[0]['equipment_type_id'] = (string) (int) $requestedEquipmentTypeId;
        }

        $defaults = [];
        $repeatWarning = null;
        $fromRequestId = $request->query('from_request_id');
        if (is_string($fromRequestId) && ctype_digit($fromRequestId)) {
            $source = DB::table('borrow_requests')->where('id', (int) $fromRequestId)->first(['id', 'borrower_id', 'purpose', 'usage_room_id']);
            $canViewAll = !$isPersonal && $user->canManageEquipment();
            if ($source && ($canViewAll || (int) $source->borrower_id === (int) $user->id)) {
                $sourceItems = DB::table('borrow_request_items as bri')
                    ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
                    ->join('locations as l', 'l.id', '=', 'bri.source_location_id')
                    ->join('rooms as r', 'r.id', '=', 'l.room_id')
                    ->where('bri.request_id', $source->id)
                    ->orderBy('bri.id')
                    ->get(['bri.equipment_type_id', 'bri.source_location_id', 'bri.quantity', 'e.name', 'e.is_active as type_active', 'l.is_active as location_active', 'r.is_active as room_active']);
                [$kept, $skipped] = $sourceItems->partition(fn ($item) => $item->type_active && $item->location_active && $item->room_active);
                $defaults['purpose'] = $source->purpose;
                if ($source->usage_room_id && DB::table('rooms')->where('id', $source->usage_room_id)->where('is_active', true)->exists()) {
                    $defaults['usage_room_id'] = (int) $source->usage_room_id;
                }
                if ($kept->isNotEmpty()) {
                    $items = $kept->map(fn ($item) => [
                        'equipment_type_id' => (int) $item->equipment_type_id,
                        'source_location_id' => (int) $item->source_location_id,
                        'quantity' => (int) $item->quantity,
                    ])->values()->all();
                }
                if ($skipped->isNotEmpty()) {
                    $repeatWarning = 'Đã bỏ qua thiết bị hoặc vị trí đã ngừng hoạt động: '.$skipped->pluck('name')->unique()->implode(', ').'.';
                }
            }
        }

        return $this->borrowingForm($request, $items, $defaults, $repeatWarning, null);
    }

    public function edit(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $borrowRequest = DB::table('borrow_requests')->where('id', $id)->where('borrower_id', $user->id)->first();
        abort_unless($borrowRequest, 404, 'Không tìm thấy phiếu mượn.');
        if ($borrowRequest->status !== 'submitted') {
            return redirect()->route($this->isPersonalContext($request) ? 'personal.borrowing.show' : 'borrowing.show', $id)
                ->withErrors(['status' => 'Phiếu đã được xử lý nên không sửa được nữa.']);
        }

        $local = fn ($value) => $value ? Carbon::parse($value, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i') : '';
        $defaults = [
            'pickup_at' => $local($borrowRequest->pickup_at),
            'due_at' => $local($borrowRequest->due_at),
            'purpose' => $borrowRequest->purpose,
            'usage_room_id' => $borrowRequest->usage_room_id ? (int) $borrowRequest->usage_room_id : '',
            'session_start_at' => $local($borrowRequest->session_start_at),
            'session_end_at' => $local($borrowRequest->session_end_at),
        ];
        $items = DB::table('borrow_request_items')
            ->where('request_id', $id)
            ->orderBy('id')
            ->get(['equipment_type_id', 'source_location_id', 'quantity'])
            ->map(fn ($item) => [
                'equipment_type_id' => (int) $item->equipment_type_id,
                'source_location_id' => (int) $item->source_location_id,
                'quantity' => (int) $item->quantity,
            ])
            ->all();

        return $this->borrowingForm($request, $items, $defaults, null, $borrowRequest);
    }

    public function update(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $showRoute = $this->isPersonalContext($request) ? 'personal.borrowing.show' : 'borrowing.show';
        abort_unless(DB::table('borrow_requests')->where('id', $id)->where('borrower_id', $user->id)->exists(), 404, 'Không tìm thấy phiếu mượn.');

        $input = $this->validateBorrowInput($request, false);

        $updated = DB::transaction(function () use ($id, $user, $input) {
            $current = DB::table('borrow_requests')->where('id', $id)->lockForUpdate()->first(['status', 'borrower_id']);
            if (!$current || $current->status !== 'submitted' || (int) $current->borrower_id !== (int) $user->id) {
                return false;
            }
            $this->assertBorrowResources($input);

            $now = now('UTC');
            DB::table('borrow_requests')->where('id', $id)->update([
                'pickup_at' => $input['pickup_at'],
                'due_at' => $input['due_at'],
                'purpose' => $input['data']['purpose'],
                'purpose_confirmed_at' => $now,
                'usage_room_id' => $input['usage_room_id'],
                'session_start_at' => $input['session_start_at'],
                'session_end_at' => $input['session_end_at'],
            ]);
            DB::table('borrow_request_items')->where('request_id', $id)->delete();
            DB::table('borrow_request_items')->insert(array_map(fn ($line) => [
                'request_id' => $id,
                'equipment_type_id' => $line['equipment_type_id'],
                'source_location_id' => $line['source_location_id'],
                'quantity' => $line['quantity'],
            ], array_values($input['lines'])));
            $this->logBorrowingAction((int) $user->id, $id, 'update', [
                'purpose' => $input['data']['purpose'],
                'usage_room_id' => $input['usage_room_id'],
                'item_count' => count($input['lines']),
            ], $now);

            return true;
        });

        if (!$updated) {
            return redirect()->route($showRoute, $id)
                ->withErrors(['status' => 'Phiếu vừa được nhân viên xử lý nên không sửa được nữa. Xem lại trạng thái phiếu.']);
        }

        return redirect()->route($showRoute, $id)->with('status', 'Đã cập nhật phiếu mượn.');
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $isPersonal = $this->isPersonalContext($request);

        $input = $this->validateBorrowInput($request, true);
        $data = $input['data'];
        $linesByPair = $input['lines'];
        $token = strtoupper($data['token']);
        $pickupAt = $input['pickup_at'];
        $dueAt = $input['due_at'];
        $usageRoomId = $input['usage_room_id'];
        $sessionStartAt = $input['session_start_at'];
        $sessionEndAt = $input['session_end_at'];
        $fingerprintItems = array_map(fn ($line) => [
            'equipment_type_id' => $line['equipment_type_id'],
            'source_location_id' => $line['source_location_id'],
            'quantity' => $line['quantity'],
        ], array_values($linesByPair));
        $payloadFingerprint = hash('sha256', json_encode([
            'pickup_at' => $pickupAt->format('Y-m-d H:i:s'),
            'due_at' => $dueAt->format('Y-m-d H:i:s'),
            'purpose' => $data['purpose'],
            'usage_room_id' => $usageRoomId,
            'session_start_at' => $sessionStartAt->format('Y-m-d H:i:s'),
            'session_end_at' => $sessionEndAt->format('Y-m-d H:i:s'),
            'items' => $fingerprintItems,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        [$requestId, $alreadySubmitted, $idempotencyError] = DB::transaction(function () use (
            $user,
            $data,
            $linesByPair,
            $pickupAt,
            $dueAt,
            $token,
            $payloadFingerprint,
            $input,
            $usageRoomId,
            $sessionStartAt,
            $sessionEndAt
        ) {
            $lockedUser = DB::table('users')
                ->where('id', $user->id)
                ->lockForUpdate()
                ->first(['id']);
            abort_unless($lockedUser, 403);

            $existingSubmission = DB::table('activity_logs')
                ->where('actor_id', $user->id)
                ->where('subject_type', 'borrow_request')
                ->where('action', 'submit')
                ->where('details_json->token', $token)
                ->first(['subject_id', 'details_json']);

            if ($existingSubmission) {
                $details = json_decode((string) $existingSubmission->details_json, true, 512, JSON_THROW_ON_ERROR);
                if (!hash_equals((string) ($details['payload_hash'] ?? ''), $payloadFingerprint)) {
                    return [
                        null,
                        false,
                        'Mã yêu cầu này đã được dùng cho nội dung khác. Hệ thống giữ nguyên phiếu cũ; hãy gửi lại bằng biểu mẫu mới.',
                    ];
                }

                return [(int) $existingSubmission->subject_id, true, null];
            }

            BorrowLimit::assertCanCreate($user);
            $this->assertBorrowResources($input);

            $now = now('UTC');
            $requestId = DB::table('borrow_requests')->insertGetId([
                'borrower_id' => $user->id,
                'pickup_at' => $pickupAt,
                'due_at' => $dueAt,
                'purpose' => $data['purpose'],
                'purpose_confirmed_at' => $now,
                'usage_room_id' => $usageRoomId,
                'session_start_at' => $sessionStartAt,
                'session_end_at' => $sessionEndAt,
                'status' => 'submitted',
                'submitted_at' => $now,
            ]);

            $items = [];
            foreach ($linesByPair as $line) {
                $items[] = [
                    'request_id' => $requestId,
                    'equipment_type_id' => $line['equipment_type_id'],
                    'source_location_id' => $line['source_location_id'],
                    'quantity' => $line['quantity'],
                ];
            }
            DB::table('borrow_request_items')->insert($items);

            ActivityLog::record(
                $user->id,
                'borrow_request',
                $requestId,
                'submit',
                [
                    'token' => $token,
                    'payload_hash' => $payloadFingerprint,
                ],
                $now
            );

            return [$requestId, false, null];
        });

        if ($idempotencyError !== null) {
            return redirect()->route($isPersonal ? 'personal.borrowing.create' : 'borrowing.create')
                ->withErrors(['token' => $idempotencyError])
                ->withInput($request->except(['token', '_token']));
        }
        if ($alreadySubmitted) {
            return redirect()->route($isPersonal ? 'personal.borrowing.show' : 'borrowing.show', $requestId)
                ->with('status', 'Yêu cầu này đã được ghi nhận trước đó.');
        }

        return redirect()->route($isPersonal ? 'personal.borrowing.index' : 'borrowing.index')
            ->with('status', 'Đã gửi phiếu đăng ký mượn thiết bị.');
    }

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $isPersonal = $this->isPersonalContext($request);
        $canViewAll = !$isPersonal && $user->canManageEquipment();
        $filters = $request->validate([
            'q' => 'nullable|string|max:255',
            'status' => 'nullable|in:submitted,approved,handed_over,debt,returned,overdue,rejected,cancelled',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
        $now = now('UTC');

        $scopedRequests = function () use ($canViewAll, $user) {
            $query = DB::table('borrow_requests as br');
            if (!$canViewAll) {
                $query->where('br.borrower_id', $user->id);
            }
            return $query;
        };

        $openLoans = function () use ($scopedRequests) {
            return $scopedRequests()
                ->where('br.status', 'handed_over')
                ->whereExists(function ($handover) {
                    $handover->selectRaw('1')
                        ->from('handovers as open_handover')
                        ->whereColumn('open_handover.request_id', 'br.id');
                })
                ->whereNotExists(function ($confirmedReturn) {
                    $confirmedReturn->selectRaw('1')
                        ->from('handovers as return_handover')
                        ->join('return_records as confirmed_record', 'confirmed_record.handover_id', '=', 'return_handover.id')
                        ->whereColumn('return_handover.request_id', 'br.id')
                        ->where('confirmed_record.status', 'confirmed');
                });
        };

        $pendingCount = $scopedRequests()->where('br.status', 'submitted')->count('br.id');
        $approvedCount = $scopedRequests()->where('br.status', 'approved')->count('br.id');
        $onTimePendingReturnCount = $scopedRequests()
            ->where('br.status', 'handed_over')
            ->whereExists(function ($onTimeReturn) {
                $onTimeReturn->selectRaw('1')
                    ->from('handovers as timely_handover')
                    ->join('return_records as timely_record', 'timely_record.handover_id', '=', 'timely_handover.id')
                    ->whereColumn('timely_handover.request_id', 'br.id')
                    ->where('timely_record.status', 'requested')
                    ->whereColumn('timely_record.requested_at', '<=', 'br.due_at');
            })
            ->count('br.id');
        $returnedCount = $scopedRequests()
            ->whereExists(fn ($finished) => BorrowRequestScopes::finishedReturnExists($finished))
            ->count('br.id');
        $debtCount = $scopedRequests()
            ->whereExists(fn ($debt) => BorrowRequestScopes::openDebtExists($debt))
            ->count('br.id');
        $activeCount = $openLoans()->where('br.due_at', '>=', $now)->count('br.id');
        $overdueCount = BorrowRequestScopes::overdue($scopedRequests(), $now)->count('br.id');

        $pendingReturns = null;
        if ($canViewAll) {
            $pendingReturns = DB::table('return_records as rr')
                ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
                ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
                ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
                ->join('roles as borrower_role', 'borrower_role.id', '=', 'borrower.role_id')
                ->join('users as requester', 'requester.id', '=', 'rr.requested_by')
                ->where('rr.status', 'requested')
                ->orderBy('rr.requested_at')
                ->orderBy('rr.id')
                ->paginate(10, [
                    'rr.id',
                    'h.id as handover_id',
                    'br.id as request_id',
                    'br.due_at',
                    'rr.requested_at',
                    'borrower.full_name as borrower_name',
                    'borrower_role.code as borrower_role_code',
                    'requester.full_name as requester_name',
                ], 'returns_page')
                ->withQueryString();

            $handoverIds = $pendingReturns->getCollection()->pluck('handover_id');
            $returnItemsByHandover = $handoverIds->isEmpty()
                ? collect()
                : DB::table('handover_items as hi')
                    ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                    ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
                    ->join('locations as l', 'l.id', '=', 'bri.source_location_id')
                    ->whereIn('hi.handover_id', $handoverIds)
                    ->orderBy('e.name')
                    ->get([
                        'hi.handover_id',
                        'e.name as equipment_name',
                        'l.name as location_name',
                        'hi.quantity',
                    ])
                    ->groupBy('handover_id');

            foreach ($pendingReturns as $pendingReturn) {
                $pendingReturn->items = $returnItemsByHandover->get($pendingReturn->handover_id, collect());
            }
        }

        $query = $scopedRequests()
            ->leftJoin('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->leftJoin('roles as borrower_role', 'borrower_role.id', '=', 'borrower.role_id')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'br.reviewed_by')
            ->leftJoin('handovers as h', 'h.request_id', '=', 'br.id')
            ->leftJoin('users as handover_actor', 'handover_actor.id', '=', 'h.handed_by')
            ->leftJoin('return_records as rr', 'rr.handover_id', '=', 'h.id')
            ->leftJoin('borrow_debts as bd', 'bd.return_record_id', '=', 'rr.id')
            ->leftJoin('users as return_receiver', 'return_receiver.id', '=', 'rr.received_by')
            ->select([
                'br.id',
                'br.borrower_id',
                'br.submitted_at',
                'br.pickup_at',
                'br.due_at',
                'br.purpose',
                'br.status',
                'br.reviewed_at',
                'br.rejection_reason',
                'borrower.full_name as borrower_name',
                'borrower_role.code as borrower_role_code',
                'reviewer.full_name as reviewer_name',
                'h.handed_at',
                'handover_actor.full_name as handed_by_name',
                'return_receiver.full_name as received_by_name',
                'rr.status as return_status',
                'rr.requested_at as return_requested_at',
                'rr.received_at',
                'bd.due_date as debt_due_date',
                'bd.settled_at as debt_settled_at',
            ])
            ->orderByDesc('br.submitted_at')
            ->orderByDesc('br.id');

        if (!empty($filters['q'])) {
            $keyword = '%'.ltrim(trim($filters['q']), '#').'%';
            $query->where(function ($search) use ($keyword) {
                $search->whereLike('borrower.full_name', $keyword)
                    ->orWhereRaw('CAST(br.id AS CHAR) LIKE ?', [$keyword])
                    ->orWhereExists(function ($equipment) use ($keyword) {
                        $equipment->selectRaw('1')
                            ->from('borrow_request_items as search_item')
                            ->join('equipment_types as search_equipment', 'search_equipment.id', '=', 'search_item.equipment_type_id')
                            ->whereColumn('search_item.request_id', 'br.id')
                            ->where(fn ($match) => $match->whereLike('search_equipment.name', $keyword)
                                ->orWhereLike('search_equipment.code', $keyword));
                    });
            });
        }

        if (!empty($filters['from'])) {
            $query->where(
                'br.submitted_at',
                '>=',
                Carbon::parse($filters['from'], 'Asia/Ho_Chi_Minh')->startOfDay()->utc()
            );
        }
        if (!empty($filters['to'])) {
            $query->where(
                'br.submitted_at',
                '<',
                Carbon::parse($filters['to'], 'Asia/Ho_Chi_Minh')->addDay()->startOfDay()->utc()
            );
        }

        if (!empty($filters['status'])) {
            switch ($filters['status']) {
                case 'submitted':
                case 'approved':
                case 'rejected':
                case 'cancelled':
                    $query->where('br.status', $filters['status']);
                    break;
                case 'handed_over':
                    $query->where('br.status', 'handed_over')
                        ->whereNotNull('h.id')
                        ->whereNotExists(function ($confirmedReturn) {
                            $confirmedReturn->selectRaw('1')
                                ->from('return_records as confirmed_record')
                                ->whereColumn('confirmed_record.handover_id', 'h.id')
                                ->where('confirmed_record.status', 'confirmed');
                        })
                        ->where('br.due_at', '>=', $now);
                    break;
                case 'overdue':
                    BorrowRequestScopes::overdue($query, $now);
                    break;
                case 'debt':
                    $query->whereNotNull('bd.id')->whereNull('bd.settled_at');
                    break;
                case 'returned':
                    $query->where('rr.status', 'confirmed')
                        ->where(fn ($finished) => $finished->whereNull('bd.id')->orWhereNotNull('bd.settled_at'));
                    break;
            }
        }

        $requests = $query->paginate(15)->withQueryString();
        $requestIds = $requests->getCollection()->pluck('id');
        $itemsByRequest = $requestIds->isEmpty()
            ? collect()
            : DB::table('borrow_request_items as bri')
                ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
                ->join('locations as l', 'l.id', '=', 'bri.source_location_id')
                ->join('rooms as room', 'room.id', '=', 'l.room_id')
                ->whereIn('bri.request_id', $requestIds)
                ->orderBy('e.name')
                ->get([
                    'bri.request_id',
                    'e.code',
                    'e.name',
                    'l.name as location_name',
                    'room.name as room_name',
                    'bri.quantity',
                ])
                ->groupBy('request_id');

        foreach ($requests as $borrowRequest) {
            $this->applyStatusLabel($borrowRequest, $now);
            $borrowRequest->items = $itemsByRequest->get($borrowRequest->id, collect());
        }

        return view('borrowing.index', [
            'pendingAppeals' => $canViewAll ? DB::table('borrow_appeals')->where('status', 'pending')->count() : 0,
            'requests' => $requests,
            'filters' => $filters,
            'pendingCount' => $pendingCount,
            'approvedCount' => $approvedCount,
            'onTimePendingReturnCount' => $onTimePendingReturnCount,
            'activeCount' => $activeCount,
            'returnedCount' => $returnedCount,
            'debtCount' => $debtCount,
            'overdueCount' => $overdueCount,
            'canViewAll' => $canViewAll,
            'pendingReturns' => $pendingReturns,
            'useBorrowerLayout' => $isPersonal || !$user->canManageEquipment(),
            'borrowingRoutePrefix' => $isPersonal || !$user->canManageEquipment() ? 'personal.borrowing.' : 'borrowing.',
            'maintenanceRoutePrefix' => $isPersonal || !$user->canManageEquipment() ? 'personal.maintenance.' : 'maintenance.',
        ]);
    }

    public function availability(Request $request)
    {
        abort_unless($request->user()->canAccessBorrowing(), 403);
        $data = $request->validate([
            'pickup_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'due_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:pickup_at'],
            'exclude' => ['nullable', 'integer', 'min:1'],
        ]);
        $utc = fn (string $value) => Carbon::createFromFormat('Y-m-d\TH:i', $value, 'Asia/Ho_Chi_Minh')->utc()->format('Y-m-d H:i:s');
        $pickupAt = $utc($data['pickup_at']);
        $dueAt = $utc($data['due_at']);

        $approved = DB::table('borrow_request_items as bri')
            ->join('borrow_requests as br', 'br.id', '=', 'bri.request_id')
            ->where('br.status', 'approved')
            ->where('br.pickup_at', '<', $dueAt)
            ->where('br.due_at', '>', $pickupAt)
            ->when($data['exclude'] ?? null, fn ($query, $exclude) => $query->where('br.id', '<>', $exclude))
            ->get(['bri.equipment_type_id', 'bri.source_location_id', 'bri.quantity', 'br.pickup_at', 'br.due_at'])
            ->groupBy(fn ($row) => $row->equipment_type_id.':'.$row->source_location_id);

        $readyByPair = $this->readyByPair();
        $expectedReturns = ExpectedReturns::byPair($pickupAt, now('UTC'));
        $pairs = array_unique(array_merge(array_keys($readyByPair), array_keys($expectedReturns)));

        $free = [];
        foreach ($pairs as $pair) {
            $available = ($readyByPair[$pair] ?? 0) + ($expectedReturns[$pair] ?? 0);
            $free[$pair] = max(0, $available - $this->peakApprovedQuantity($approved->get($pair, []), $pickupAt, $dueAt));
        }

        return response()->json((object) $free);
    }

    public function approve(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canManageEquipment(), 403);

        DB::transaction(function () use ($user, $id) {
            $borrowRequest = DB::table('borrow_requests')
                ->where('id', $id)
                ->lockForUpdate()
                ->first(['id', 'borrower_id', 'pickup_at', 'due_at', 'status']);
            abort_unless($borrowRequest, 404);
            abort_if((int) $borrowRequest->borrower_id === (int) $user->id, 403, 'Bạn không thể tự duyệt phiếu mượn của mình.');

            if ($borrowRequest->status !== 'submitted') {
                throw ValidationException::withMessages([
                    'request' => 'Phiếu không còn ở trạng thái chờ xét duyệt.',
                ]);
            }

            $now = now('UTC');
            if (Carbon::parse($borrowRequest->due_at, 'UTC')->lte($now)) {
                throw ValidationException::withMessages([
                    'request' => 'Phiếu đã qua hạn trả nên không duyệt được. Hãy từ chối phiếu.',
                ]);
            }

            $items = DB::table('borrow_request_items')
                ->where('request_id', $id)
                ->orderBy('equipment_type_id')
                ->orderBy('source_location_id')
                ->lockForUpdate()
                ->get(['equipment_type_id', 'source_location_id', 'quantity']);
            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'request' => 'Phiếu chưa có thiết bị nên không thể duyệt.',
                ]);
            }
            $this->lockActiveBorrowingResources($items);

            $expectedReturns = ExpectedReturns::byPair($borrowRequest->pickup_at, $now);
            $capacityDetails = [];
            foreach ($items as $item) {
                $balance = DB::table('stock_balances')
                    ->where('equipment_type_id', $item->equipment_type_id)
                    ->where('location_id', $item->source_location_id)
                    ->where('physical_condition', 'good')
                    ->where('use_state', 'ready')
                    ->lockForUpdate()
                    ->first(['quantity']);
                $pair = $item->equipment_type_id.':'.$item->source_location_id;
                $availableQuantity = (int) ($balance->quantity ?? 0) + ($expectedReturns[$pair] ?? 0);

                $approvedRequests = DB::table('borrow_request_items as bri')
                    ->join('borrow_requests as br', 'br.id', '=', 'bri.request_id')
                    ->where('br.status', 'approved')
                    ->where('br.id', '<>', $id)
                    ->where('br.pickup_at', '<', $borrowRequest->due_at)
                    ->where('br.due_at', '>', $borrowRequest->pickup_at)
                    ->where('bri.equipment_type_id', $item->equipment_type_id)
                    ->where('bri.source_location_id', $item->source_location_id)
                    ->lockForUpdate()
                    ->get(['br.id', 'br.pickup_at', 'br.due_at', 'bri.quantity']);
                $peakApprovedQuantity = $this->peakApprovedQuantity(
                    $approvedRequests,
                    $borrowRequest->pickup_at,
                    $borrowRequest->due_at
                );

                if ($peakApprovedQuantity + (int) $item->quantity > $availableQuantity) {
                    $equipmentName = DB::table('equipment_types')->where('id', $item->equipment_type_id)->value('name');
                    $place = DB::table('locations as l')
                        ->join('rooms as r', 'r.id', '=', 'l.room_id')
                        ->where('l.id', $item->source_location_id)
                        ->first(['r.name as room', 'l.name']);
                    $others = $approvedRequests->pluck('id')->unique()->sort()->map(fn ($other) => '#'.$other)->implode(', ');

                    throw ValidationException::withMessages([
                        'request' => 'Không đủ thiết bị sẵn sàng trong khoảng thời gian mượn. '
                            .$equipmentName.' ở '.$place->room.' / '.$place->name.' còn '.$availableQuantity
                            .', đã hẹn '.$peakApprovedQuantity.($others === '' ? '' : ' (phiếu '.$others.')')
                            .', phiếu này cần '.(int) $item->quantity.'.',
                    ]);
                }

                $capacityDetails[] = [
                    'equipment_type_id' => (int) $item->equipment_type_id,
                    'location_id' => (int) $item->source_location_id,
                    'quantity' => (int) $item->quantity,
                    'available_quantity' => $availableQuantity,
                    'peak_approved_quantity' => $peakApprovedQuantity,
                ];
            }

            $updated = DB::table('borrow_requests')
                ->where('id', $id)
                ->where('status', 'submitted')
                ->update([
                    'status' => 'approved',
                    'reviewed_by' => $user->id,
                    'reviewed_at' => $now,
                ]);
            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'request' => 'Trạng thái phiếu đã thay đổi. Vui lòng tải lại trang.',
                ]);
            }

            $this->logBorrowingAction($user->id, $id, 'approve', [
                'capacity' => $capacityDetails,
            ], $now);
            WebNotifier::borrowRequest($borrowRequest, 'approved');
        });

        MailQueue::push('borrow', [$id, 'approved']);

        return redirect()->route('borrowing.show', $id)->with('status', 'Đã duyệt phiếu mượn thiết bị.');
    }

    public function reject(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canManageEquipment(), 403);
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ], [
            'rejection_reason.required' => 'Vui lòng nhập lý do từ chối phiếu.',
            'rejection_reason.string' => 'Lý do từ chối không hợp lệ.',
            'rejection_reason.max' => 'Lý do từ chối tối đa 1000 ký tự.',
        ]);
        $reason = trim($data['rejection_reason']);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Vui lòng nhập lý do từ chối phiếu.',
            ]);
        }

        DB::transaction(function () use ($user, $id, $reason) {
            $borrowRequest = DB::table('borrow_requests')
                ->where('id', $id)
                ->lockForUpdate()
                ->first(['id', 'borrower_id', 'status']);
            abort_unless($borrowRequest, 404);
            abort_if((int) $borrowRequest->borrower_id === (int) $user->id, 403, 'Bạn không thể tự từ chối phiếu mượn của mình.');

            if ($borrowRequest->status !== 'submitted') {
                throw ValidationException::withMessages([
                    'request' => 'Chỉ có thể từ chối phiếu đang chờ xét duyệt.',
                ]);
            }

            $now = now('UTC');
            $updated = DB::table('borrow_requests')
                ->where('id', $id)
                ->where('status', 'submitted')
                ->update([
                    'status' => 'rejected',
                    'reviewed_by' => $user->id,
                    'reviewed_at' => $now,
                    'rejection_reason' => $reason,
                ]);
            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'request' => 'Trạng thái phiếu đã thay đổi. Vui lòng tải lại trang.',
                ]);
            }

            $this->logBorrowingAction($user->id, $id, 'reject', [
                'rejection_reason' => $reason,
            ], $now);
            WebNotifier::borrowRequest($borrowRequest, 'rejected', $reason);
        });

        MailQueue::push('borrow', [$id, 'rejected']);

        return redirect()->route('borrowing.show', $id)->with('status', 'Đã từ chối phiếu mượn.');
    }

    public function cancel(Request $request, int $id)
    {
        $user = $request->user();
        $isPersonal = $this->isPersonalContext($request);
        $canManage = !$isPersonal && $user->canManageEquipment();
        abort_unless($canManage || $user->canAccessBorrowing(), 403);

        DB::transaction(function () use ($user, $canManage, $id) {
            $borrowRequest = DB::table('borrow_requests')
                ->where('id', $id)
                ->lockForUpdate()
                ->first(['id', 'borrower_id', 'status']);
            abort_unless($borrowRequest, 404, 'Không tìm thấy phiếu mượn.');

            if (!$canManage) {
                abort_unless((int) $borrowRequest->borrower_id === (int) $user->id, 404, 'Không tìm thấy phiếu mượn.');
                if ($borrowRequest->status !== 'submitted') {
                    throw ValidationException::withMessages([
                        'request' => 'Người mượn chỉ được hủy phiếu đang chờ xét duyệt.',
                    ]);
                }
            } elseif (!in_array($borrowRequest->status, ['submitted', 'approved'], true)) {
                throw ValidationException::withMessages([
                    'request' => 'Chỉ có thể hủy phiếu đang chờ duyệt hoặc đã duyệt.',
                ]);
            }

            $hasHandover = DB::table('handovers')->where('request_id', $id)->exists();
            if ($hasHandover) {
                throw ValidationException::withMessages([
                    'request' => 'Không thể hủy phiếu đã phát sinh bàn giao thiết bị.',
                ]);
            }

            $now = now('UTC');
            $updated = DB::table('borrow_requests')
                ->where('id', $id)
                ->whereIn('status', $canManage ? ['submitted', 'approved'] : ['submitted'])
                ->update(['status' => 'cancelled']);
            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'request' => 'Trạng thái phiếu đã thay đổi. Vui lòng tải lại trang.',
                ]);
            }

            $this->logBorrowingAction($user->id, $id, 'cancel', [
                'previous_status' => $borrowRequest->status,
            ], $now);
        });

        return redirect()->route($isPersonal ? 'personal.borrowing.show' : 'borrowing.show', $id)
            ->with('status', 'Đã hủy phiếu mượn.');
    }

    public function handoverForm(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        $borrowRequest = DB::table('borrow_requests as br')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('roles as borrower_role', 'borrower_role.id', '=', 'borrower.role_id')
            ->where('br.id', $id)
            ->first([
                'br.id',
                'br.borrower_id',
                'br.pickup_at',
                'br.due_at',
                'br.status',
                'borrower.full_name as borrower_name',
                'borrower_role.code as borrower_role_code',
            ]);
        abort_unless($borrowRequest, 404);

        if ($borrowRequest->status !== 'approved' || DB::table('handovers')->where('request_id', $id)->exists()) {
            return redirect()->route('borrowing.show', $id)
                ->withErrors(['request' => 'Chỉ có thể bàn giao phiếu đã duyệt và chưa phát sinh bàn giao.']);
        }
        if ($blockReason = $this->handoverBlockReason($borrowRequest, now('UTC'))) {
            return redirect()->route('borrowing.show', $id)
                ->withErrors(['request' => $blockReason]);
        }

        $items = DB::table('borrow_request_items as bri')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->join('locations as l', 'l.id', '=', 'bri.source_location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->leftJoin('stock_balances as sb', function ($join) {
                $join->on('sb.equipment_type_id', '=', 'bri.equipment_type_id')
                    ->on('sb.location_id', '=', 'bri.source_location_id')
                    ->where('sb.physical_condition', 'good')
                    ->where('sb.use_state', 'ready');
            })
            ->where('bri.request_id', $id)
            ->orderBy('bri.equipment_type_id')
            ->orderBy('bri.source_location_id')
            ->get([
                'bri.id',
                'e.code',
                'e.name as equipment_name',
                'e.specification',
                'bri.quantity',
                'r.name as room_name',
                'l.name as location_name',
                'sb.quantity as available_quantity',
            ]);

        if ($items->isEmpty()) {
            return redirect()->route('borrowing.show', $id)
                ->withErrors(['request' => 'Phiếu không có thiết bị để bàn giao.']);
        }

        return view('borrowing.handover', [
            'borrowRequest' => $borrowRequest,
            'items' => $items,
        ]);
    }

    public function handover(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canManageEquipment(), 403);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:request_item_id,condition_at_handover'],
            'items.*.request_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.condition_at_handover' => ['present', 'nullable', 'string', 'max:255'],
        ], [
            'items.required' => 'Phiếu phải có ít nhất một thiết bị để bàn giao.',
            'items.array' => 'Danh sách thiết bị bàn giao không hợp lệ.',
            'items.min' => 'Phiếu phải có ít nhất một thiết bị để bàn giao.',
            'items.*.request_item_id.required' => 'Thiếu dòng thiết bị của phiếu.',
            'items.*.request_item_id.integer' => 'Dòng thiết bị không hợp lệ.',
            'items.*.request_item_id.min' => 'Dòng thiết bị không hợp lệ.',
            'items.*.request_item_id.distinct' => 'Không được lặp dòng thiết bị trong xác nhận bàn giao.',
            'items.*.condition_at_handover.present' => 'Vui lòng ghi thông tin thiết bị được giao.',
            'items.*.condition_at_handover.string' => 'Tình trạng thiết bị không hợp lệ.',
            'items.*.condition_at_handover.max' => 'Tình trạng thiết bị không được vượt quá 255 ký tự.',
        ]);

        $specifiedItemIds = DB::table('borrow_request_items as bri')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->where('bri.request_id', $id)
            ->whereRaw("TRIM(COALESCE(e.specification, '')) <> ''")
            ->pluck('bri.id')
            ->map(fn ($itemId) => (int) $itemId)
            ->all();
        $conditionsByItemId = [];
        foreach ($data['items'] as $index => $line) {
            $condition = trim((string) $line['condition_at_handover']);
            if ($condition === '') {
                if (!in_array((int) $line['request_item_id'], $specifiedItemIds, true)) {
                    throw ValidationException::withMessages([
                        'items.'.$index.'.condition_at_handover' => 'Vui lòng ghi thông tin thiết bị được giao.',
                    ]);
                }
                $condition = 'Đúng thiết bị yêu cầu';
            }
            $conditionsByItemId[(int) $line['request_item_id']] = $condition;
        }

        DB::transaction(function () use ($user, $id, $conditionsByItemId) {
            $borrowRequest = DB::table('borrow_requests')
                ->where('id', $id)
                ->lockForUpdate()
                ->first(['id', 'borrower_id', 'pickup_at', 'due_at', 'status']);
            abort_unless($borrowRequest, 404);

            if ($borrowRequest->status !== 'approved') {
                throw ValidationException::withMessages([
                    'request' => 'Chỉ có thể bàn giao phiếu đang ở trạng thái đã duyệt.',
                ]);
            }

            if (DB::table('handovers')->where('request_id', $id)->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages([
                    'request' => 'Phiếu này đã được bàn giao, không thể thực hiện lần nữa.',
                ]);
            }

            $now = now('UTC');
            if ($blockReason = $this->handoverBlockReason($borrowRequest, $now)) {
                throw ValidationException::withMessages([
                    'request' => $blockReason,
                ]);
            }

            $items = DB::table('borrow_request_items')
                ->where('request_id', $id)
                ->orderBy('equipment_type_id')
                ->orderBy('source_location_id')
                ->lockForUpdate()
                ->get(['id', 'equipment_type_id', 'source_location_id', 'quantity']);

            $itemIds = $items->pluck('id')->map(fn ($itemId) => (int) $itemId)->all();
            if (count($conditionsByItemId) !== $items->count()
                || array_diff($itemIds, array_keys($conditionsByItemId)) !== []
            ) {
                throw ValidationException::withMessages([
                    'items' => 'Danh sách thiết bị bàn giao không khớp với phiếu. Vui lòng tải lại trang.',
                ]);
            }

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'request' => 'Phiếu không có thiết bị để bàn giao.',
                ]);
            }

            $resources = $this->lockActiveBorrowingResources($items);
            $balancesByItemId = [];
            foreach ($items as $item) {
                $equipment = $resources['equipment_types'][(int) $item->equipment_type_id];
                $location = $resources['locations'][(int) $item->source_location_id];
                $room = $resources['rooms'][(int) $location->room_id];
                $resourceLabel = $equipment->code.' - '.$equipment->name.' tại '.$room->name.' / '.$location->name;
                $buckets = DB::table('stock_balances')
                    ->where('equipment_type_id', $item->equipment_type_id)
                    ->where('location_id', $item->source_location_id)
                    ->orderBy('physical_condition')
                    ->orderBy('use_state')
                    ->lockForUpdate()
                    ->get(['id', 'physical_condition', 'use_state', 'quantity']);
                $balance = $buckets->first(fn ($bucket) =>
                    $bucket->physical_condition === 'good' && $bucket->use_state === 'ready'
                );

                if (!$balance) {
                    throw ValidationException::withMessages([
                        'items' => 'Thiết bị '.$resourceLabel.' không còn ở trạng thái tốt và sẵn sàng, không thể bàn giao.',
                    ]);
                }
                if ((int) $balance->quantity < (int) $item->quantity) {
                    $available = (int) ($balance->quantity ?? 0);
                    throw ValidationException::withMessages([
                        'items' => 'Không đủ thiết bị tốt và sẵn sàng của '.$resourceLabel.' tại vị trí đã đăng ký. Yêu cầu: '
                            .(int) $item->quantity.'; hiện còn: '.$available.'.',
                    ]);
                }

                $balancesByItemId[(int) $item->id] = $balance;
            }

            $handoverId = DB::table('handovers')->insertGetId([
                'request_id' => $id,
                'handed_by' => $user->id,
                'received_by' => $borrowRequest->borrower_id,
                'handed_at' => $now,
                'status' => 'handed_over',
            ]);

            $movementDetails = [];
            foreach ($items as $item) {
                $balance = $balancesByItemId[(int) $item->id];
                $quantity = (int) $item->quantity;
                $condition = $conditionsByItemId[(int) $item->id];
                $handoverItemId = DB::table('handover_items')->insertGetId([
                    'handover_id' => $handoverId,
                    'request_item_id' => $item->id,
                    'source_balance_id' => $balance->id,
                    'quantity' => $quantity,
                    'condition_at_handover' => $condition,
                ]);

                $updatedBalances = DB::table('stock_balances')
                    ->where('id', $balance->id)
                    ->where('quantity', '>=', $quantity)
                    ->decrement('quantity', $quantity);
                if ($updatedBalances !== 1) {
                    throw ValidationException::withMessages([
                        'items' => 'Tồn kho đã thay đổi trong lúc bàn giao. Giao dịch đã được hủy, vui lòng thử lại.',
                    ]);
                }

                StockLedger::record([
                    'from_balance_id' => $balance->id,
                    'quantity' => $quantity,
                    'event_kind' => 'handover',
                    'handover_item_id' => $handoverItemId,
                    'actor_id' => $user->id,
                    'idempotency_key' => 'handover-'.$handoverItemId,
                    'happened_at' => $now,
                ]);

                $movementDetails[] = [
                    'handover_item_id' => $handoverItemId,
                    'request_item_id' => (int) $item->id,
                    'source_balance_id' => (int) $balance->id,
                    'quantity' => $quantity,
                    'condition_at_handover' => $condition,
                ];
            }

            $updatedRequest = DB::table('borrow_requests')
                ->where('id', $id)
                ->where('status', 'approved')
                ->update(['status' => 'handed_over']);
            if ($updatedRequest !== 1) {
                throw ValidationException::withMessages([
                    'request' => 'Trạng thái phiếu đã thay đổi. Giao dịch bàn giao đã được hủy.',
                ]);
            }

            ActivityLog::record(
                $user->id,
                'handover',
                $handoverId,
                'handover',
                [
                    'request_id' => $id,
                    'received_by' => (int) $borrowRequest->borrower_id,
                    'items' => $movementDetails,
                ],
                $now
            );
        });

        return redirect()->route('borrowing.show', $id)->with('status', 'Đã bàn giao thiết bị và cập nhật tồn kho.');
    }

    public function requestReturn(Request $request, int $id)
    {
        $user = $request->user();
        $isPersonal = $this->isPersonalContext($request);
        $canManage = !$isPersonal && $user->canManageEquipment();
        abort_unless($canManage || $user->canAccessBorrowing(), 403);

        try {
            DB::transaction(function () use ($user, $canManage, $id) {
                $borrowRequest = DB::table('borrow_requests')
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first(['id', 'borrower_id', 'status']);
                abort_unless($borrowRequest, 404, 'Không tìm thấy phiếu mượn.');
                abort_unless($canManage || (int) $borrowRequest->borrower_id === (int) $user->id, 404, 'Không tìm thấy phiếu mượn.');

                if ($borrowRequest->status !== 'handed_over') {
                    throw ValidationException::withMessages([
                        'request' => 'Chỉ có thể yêu cầu trả cho phiếu đã được bàn giao.',
                    ]);
                }

                $handover = DB::table('handovers')
                    ->where('request_id', $id)
                    ->lockForUpdate()
                    ->first(['id', 'status']);
                if (!$handover || $handover->status !== 'handed_over') {
                    throw ValidationException::withMessages([
                        'request' => 'Không tìm thấy lần bàn giao hợp lệ cho phiếu này.',
                    ]);
                }

                $existingReturn = DB::table('return_records')
                    ->where('handover_id', $handover->id)
                    ->lockForUpdate()
                    ->first(['id', 'status']);
                if ($existingReturn) {
                    throw ValidationException::withMessages([
                        'request' => $existingReturn->status === 'requested'
                            ? 'Yêu cầu trả đã được gửi và đang chờ nhân viên tiếp nhận.'
                            : 'Phiếu trả cho lần bàn giao này đã được xử lý.',
                    ]);
                }

                $handoverItems = DB::table('handover_items as hi')
                    ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                    ->where('hi.handover_id', $handover->id)
                    ->where('bri.request_id', $id)
                    ->lockForUpdate()
                    ->get(['hi.id']);
                if ($handoverItems->isEmpty()) {
                    throw ValidationException::withMessages([
                        'request' => 'Lần bàn giao chưa có chi tiết thiết bị để yêu cầu trả.',
                    ]);
                }

                $now = now('UTC');
                $returnRecordId = DB::table('return_records')->insertGetId([
                    'handover_id' => $handover->id,
                    'requested_by' => $user->id,
                    'requested_at' => $now,
                    'received_by' => null,
                    'received_at' => null,
                    'status' => 'requested',
                ]);
                ActivityLog::record(
                    $user->id,
                    'return_record',
                    $returnRecordId,
                    'return',
                    [
                        'request_id' => $id,
                        'handover_id' => (int) $handover->id,
                        'status' => 'requested',
                    ],
                    $now
                );
            });
        } catch (ValidationException $e) {
            return redirect()->route($isPersonal ? 'personal.borrowing.show' : 'borrowing.show', $id)
                ->withErrors($e->errors());
        }

        if ($canManage && $request->input('then') === 'receive') {
            return redirect()->route('borrowing.return.receive.create', $id);
        }

        return redirect()->route($isPersonal ? 'personal.borrowing.show' : 'borrowing.show', $id)
            ->with('status', 'Đã gửi yêu cầu trả; đang chờ nhân viên tiếp nhận.');
    }

    public function receiveReturnForm(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        $returnRequest = DB::table('borrow_requests as br')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('roles as borrower_role', 'borrower_role.id', '=', 'borrower.role_id')
            ->join('handovers as h', 'h.request_id', '=', 'br.id')
            ->join('return_records as rr', 'rr.handover_id', '=', 'h.id')
            ->join('users as requester', 'requester.id', '=', 'rr.requested_by')
            ->where('br.id', $id)
            ->first([
                'br.id',
                'br.due_at',
                'br.status as request_status',
                'borrower.full_name as borrower_name',
                'borrower_role.code as borrower_role_code',
                'h.id as handover_id',
                'h.status as handover_status',
                'rr.id as return_record_id',
                'rr.status as return_status',
                'rr.requested_at',
                'requester.full_name as requester_name',
            ]);
        abort_unless($returnRequest, 404);

        if ($returnRequest->request_status !== 'handed_over'
            || $returnRequest->handover_status !== 'handed_over'
            || $returnRequest->return_status !== 'requested'
        ) {
            return redirect()->route('borrowing.show', $id)
                ->withErrors(['request' => 'Chỉ có thể tiếp nhận yêu cầu trả đang chờ xử lý.']);
        }

        $items = DB::table('handover_items as hi')
            ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->join('locations as l', 'l.id', '=', 'bri.source_location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('hi.handover_id', $returnRequest->handover_id)
            ->where('bri.request_id', $id)
            ->orderBy('hi.id')
            ->get([
                'hi.id as handover_item_id',
                'e.code',
                'e.name as equipment_name',
                'r.name as room_name',
                'l.name as location_name',
                'bri.source_location_id',
                'hi.quantity',
                'hi.condition_at_handover',
            ]);
        if ($items->isEmpty()) {
            return redirect()->route('borrowing.show', $id)
                ->withErrors(['request' => 'Lần bàn giao chưa có chi tiết thiết bị để tiếp nhận trả.']);
        }

        $locations = DB::table('locations as l')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->orderBy('r.name')
            ->orderBy('l.name')
            ->get(['l.id', 'l.name', 'r.name as room_name']);

        return view('borrowing.receive-return', [
            'returnRequest' => $returnRequest,
            'items' => $items,
            'locations' => $locations,
        ]);
    }

    public function confirmReturn(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canManageEquipment(), 403);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:handover_item_id,good_quantity,damaged_quantity,missing_quantity,destination_location_id,damage_description'],
            'items.*.handover_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.good_quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'items.*.damaged_quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'items.*.missing_quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'items.*.destination_location_id' => ['nullable', 'integer', 'min:1'],
            'items.*.damage_description' => ['nullable', 'string', 'max:2000'],
        ], [
            'items.required' => 'Vui lòng nhập kết quả kiểm đếm cho các thiết bị đã bàn giao.',
            'items.array' => 'Danh sách thiết bị trả không hợp lệ.',
            'items.min' => 'Phiếu trả phải có ít nhất một dòng thiết bị.',
            'items.*.handover_item_id.required' => 'Thiếu dòng thiết bị đã bàn giao.',
            'items.*.handover_item_id.integer' => 'Dòng thiết bị đã bàn giao không hợp lệ.',
            'items.*.handover_item_id.min' => 'Dòng thiết bị đã bàn giao không hợp lệ.',
            'items.*.handover_item_id.distinct' => 'Không được lặp dòng thiết bị đã bàn giao.',
            'items.*.good_quantity.required' => 'Vui lòng nhập số lượng trả.',
            'items.*.good_quantity.integer' => 'Số lượng trả phải là số nguyên không âm.',
            'items.*.good_quantity.min' => 'Số lượng trả không được âm.',
            'items.*.good_quantity.max' => 'Số lượng trả vượt giới hạn cho phép.',
            'items.*.damaged_quantity.required' => 'Vui lòng nhập số lượng thiết bị hỏng.',
            'items.*.damaged_quantity.integer' => 'Số lượng thiết bị hỏng phải là số nguyên không âm.',
            'items.*.damaged_quantity.min' => 'Số lượng thiết bị hỏng không được âm.',
            'items.*.damaged_quantity.max' => 'Số lượng thiết bị hỏng vượt giới hạn cho phép.',
            'items.*.missing_quantity.required' => 'Vui lòng nhập số lượng thiếu.',
            'items.*.missing_quantity.integer' => 'Số lượng thiếu phải là số nguyên không âm.',
            'items.*.missing_quantity.min' => 'Số lượng thiếu không được âm.',
            'items.*.missing_quantity.max' => 'Số lượng thiếu vượt giới hạn cho phép.',
            'items.*.destination_location_id.integer' => 'Vị trí nhập lại không hợp lệ.',
            'items.*.destination_location_id.min' => 'Vị trí nhập lại không hợp lệ.',
            'items.*.damage_description.max' => 'Mô tả hư hỏng không được vượt quá 2.000 ký tự.',
        ]);

        $submittedItems = [];
        foreach ($data['items'] as $index => $line) {
            $handoverItemId = (int) $line['handover_item_id'];
            $submittedItems[$handoverItemId] = [
                'index' => $index,
                'good_quantity' => (int) $line['good_quantity'],
                'damaged_quantity' => (int) $line['damaged_quantity'],
                'missing_quantity' => (int) $line['missing_quantity'],
                'damage_description' => isset($line['damage_description'])
                    ? trim($line['damage_description'])
                    : '',
                'destination_location_id' => isset($line['destination_location_id'])
                    ? (int) $line['destination_location_id']
                    : null,
            ];
        }

        $debt = null;
        if (array_sum(array_column($submittedItems, 'damaged_quantity')) + array_sum(array_column($submittedItems, 'missing_quantity')) > 0) {
            $debt = $request->validate([
                'debt_due_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.now(LocalTime::ZONE)->toDateString()],
                'commitment_note' => ['required', 'string', 'max:1000'],
            ], [
                'debt_due_date.required' => 'Vui lòng chọn ngày hẹn.',
                'debt_due_date.date_format' => 'Ngày hẹn không hợp lệ.',
                'debt_due_date.after_or_equal' => 'Ngày hẹn phải từ hôm nay trở đi.',
                'commitment_note.required' => 'Vui lòng nhập nội dung cam kết.',
                'commitment_note.string' => 'Nội dung cam kết không hợp lệ.',
                'commitment_note.max' => 'Nội dung cam kết tối đa 1000 ký tự.',
            ]);
            $debt = ['due_date' => $debt['debt_due_date'], 'commitment_note' => trim($debt['commitment_note'])];
        }

        DB::transaction(function () use ($user, $id, $submittedItems, $debt) {
            $borrowRequest = DB::table('borrow_requests')
                ->where('id', $id)
                ->lockForUpdate()
                ->first(['id', 'status']);
            abort_unless($borrowRequest, 404);

            if ($borrowRequest->status !== 'handed_over') {
                throw ValidationException::withMessages([
                    'request' => 'Chỉ tiếp nhận trả cho phiếu đã được bàn giao.',
                ]);
            }

            $handover = DB::table('handovers')
                ->where('request_id', $id)
                ->lockForUpdate()
                ->first(['id', 'status']);
            if (!$handover || $handover->status !== 'handed_over') {
                throw ValidationException::withMessages([
                    'request' => 'Không tìm thấy lần bàn giao hợp lệ cho phiếu này.',
                ]);
            }

            $returnRecord = DB::table('return_records')
                ->where('handover_id', $handover->id)
                ->lockForUpdate()
                ->first(['id', 'status']);
            if (!$returnRecord) {
                abort(404);
            }
            if ($returnRecord->status !== 'requested') {
                throw ValidationException::withMessages([
                    'request' => 'Yêu cầu trả này đã được tiếp nhận hoặc xử lý trước đó.',
                ]);
            }

            if (DB::table('return_items')
                ->where('return_record_id', $returnRecord->id)
                ->lockForUpdate()
                ->first(['id'])
            ) {
                throw ValidationException::withMessages([
                    'request' => 'Phiếu trả đã có chi tiết xử lý, không thể xác nhận lần nữa.',
                ]);
            }

            $handoverItems = DB::table('handover_items as hi')
                ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                ->where('hi.handover_id', $handover->id)
                ->where('bri.request_id', $id)
                ->orderBy('hi.id')
                ->lockForUpdate()
                ->get([
                    'hi.id',
                    'hi.quantity',
                    'bri.equipment_type_id',
                ]);
            $handoverItemIds = $handoverItems->pluck('id')->map(fn ($itemId) => (int) $itemId)->all();
            if ($handoverItems->isEmpty()
                || count($submittedItems) !== $handoverItems->count()
                || array_diff($handoverItemIds, array_keys($submittedItems)) !== []
            ) {
                throw ValidationException::withMessages([
                    'items' => 'Danh sách thiết bị không khớp với lần bàn giao. Vui lòng tải lại trang.',
                ]);
            }

            $confirmedItems = [];
            $destinationLocationIds = [];
            foreach ($handoverItems as $handoverItem) {
                $line = $submittedItems[(int) $handoverItem->id];
                $returnedQuantity = $line['good_quantity']
                    + $line['damaged_quantity']
                    + $line['missing_quantity'];
                if ($returnedQuantity !== (int) $handoverItem->quantity) {
                    throw ValidationException::withMessages([
                        'items.'.$line['index'].'.good_quantity' => 'Tổng số lượng trả, hỏng và thiếu phải bằng số lượng đã bàn giao ('
                            .(int) $handoverItem->quantity.').',
                    ]);
                }

                $hasPhysicalReturn = $line['good_quantity'] + $line['damaged_quantity'] > 0;
                if ($hasPhysicalReturn && $line['destination_location_id'] === null) {
                    throw ValidationException::withMessages([
                        'items.'.$line['index'].'.destination_location_id' => 'Vui lòng chọn vị trí nhận lại thiết bị thực tế được trả.',
                    ]);
                }
                if ($line['damaged_quantity'] > 0 && $line['damage_description'] === '') {
                    throw ValidationException::withMessages([
                        'items.'.$line['index'].'.damage_description' => 'Vui lòng mô tả hư hỏng của thiết bị.',
                    ]);
                }
                if ($hasPhysicalReturn) {
                    $destinationLocationIds[] = $line['destination_location_id'];
                } else {
                    $line['destination_location_id'] = null;
                }

                $line['handover_item_id'] = (int) $handoverItem->id;
                $line['equipment_type_id'] = (int) $handoverItem->equipment_type_id;
                $line['handed_quantity'] = (int) $handoverItem->quantity;
                $confirmedItems[] = $line;
            }

            $destinationLocationIds = array_values(array_unique($destinationLocationIds));
            sort($destinationLocationIds, SORT_NUMERIC);
            if ($destinationLocationIds !== []) {
                $activeLocationIds = DB::table('locations as l')
                    ->join('rooms as r', 'r.id', '=', 'l.room_id')
                    ->whereIn('l.id', $destinationLocationIds)
                    ->where('l.is_active', true)
                    ->where('r.is_active', true)
                    ->orderBy('l.id')
                    ->lockForUpdate()
                    ->pluck('l.id')
                    ->map(fn ($locationId) => (int) $locationId)
                    ->all();
                if (count($activeLocationIds) !== count($destinationLocationIds)) {
                    throw ValidationException::withMessages([
                        'items' => 'Có vị trí nhận lại không tồn tại hoặc đã ngừng hoạt động.',
                    ]);
                }
            }

            $now = now('UTC');
            $returnDetails = [];
            foreach ($confirmedItems as $line) {
                $returnItemId = DB::table('return_items')->insertGetId([
                    'return_record_id' => $returnRecord->id,
                    'handover_item_id' => $line['handover_item_id'],
                    'good_quantity' => $line['good_quantity'],
                    'damaged_quantity' => $line['damaged_quantity'],
                    'missing_quantity' => $line['missing_quantity'],
                    'destination_location_id' => $line['destination_location_id'],
                ]);
                $damageReportId = null;
                $lossCaseId = null;
                $handoverDamageReports = DB::table('damage_reports')
                    ->where('handover_item_id', $line['handover_item_id'])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id', 'quantity']);
                $previouslyReportedQuantity = (int) $handoverDamageReports->sum('quantity');
                if ($handoverDamageReports->isNotEmpty()) {
                    DB::table('damage_reports')
                        ->whereIn('id', $handoverDamageReports->pluck('id'))
                        ->update(['return_item_id' => $returnItemId]);
                    foreach ($handoverDamageReports as $handoverDamageReport) {
                        ActivityLog::record(
                            $user->id,
                            'damage_report',
                            $handoverDamageReport->id,
                            'verify_return',
                            [
                                'return_item_id' => $returnItemId,
                                'reported_quantity' => (int) $handoverDamageReport->quantity,
                                'reported_total' => $previouslyReportedQuantity,
                                'confirmed_damaged_quantity' => $line['damaged_quantity'],
                            ],
                            $now
                        );
                    }
                    $damageReportId = (int) $handoverDamageReports->first()->id;
                }

                if ($line['good_quantity'] > 0) {
                    $balance = StockLedger::lockOrCreate($line['equipment_type_id'], $line['destination_location_id'], 'good', 'ready');
                    StockLedger::increase($balance, $line['good_quantity'], 'items', 'Số lượng tồn kho sau khi nhận trả vượt giới hạn dữ liệu. Giao dịch đã được hủy.');
                    $this->recordReturnStockMovement(
                        $returnItemId,
                        (int) $balance->id,
                        $line['good_quantity'],
                        $user->id,
                        'good',
                        $now
                    );
                }

                if ($line['damaged_quantity'] > 0) {
                    $damageBalance = StockLedger::lockOrCreate($line['equipment_type_id'], $line['destination_location_id'], 'damaged', 'blocked');
                    StockLedger::increase($damageBalance, $line['damaged_quantity'], 'items', 'Số lượng tồn kho sau khi nhận trả vượt giới hạn dữ liệu. Giao dịch đã được hủy.');

                    $additionalDamageQuantity = max(0, $line['damaged_quantity'] - $previouslyReportedQuantity);
                    if ($additionalDamageQuantity > 0) {
                        $damageReportId = DB::table('damage_reports')->insertGetId([
                            'equipment_type_id' => $line['equipment_type_id'],
                            'quantity' => $additionalDamageQuantity,
                            'source_balance_id' => $damageBalance->id,
                            'handover_item_id' => null,
                            'return_item_id' => $returnItemId,
                            'reporter_id' => $user->id,
                            'description' => $line['damage_description'],
                            'status' => 'open',
                            'reported_at' => $now,
                        ]);
                        ActivityLog::record(
                            $user->id,
                            'damage_report',
                            $damageReportId,
                            'report',
                            [
                                'return_item_id' => $returnItemId,
                                'quantity' => $additionalDamageQuantity,
                                'source_balance_id' => (int) $damageBalance->id,
                                'previously_reported_quantity' => $previouslyReportedQuantity,
                            ],
                            $now
                        );
                    }
                    $this->recordReturnStockMovement(
                        $returnItemId,
                        (int) $damageBalance->id,
                        $line['damaged_quantity'],
                        $user->id,
                        'damaged',
                        $now,
                        (int) $damageReportId
                    );
                }

                if ($line['missing_quantity'] > 0) {
                    if (DB::table('loss_cases')
                        ->where('return_item_id', $returnItemId)
                        ->lockForUpdate()
                        ->first(['id'])
                    ) {
                        throw ValidationException::withMessages([
                            'request' => 'Dòng trả này đã được ghi nhận mất; giao dịch đã được hủy để tránh tạo trùng.',
                        ]);
                    }

                    $lossCaseId = DB::table('loss_cases')->insertGetId([
                        'return_item_id' => $returnItemId,
                        'quantity' => $line['missing_quantity'],
                        'status' => 'open',
                        'recovered_quantity' => 0,
                        'written_off_quantity' => 0,
                        'resolved_by' => null,
                        'resolved_at' => null,
                    ]);
                    ActivityLog::record(
                        $user->id,
                        'loss_case',
                        $lossCaseId,
                        'open',
                        [
                            'return_item_id' => $returnItemId,
                            'quantity' => $line['missing_quantity'],
                        ],
                        $now
                    );
                }

                $returnDetails[] = [
                    'return_item_id' => $returnItemId,
                    'handover_item_id' => $line['handover_item_id'],
                    'good_quantity' => $line['good_quantity'],
                    'damaged_quantity' => $line['damaged_quantity'],
                    'missing_quantity' => $line['missing_quantity'],
                    'destination_location_id' => $line['destination_location_id'],
                    'damage_report_id' => $damageReportId,
                    'loss_case_id' => $lossCaseId,
                ];
            }

            $updated = DB::table('return_records')
                ->where('id', $returnRecord->id)
                ->where('status', 'requested')
                ->update([
                    'status' => 'confirmed',
                    'received_by' => $user->id,
                    'received_at' => $now,
                ]);
            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'request' => 'Trạng thái phiếu trả đã thay đổi. Giao dịch đã được hủy.',
                ]);
            }
            if ($debt !== null) {
                DB::table('borrow_debts')->insert(['return_record_id' => $returnRecord->id] + $debt);
            }

            ActivityLog::record(
                $user->id,
                'return_record',
                $returnRecord->id,
                'return_confirm',
                [
                    'request_id' => $id,
                    'handover_id' => (int) $handover->id,
                    'items' => $returnDetails,
                    'debt' => $debt,
                ],
                $now
            );
        });

        return redirect()->route('borrowing.show', $id)
            ->with('status', $debt === null
                ? 'Đã tiếp nhận và xác nhận trả thiết bị.'
                : 'Đã nhận trả. Phiếu còn nợ thiết bị.');
    }

    public function settleDebt(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canManageEquipment(), 403);
        $data = $request->validate([
            'compensation_amount' => ['nullable', 'integer', 'min:0', 'max:9999999999'],
            'settle_note' => ['nullable', 'string', 'max:1000'],
        ], [
            'compensation_amount.integer' => 'Số tiền bồi thường phải là số nguyên.',
            'compensation_amount.min' => 'Số tiền bồi thường không được âm.',
            'compensation_amount.max' => 'Số tiền bồi thường vượt giới hạn cho phép.',
            'settle_note.max' => 'Ghi chú tối đa 1000 ký tự.',
        ]);

        $settled = DB::transaction(function () use ($data, $id, $user) {
            $debt = DB::table('borrow_debts as bd')
                ->join('return_records as rr', 'rr.id', '=', 'bd.return_record_id')
                ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
                ->where('h.request_id', $id)
                ->lockForUpdate()
                ->first(['bd.id', 'bd.return_record_id', 'bd.settled_at']);
            abort_unless($debt, 404);
            if ($debt->settled_at !== null) {
                return false;
            }

            $openLossCase = DB::table('loss_cases as lc')
                ->join('return_items as ri', 'ri.id', '=', 'lc.return_item_id')
                ->where('ri.return_record_id', $debt->return_record_id)
                ->where('lc.status', 'open')
                ->lockForUpdate()
                ->first(['lc.id']);
            if ($openLossCase) {
                throw ValidationException::withMessages(['debt' => 'Còn thiết bị bị mất chưa xử lý xong nên chưa hoàn tất nợ được.']);
            }

            $amount = null;
            $note = trim($data['settle_note'] ?? '');
            if ($this->debtNeedsMoney((int) $debt->return_record_id)) {
                if (!isset($data['compensation_amount'])) {
                    throw ValidationException::withMessages(['compensation_amount' => 'Vui lòng nhập số tiền bồi thường.']);
                }
                $amount = (int) $data['compensation_amount'];
                if ($amount === 0 && $note === '') {
                    throw ValidationException::withMessages(['settle_note' => 'Vui lòng ghi lý do không thu tiền bồi thường.']);
                }
            }

            $now = now('UTC');
            DB::table('borrow_debts')->where('id', $debt->id)->update([
                'compensation_amount' => $amount,
                'settle_note' => $note === '' ? null : $note,
                'settled_by' => $user->id,
                'settled_at' => $now,
            ]);
            ActivityLog::record($user->id, 'return_record', $debt->return_record_id, 'debt_settle', [
                'request_id' => $id,
                'compensation_amount' => $amount,
                'settle_note' => $note === '' ? null : $note,
            ], $now);

            return true;
        });

        return redirect()->route('borrowing.show', $id)
            ->with('status', $settled ? 'Đã hoàn tất nợ thiết bị.' : 'Khoản nợ này đã hoàn tất trước đó.');
    }

    public function printDebt(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $debt = DB::table('borrow_debts as bd')
            ->join('return_records as rr', 'rr.id', '=', 'bd.return_record_id')
            ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
            ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('users as receiver', 'receiver.id', '=', 'rr.received_by')
            ->where('br.id', $id)
            ->first([
                'br.id as request_id',
                'bd.return_record_id',
                'bd.due_date',
                'bd.commitment_note',
                'rr.received_at',
                'borrower.full_name as borrower_name',
                'borrower.login as borrower_login',
                'receiver.full_name as receiver_name',
            ]);
        abort_unless($debt, 404);

        return view('borrowing.debt-print', [
            'debt' => $debt,
            'items' => DB::table('return_items as ri')
                ->join('handover_items as hi', 'hi.id', '=', 'ri.handover_item_id')
                ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
                ->where('ri.return_record_id', $debt->return_record_id)
                ->whereRaw('ri.damaged_quantity + ri.missing_quantity > 0')
                ->orderBy('ri.id')
                ->get(['e.code', 'e.name', 'hi.quantity', 'ri.damaged_quantity', 'ri.missing_quantity']),
        ]);
    }

    private function debtNeedsMoney(int $returnRecordId): bool
    {
        return DB::table('return_items as ri')
            ->leftJoin('loss_cases as lc', 'lc.return_item_id', '=', 'ri.id')
            ->where('ri.return_record_id', $returnRecordId)
            ->where(fn ($query) => $query->where('ri.damaged_quantity', '>', 0)
                ->orWhere('lc.written_off_quantity', '>', 0)
                ->orWhereExists(fn ($recovered) => $recovered->selectRaw('1')
                    ->from('stock_movements as sm')
                    ->join('stock_balances as sb', 'sb.id', '=', 'sm.to_balance_id')
                    ->whereColumn('sm.return_item_id', 'ri.id')
                    ->where('sm.event_kind', 'loss_recovery')
                    ->where('sb.physical_condition', 'damaged')))
            ->exists();
    }

    public function show(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $isPersonal = $this->isPersonalContext($request);
        $canViewAll = !$isPersonal && $user->canManageEquipment();

        if (!$isPersonal && !$user->canManageEquipment()) {
            $ownsRequest = DB::table('borrow_requests')
                ->where('id', $id)
                ->where('borrower_id', $user->id)
                ->exists();
            abort_unless($ownsRequest, 404, 'Không tìm thấy phiếu mượn.');
            return redirect()->route('personal.borrowing.show', $id);
        }

        $query = DB::table('borrow_requests as br')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('roles as borrower_role', 'borrower_role.id', '=', 'borrower.role_id')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'br.reviewed_by')
            ->leftJoin('rooms as usage_room', 'usage_room.id', '=', 'br.usage_room_id')
            ->leftJoin('handovers as h', 'h.request_id', '=', 'br.id')
            ->leftJoin('users as handover_actor', 'handover_actor.id', '=', 'h.handed_by')
            ->leftJoin('users as handover_recipient', 'handover_recipient.id', '=', 'h.received_by')
            ->leftJoin('return_records as rr', 'rr.handover_id', '=', 'h.id')
            ->leftJoin('borrow_debts as bd', 'bd.return_record_id', '=', 'rr.id')
            ->leftJoin('users as debt_settler', 'debt_settler.id', '=', 'bd.settled_by')
            ->leftJoin('users as return_requester', 'return_requester.id', '=', 'rr.requested_by')
            ->leftJoin('users as return_receiver', 'return_receiver.id', '=', 'rr.received_by')
            ->where('br.id', $id)
            ->select([
                'br.id',
                'br.borrower_id',
                'br.submitted_at',
                'br.pickup_at',
                'br.due_at',
                'br.purpose',
                'br.purpose_confirmed_at',
                'br.session_start_at',
                'br.session_end_at',
                'usage_room.name as usage_room_name',
                'br.status',
                'br.reviewed_at',
                'br.rejection_reason',
                'borrower.full_name as borrower_name',
                'borrower_role.code as borrower_role_code',
                'borrower.login as borrower_login',
                'reviewer.full_name as reviewer_name',
                'h.id as handover_id',
                'h.handed_at',
                'h.status as handover_status',
                'handover_actor.full_name as handed_by_name',
                'handover_recipient.full_name as handover_received_by_name',
                'rr.id as return_record_id',
                'rr.status as return_status',
                'rr.requested_at as return_requested_at',
                'rr.received_at as return_received_at',
                'return_requester.full_name as return_requested_by_name',
                'return_receiver.full_name as return_received_by_name',
                'bd.due_date as debt_due_date',
                'bd.commitment_note',
                'bd.compensation_amount',
                'bd.settle_note',
                'bd.settled_at as debt_settled_at',
                'debt_settler.full_name as debt_settled_by_name',
            ]);
        if (!$canViewAll) {
            $query->where('br.borrower_id', $user->id);
        }

        $borrowRequest = $query->first();
        abort_unless($borrowRequest, 404, 'Không tìm thấy phiếu mượn.');
        $now = now('UTC');
        $this->applyStatusLabel($borrowRequest, $now);

        $items = DB::table('borrow_request_items as bri')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->join('locations as l', 'l.id', '=', 'bri.source_location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('bri.request_id', $borrowRequest->id)
            ->orderBy('bri.id')
            ->get([
                'bri.id',
                'e.code',
                'e.name as equipment_name',
                'bri.quantity',
                'r.name as room_name',
                'l.name as location_name',
            ]);

        $handoverItems = $borrowRequest->handover_id
            ? DB::table('handover_items as hi')
                ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
                ->join('locations as l', 'l.id', '=', 'bri.source_location_id')
                ->join('rooms as r', 'r.id', '=', 'l.room_id')
                ->where('hi.handover_id', $borrowRequest->handover_id)
                ->orderBy('hi.id')
                ->get([
                    'hi.id as handover_item_id',
                    'e.code',
                    'e.name as equipment_name',
                    'hi.quantity',
                    'hi.condition_at_handover',
                    'r.name as room_name',
                    'l.name as location_name',
                ])
            : collect();

        $returnItems = $borrowRequest->return_record_id
            ? DB::table('return_items as ri')
                ->join('handover_items as hi', 'hi.id', '=', 'ri.handover_item_id')
                ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
                ->leftJoin('locations as destination', 'destination.id', '=', 'ri.destination_location_id')
                ->leftJoin('rooms as destination_room', 'destination_room.id', '=', 'destination.room_id')
                ->leftJoin('loss_cases as lc', 'lc.return_item_id', '=', 'ri.id')
                ->where('ri.return_record_id', $borrowRequest->return_record_id)
                ->orderBy('ri.id')
                ->get([
                    'ri.id as return_item_id',
                    'e.code',
                    'e.name as equipment_name',
                    'ri.good_quantity',
                    'ri.damaged_quantity',
                    'ri.missing_quantity',
                    'destination_room.name as destination_room_name',
                    'destination.name as destination_location_name',
                    'lc.id as loss_case_id',
                    'lc.quantity as loss_quantity',
                    'lc.recovered_quantity as loss_recovered_quantity',
                    'lc.written_off_quantity as loss_written_off_quantity',
                    'lc.status as loss_status',
                ])
            : collect();

        $damageReportsByReturnItem = $returnItems->isEmpty()
            ? collect()
            : DB::table('damage_reports as dr')
                ->join('users as reporter', 'reporter.id', '=', 'dr.reporter_id')
                ->whereIn('dr.return_item_id', $returnItems->pluck('return_item_id'))
                ->orderBy('dr.reported_at')
                ->orderBy('dr.id')
                ->get([
                    'dr.id',
                    'dr.return_item_id',
                    'dr.quantity',
                    'dr.description',
                    'dr.status',
                    'dr.reported_at',
                    'reporter.full_name as reporter_name',
                ])
                ->groupBy('return_item_id');
        foreach ($returnItems as $item) {
            $item->damage_reports = $damageReportsByReturnItem->get($item->return_item_id, collect());
        }

        $activitySubjects = [['borrow_request', $borrowRequest->id]];
        if ($borrowRequest->handover_id) {
            $activitySubjects[] = ['handover', $borrowRequest->handover_id];
        }
        if ($borrowRequest->return_record_id) {
            $activitySubjects[] = ['return_record', $borrowRequest->return_record_id];
        }
        foreach ($items as $item) {
            $activitySubjects[] = ['borrow_request_item', $item->id];
        }
        foreach ($handoverItems as $item) {
            $activitySubjects[] = ['handover_item', $item->handover_item_id];
        }
        foreach ($returnItems as $item) {
            $activitySubjects[] = ['return_item', $item->return_item_id];
            if ($item->loss_case_id) {
                $activitySubjects[] = ['loss_case', $item->loss_case_id];
            }
            foreach ($item->damage_reports as $damageReport) {
                $activitySubjects[] = ['damage_report', $damageReport->id];
            }
        }

        $activityRows = DB::table('activity_logs as a')
            ->leftJoin('users as actor', 'actor.id', '=', 'a.actor_id')
            ->where(function ($subjects) use ($activitySubjects) {
                foreach ($activitySubjects as $index => [$subjectType, $subjectId]) {
                    $condition = fn ($subject) => $subject
                        ->where('a.subject_type', $subjectType)
                        ->where('a.subject_id', $subjectId);
                    if ($index === 0) {
                        $subjects->where($condition);
                    } else {
                        $subjects->orWhere($condition);
                    }
                }
            })
            ->orderBy('a.happened_at')
            ->orderBy('a.id')
            ->get(['a.subject_type', 'a.action', 'a.details_json', 'a.happened_at', 'actor.full_name as actor_name']);

        $activityQuery = BorrowActivityFormatter::formatCollection(
            $activityRows,
            $borrowRequest,
            $items,
            $handoverItems,
            $returnItems
        );

        return view('borrowing.show', [
            'borrowRequest' => $borrowRequest,
            'items' => $items,
            'handoverItems' => $handoverItems,
            'returnItems' => $returnItems,
            'activityLogs' => $activityQuery,
            'useBorrowerLayout' => $isPersonal || !$user->canManageEquipment(),
            'borrowingRoutePrefix' => $isPersonal || !$user->canManageEquipment() ? 'personal.borrowing.' : 'borrowing.',
            'maintenanceRoutePrefix' => $isPersonal || !$user->canManageEquipment() ? 'personal.maintenance.' : 'maintenance.',
            'canViewLossCases' => $canViewAll,
            'canSettleDebt' => $canViewAll && $borrowRequest->has_debt,
            'openLossCaseIds' => $returnItems->where('loss_status', 'open')->pluck('loss_case_id')->all(),
            'debtNeedsMoney' => $canViewAll && $borrowRequest->has_debt && $this->debtNeedsMoney((int) $borrowRequest->return_record_id),
            'canEditRequest' => (int) $borrowRequest->borrower_id === (int) $user->id && $borrowRequest->status === 'submitted',
            'canRepeatRequest' => ((int) $borrowRequest->borrower_id === (int) $user->id || $canViewAll)
                && in_array($borrowRequest->badge_tone, ['returned', 'muted'], true),
            'canRequestReturn' => $borrowRequest->status === 'handed_over'
                && $borrowRequest->handover_id
                && $borrowRequest->handover_status === 'handed_over'
                && !$borrowRequest->return_record_id
                && ($canViewAll || (int) $borrowRequest->borrower_id === (int) $user->id),
            'canConfirmReturn' => $canViewAll
                && $borrowRequest->status === 'handed_over'
                && $borrowRequest->handover_status === 'handed_over'
                && $borrowRequest->return_status === 'requested',
            'canHandover' => $canViewAll
                && $borrowRequest->status === 'approved'
                && !$borrowRequest->handover_id
                && $this->handoverBlockReason($borrowRequest, $now) === null,
            'canReview' => $canViewAll
                && $borrowRequest->status === 'submitted'
                && (int) $borrowRequest->borrower_id !== (int) $user->id
                && !$borrowRequest->handover_id,
            'canCancel' => !$borrowRequest->handover_id
                && in_array($borrowRequest->status, ['submitted', 'approved'], true)
                && ($canViewAll || (
                    $borrowRequest->status === 'submitted'
                    && (int) $borrowRequest->borrower_id === (int) $user->id
                )),
            'damageItems' => !$canViewAll ? ReportableHandoverItems::for($user->id, false, $id) : collect(),
            'damageToken' => (string) Str::ulid(),
        ]);
    }

    private function validateBorrowInput(Request $request, bool $withToken): array
    {
        $inputForValidation = $request->all();
        if (is_array($inputForValidation['items'] ?? null)) {
            $filteredItems = [];
            foreach ($inputForValidation['items'] as $index => $line) {
                if (!$this->isEmptyBorrowItem($line)) {
                    $filteredItems[$index] = $line;
                }
            }
            $inputForValidation['items'] = $filteredItems;
        }

        $minPickupAt = now('Asia/Ho_Chi_Minh')->subMinutes(15)->format('Y-m-d\TH:i');
        $notSunday = function (string $attribute, mixed $value, \Closure $fail): void {
            if (Carbon::createFromFormat('Y-m-d\TH:i', $value, 'Asia/Ho_Chi_Minh')->isSunday()) {
                $fail('Không nhận mượn vào Chủ nhật. Chọn từ Thứ Hai đến Thứ Bảy.');
            }
        };
        $rules = [
            'pickup_at' => ['bail', 'required', 'date_format:Y-m-d\TH:i', 'after_or_equal:'.$minPickupAt, $notSunday],
            'due_at' => ['bail', 'required', 'date_format:Y-m-d\TH:i', 'after:pickup_at', $notSunday],
            'purpose' => ['required', 'in:teaching,practice'],
            'purpose_confirmed' => ['accepted'],
            'usage_room_id' => ['required', 'integer', 'min:1'],
            'session_start_at' => ['bail', 'required', 'date_format:Y-m-d\TH:i', 'after_or_equal:pickup_at', $notSunday],
            'session_end_at' => ['bail', 'required', 'date_format:Y-m-d\TH:i', 'after:session_start_at', 'before_or_equal:due_at', $notSunday],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:equipment_type_id,source_location_id,quantity'],
            'items.*.equipment_type_id' => ['required', 'integer', 'min:1'],
            'items.*.source_location_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ];
        if ($withToken) {
            $rules['token'] = ['required', 'ulid'];
        }
        $data = Validator::make($inputForValidation, $rules, [
            'token.required' => 'Biểu mẫu đã hết hạn. Vui lòng tải lại trang.',
            'token.ulid' => 'Mã gửi phiếu không hợp lệ. Vui lòng tải lại trang.',
            'pickup_at.required' => 'Vui lòng chọn thời gian nhận thiết bị.',
            'pickup_at.date_format' => 'Thời gian nhận không đúng định dạng.',
            'pickup_at.after_or_equal' => 'Thời gian nhận không được ở quá khứ.',
            'due_at.required' => 'Vui lòng chọn thời gian dự kiến trả.',
            'due_at.date_format' => 'Thời gian dự kiến trả không đúng định dạng.',
            'due_at.after' => 'Thời gian dự kiến trả phải sau thời gian nhận.',
            'purpose.required' => 'Vui lòng chọn mục đích mượn.',
            'purpose.in' => 'Mục đích mượn chỉ được là dạy học hoặc thực hành.',
            'purpose_confirmed.accepted' => 'Vui lòng xác nhận mục đích mượn.',
            'usage_room_id.required' => 'Vui lòng chọn phòng sử dụng.',
            'usage_room_id.integer' => 'Phòng sử dụng không hợp lệ.',
            'usage_room_id.min' => 'Phòng sử dụng không hợp lệ.',
            'session_start_at.required' => 'Vui lòng chọn giờ bắt đầu tiết.',
            'session_start_at.date_format' => 'Giờ bắt đầu tiết không đúng định dạng.',
            'session_start_at.after_or_equal' => 'Giờ bắt đầu tiết không được trước thời gian nhận thiết bị.',
            'session_end_at.required' => 'Vui lòng chọn giờ kết thúc tiết.',
            'session_end_at.date_format' => 'Giờ kết thúc tiết không đúng định dạng.',
            'session_end_at.after' => 'Giờ kết thúc tiết phải sau giờ bắt đầu tiết.',
            'session_end_at.before_or_equal' => 'Giờ kết thúc tiết không được sau thời gian dự kiến trả.',
            'items.required' => 'Vui lòng chọn ít nhất một thiết bị.',
            'items.array' => 'Danh sách thiết bị không hợp lệ.',
            'items.min' => 'Vui lòng chọn ít nhất một thiết bị.',
            'items.*.required' => 'Dòng thiết bị không hợp lệ.',
            'items.*.array' => 'Thông tin dòng thiết bị không hợp lệ.',
            'items.*.equipment_type_id.required' => 'Vui lòng chọn loại thiết bị.',
            'items.*.equipment_type_id.integer' => 'Loại thiết bị không hợp lệ.',
            'items.*.equipment_type_id.min' => 'Loại thiết bị không hợp lệ.',
            'items.*.source_location_id.required' => 'Vui lòng chọn phòng / vị trí lấy thiết bị.',
            'items.*.source_location_id.integer' => 'Vị trí lấy thiết bị không hợp lệ.',
            'items.*.source_location_id.min' => 'Vị trí lấy thiết bị không hợp lệ.',
            'items.*.quantity.required' => 'Vui lòng nhập số lượng cần mượn.',
            'items.*.quantity.integer' => 'Số lượng cần mượn phải là số nguyên.',
            'items.*.quantity.min' => 'Số lượng cần mượn phải lớn hơn 0.',
            'items.*.quantity.max' => 'Số lượng cần mượn vượt giới hạn cho phép.',
        ])->validate();

        $seenPairs = [];
        $linesByPair = [];
        foreach ($data['items'] as $index => $line) {
            $equipmentTypeId = (int) $line['equipment_type_id'];
            $locationId = (int) $line['source_location_id'];
            $pair = $equipmentTypeId.':'.$locationId;
            if (isset($seenPairs[$pair])) {
                throw ValidationException::withMessages([
                    'items.'.$index.'.source_location_id' => 'Không thể thêm trùng loại thiết bị và vị trí trong cùng một phiếu.',
                ]);
            }
            $seenPairs[$pair] = true;
            $linesByPair[sprintf('%020d:%020d', $equipmentTypeId, $locationId)] = [
                'index' => $index,
                'equipment_type_id' => $equipmentTypeId,
                'source_location_id' => $locationId,
                'quantity' => (int) $line['quantity'],
            ];
        }
        ksort($linesByPair, SORT_STRING);

        $equipmentTypeIds = array_values(array_unique(array_column($linesByPair, 'equipment_type_id')));
        $locationIds = array_values(array_unique(array_column($linesByPair, 'source_location_id')));
        sort($equipmentTypeIds, SORT_NUMERIC);
        sort($locationIds, SORT_NUMERIC);
        $pickupAt = Carbon::createFromFormat('Y-m-d\TH:i', $data['pickup_at'], 'Asia/Ho_Chi_Minh')->utc();
        $dueAt = Carbon::createFromFormat('Y-m-d\TH:i', $data['due_at'], 'Asia/Ho_Chi_Minh')->utc();
        $usageRoomId = (int) $data['usage_room_id'];
        $sessionStartAt = Carbon::createFromFormat('Y-m-d\TH:i', $data['session_start_at'], 'Asia/Ho_Chi_Minh')->utc();
        $sessionEndAt = Carbon::createFromFormat('Y-m-d\TH:i', $data['session_end_at'], 'Asia/Ho_Chi_Minh')->utc();

        return [
            'data' => $data,
            'lines' => $linesByPair,
            'equipment_type_ids' => $equipmentTypeIds,
            'location_ids' => $locationIds,
            'pickup_at' => $pickupAt,
            'due_at' => $dueAt,
            'usage_room_id' => $usageRoomId,
            'session_start_at' => $sessionStartAt,
            'session_end_at' => $sessionEndAt,
        ];
    }

    private function assertBorrowResources(array $input): void
    {
        $linesByPair = $input['lines'];
        $equipmentTypeIds = $input['equipment_type_ids'];
        $locationIds = $input['location_ids'];
        $usageRoomId = $input['usage_room_id'];
            $activeEquipmentTypeIds = DB::table('equipment_types')
                ->whereIn('id', $equipmentTypeIds)
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if (count($activeEquipmentTypeIds) !== count($equipmentTypeIds)) {
                throw ValidationException::withMessages([
                    'items' => 'Có loại thiết bị không tồn tại hoặc đã ngừng hoạt động. Vui lòng tải lại danh sách.',
                ]);
            }

            if (!DB::table('rooms')->where('id', $usageRoomId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([
                    'usage_room_id' => 'Phòng sử dụng không tồn tại hoặc đã ngừng hoạt động. Vui lòng tải lại danh sách.',
                ]);
            }

            $activeLocationIds = DB::table('locations as l')
                ->join('rooms as r', 'r.id', '=', 'l.room_id')
                ->whereIn('l.id', $locationIds)
                ->where('l.is_active', true)
                ->where('r.is_active', true)
                ->orderBy('l.id')
                ->lockForUpdate()
                ->pluck('l.id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if (count($activeLocationIds) !== count($locationIds)) {
                throw ValidationException::withMessages([
                    'items' => 'Có vị trí không tồn tại hoặc đã ngừng hoạt động. Vui lòng tải lại danh sách.',
                ]);
            }

            $expectedReturns = ExpectedReturns::byPair($input['pickup_at']->format('Y-m-d H:i:s'), now('UTC'));
            foreach ($linesByPair as $line) {
                $balance = DB::table('stock_balances')
                    ->where('equipment_type_id', $line['equipment_type_id'])
                    ->where('location_id', $line['source_location_id'])
                    ->where('physical_condition', 'good')
                    ->where('use_state', 'ready')
                    ->lockForUpdate()
                    ->first(['quantity']);
                $pair = $line['equipment_type_id'].':'.$line['source_location_id'];
                $availableQuantity = (int) ($balance->quantity ?? 0) + ($expectedReturns[$pair] ?? 0);

                if ($line['quantity'] > $availableQuantity) {
                    throw ValidationException::withMessages([
                        'items.'.$line['index'].'.quantity' => 'Số lượng yêu cầu vượt quá số thiết bị sẵn sàng tại vị trí đã chọn. Hiện có '.$availableQuantity.' chiếc.',
                    ]);
                }
            }
    }

    private function readyByPair(): array
    {
        return DB::table('stock_balances as sb')
            ->join('equipment_types as e', 'e.id', '=', 'sb.equipment_type_id')
            ->join('locations as l', 'l.id', '=', 'sb.location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('e.is_active', true)
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->where('sb.physical_condition', 'good')
            ->where('sb.use_state', 'ready')
            ->groupBy('sb.equipment_type_id', 'sb.location_id')
            ->get([
                'sb.equipment_type_id',
                'sb.location_id',
                DB::raw('SUM(sb.quantity) as available_quantity'),
            ])
            ->mapWithKeys(fn ($row) => [
                $row->equipment_type_id.':'.$row->location_id => (int) $row->available_quantity,
            ])
            ->all();
    }

    private function borrowingForm(Request $request, array $items, array $defaults, ?string $repeatWarning, ?object $editing)
    {
        $user = $request->user();
        $isPersonal = $this->isPersonalContext($request);
        $equipmentTypes = DB::table('equipment_types')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
        $locations = DB::table('locations as l')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->orderBy('r.name')
            ->orderBy('l.name')
            ->get(['l.id', 'l.name', 'r.name as room_name']);
        $availability = $this->readyByPair();

        return view('borrowing.create', [
            'equipmentTypes' => $equipmentTypes,
            'locations' => $locations,
            'rooms' => DB::table('rooms')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'availability' => $availability,
            'initialItems' => old('items', $items),
            'defaults' => $defaults,
            'repeatWarning' => $repeatWarning,
            'editing' => $editing,
            'token' => old('token', (string) Str::ulid()),
            'useBorrowerLayout' => $isPersonal || !$user->canManageEquipment(),
            'borrowingRoutePrefix' => $isPersonal || !$user->canManageEquipment() ? 'personal.borrowing.' : 'borrowing.',
            'maintenanceRoutePrefix' => $isPersonal || !$user->canManageEquipment() ? 'personal.maintenance.' : 'maintenance.',
        ]);
    }

    private function recordReturnStockMovement(
        int $returnItemId,
        int $balanceId,
        int $quantity,
        int $actorId,
        string $category,
        Carbon $happenedAt,
        ?int $damageReportId = null
    ): void {
        StockLedger::record([
            'to_balance_id' => $balanceId,
            'quantity' => $quantity,
            'event_kind' => 'return',
            'return_item_id' => $returnItemId,
            'damage_report_id' => $damageReportId,
            'actor_id' => $actorId,
            'idempotency_key' => 'return-'.$returnItemId.'-'.$category,
            'happened_at' => $happenedAt,
        ]);
    }

    private function lockActiveBorrowingResources(iterable $items): array
    {
        $equipmentTypeIds = collect($items)->pluck('equipment_type_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
        $locationIds = collect($items)->pluck('source_location_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $equipmentTypes = DB::table('equipment_types')
            ->whereIn('id', $equipmentTypeIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'code', 'name', 'is_active'])
            ->keyBy(fn ($equipment) => (int) $equipment->id);

        $locations = DB::table('locations')
            ->whereIn('id', $locationIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'name', 'room_id', 'is_active'])
            ->keyBy(fn ($location) => (int) $location->id);

        $roomIds = $locations->pluck('room_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
        $rooms = $roomIds === []
            ? collect()
            : DB::table('rooms')
                ->whereIn('id', $roomIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'name', 'is_active'])
                ->keyBy(fn ($room) => (int) $room->id);

        $errors = [];
        foreach ($equipmentTypeIds as $equipmentTypeId) {
            $equipment = $equipmentTypes->get($equipmentTypeId);
            if (!$equipment) {
                $errors[] = 'Không tìm thấy loại thiết bị mã '.$equipmentTypeId.' trong phiếu.';
            } elseif (!(bool) $equipment->is_active) {
                $errors[] = 'Loại thiết bị '.$equipment->code.' - '.$equipment->name.' đã ngừng hoạt động.';
            }
        }
        foreach ($locationIds as $locationId) {
            $location = $locations->get($locationId);
            if (!$location) {
                $errors[] = 'Không tìm thấy vị trí mã '.$locationId.' trong phiếu.';
                continue;
            }
            if (!(bool) $location->is_active) {
                $errors[] = 'Vị trí '.$location->name.' đã ngừng hoạt động.';
            }

            $room = $rooms->get((int) $location->room_id);
            if (!$room) {
                $errors[] = 'Không tìm thấy phòng của vị trí '.$location->name.'.';
            } elseif (!(bool) $room->is_active) {
                $errors[] = 'Phòng '.$room->name.' chứa vị trí '.$location->name.' đã ngừng hoạt động.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['items' => implode(' ', $errors)]);
        }

        return [
            'equipment_types' => $equipmentTypes->all(),
            'locations' => $locations->all(),
            'rooms' => $rooms->all(),
        ];
    }

    private function peakApprovedQuantity(iterable $requests, string $pickupAt, string $dueAt): int
    {
        $candidateStart = Carbon::parse($pickupAt, 'UTC')->getTimestamp();
        $candidateEnd = Carbon::parse($dueAt, 'UTC')->getTimestamp();
        $events = [];

        foreach ($requests as $approvedRequest) {
            $start = max($candidateStart, Carbon::parse($approvedRequest->pickup_at, 'UTC')->getTimestamp());
            $end = min($candidateEnd, Carbon::parse($approvedRequest->due_at, 'UTC')->getTimestamp());
            if ($start >= $end) {
                continue;
            }

            $quantity = (int) $approvedRequest->quantity;
            $events[$start] = ($events[$start] ?? 0) + $quantity;
            $events[$end] = ($events[$end] ?? 0) - $quantity;
        }

        ksort($events, SORT_NUMERIC);
        $currentQuantity = 0;
        $peakQuantity = 0;
        foreach ($events as $quantityChange) {
            $currentQuantity += $quantityChange;
            $peakQuantity = max($peakQuantity, $currentQuantity);
        }

        return $peakQuantity;
    }

    private function logBorrowingAction(int $actorId, int $requestId, string $action, array $details, Carbon $happenedAt): void
    {
        ActivityLog::record(
            $actorId,
            'borrow_request',
            $requestId,
            $action,
            $details,
            $happenedAt
        );
    }

    private function isEmptyBorrowItem(mixed $line): bool
    {
        if (!is_array($line)) {
            return false;
        }
        if (array_diff(array_keys($line), ['equipment_type_id', 'source_location_id', 'quantity']) !== []) {
            return false;
        }

        $equipment = trim((string) ($line['equipment_type_id'] ?? ''));
        $location = trim((string) ($line['source_location_id'] ?? ''));
        $quantity = trim((string) ($line['quantity'] ?? ''));

        return $equipment === '' && $location === '' && ($quantity === '' || $quantity === '1');
    }

    private function handoverBlockReason(object $borrowRequest, Carbon $now): ?string
    {
        if ($now->lt(Carbon::parse($borrowRequest->pickup_at, 'UTC')->subHours(24))) {
            return 'Chỉ bàn giao được trong vòng 24 giờ trước giờ hẹn nhận.';
        }
        if ($now->gt(Carbon::parse($borrowRequest->due_at, 'UTC'))) {
            return 'Phiếu đã qua hạn trả nên không bàn giao được. Hãy hủy phiếu.';
        }

        return null;
    }

    private function applyStatusLabel(object $borrowRequest, Carbon $now): void
    {
        BorrowRequestStatus::apply($borrowRequest, $now);
    }

    private function isPersonalContext(Request $request): bool
    {
        return $request->is('muon-thiet-bi*');
    }
}
