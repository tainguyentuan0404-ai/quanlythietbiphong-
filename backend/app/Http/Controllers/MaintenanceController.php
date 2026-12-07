<?php

namespace App\Http\Controllers;

use App\Support\MaintenanceActivityFormatter;
use Illuminate\Http\Request;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MaintenanceController
{
    public function lossCases(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $filters = $request->validate([
            'q' => 'nullable|string|max:255',
            'status' => 'nullable|in:open,closed',
        ]);

        $query = $this->lossCaseQuery()->orderByRaw("CASE WHEN lc.status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('lc.id');
        if (!empty($filters['q'])) {
            $keyword = '%'.$filters['q'].'%';
            $query->where(function ($search) use ($keyword) {
                $search->whereLike('e.code', $keyword)
                    ->orWhereLike('e.name', $keyword)
                    ->orWhereLike('borrower.full_name', $keyword)
                    ->orWhereRaw('CAST(lc.id AS CHAR) LIKE ?', [$keyword])
                    ->orWhereRaw('CAST(br.id AS CHAR) LIKE ?', [$keyword]);
            });
        }
        if (!empty($filters['status'])) {
            $query->where('lc.status', $filters['status']);
        }

        return view('maintenance.loss-cases', [
            'lossCases' => $query->paginate(15)->withQueryString(),
            'filters' => $filters,
            'openCount' => DB::table('loss_cases')->where('status', 'open')->count(),
            'totalCount' => DB::table('loss_cases')->count(),
        ]);
    }

    public function showLossCase(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $lossCase = $this->lossCaseQuery()->where('lc.id', $id)->first();
        abort_unless($lossCase, 404);

        $damageReports = DB::table('damage_reports as dr')
            ->join('users as reporter', 'reporter.id', '=', 'dr.reporter_id')
            ->where('dr.return_item_id', $lossCase->return_item_id)
            ->orderBy('dr.reported_at')
            ->orderBy('dr.id')
            ->get([
                'dr.id',
                'dr.quantity',
                'dr.description',
                'dr.status',
                'dr.reported_at',
                'reporter.full_name as reporter_name',
            ]);
        $recoveries = DB::table('stock_movements as sm')
            ->join('stock_balances as sb', 'sb.id', '=', 'sm.to_balance_id')
            ->join('locations as l', 'l.id', '=', 'sb.location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->join('users as actor', 'actor.id', '=', 'sm.actor_id')
            ->where('sm.return_item_id', $lossCase->return_item_id)
            ->where('sm.event_kind', 'loss_recovery')
            ->orderBy('sm.happened_at')
            ->orderBy('sm.id')
            ->get([
                'sm.id',
                'sm.quantity',
                'sm.happened_at',
                'sb.physical_condition',
                'sb.use_state',
                'r.name as room_name',
                'l.name as location_name',
                'actor.full_name as actor_name',
            ]);
        $locations = DB::table('locations as l')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->orderBy('r.name')
            ->orderBy('l.name')
            ->get(['l.id', 'l.name', 'r.name as room_name']);
        $activityLogs = DB::table('activity_logs as a')
            ->leftJoin('users as actor', 'actor.id', '=', 'a.actor_id')
            ->where('a.subject_type', 'loss_case')
            ->where('a.subject_id', $id)
            ->orderBy('a.happened_at')
            ->orderBy('a.id')
            ->get(['a.action', 'a.details_json', 'a.happened_at', 'actor.full_name as actor_name'])
            ->map(function ($activity) {
                $details = $activity->details_json === null
                    ? []
                    : json_decode($activity->details_json, true, 512, JSON_THROW_ON_ERROR);
                $activity->details = is_array($details) ? $details : [];
                $activity->summary_items = MaintenanceActivityFormatter::items($activity->details);
                $activity->action_label = [
                    'open' => 'Mở hồ sơ thất lạc',
                    'recover' => 'Thu hồi thiết bị thất lạc',
                    'write_off' => 'Ghi giảm thiết bị thất lạc',
                    'close' => 'Đóng hồ sơ thất lạc',
                ][$activity->action] ?? $activity->action;

                return $activity;
            });

        return view('maintenance.loss-case', [
            'lossCase' => $lossCase,
            'damageReports' => $damageReports,
            'recoveries' => $recoveries,
            'locations' => $locations,
            'activityLogs' => $activityLogs,
        ]);
    }

    public function resolveLossCase(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canManageEquipment(), 403);
        $data = $request->validate([
            'recovered_quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'written_off_quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'destination_location_id' => ['nullable', 'integer', 'min:1'],
            'physical_condition' => ['nullable', 'in:good,damaged'],
            'damage_description' => ['nullable', 'string', 'max:2000'],
        ], [
            'recovered_quantity.required' => 'Vui lòng nhập tổng số lượng đã thu hồi.',
            'recovered_quantity.integer' => 'Số lượng thu hồi phải là số nguyên không âm.',
            'recovered_quantity.min' => 'Số lượng thu hồi không được âm.',
            'recovered_quantity.max' => 'Số lượng thu hồi vượt giới hạn cho phép.',
            'written_off_quantity.required' => 'Vui lòng nhập tổng số lượng đã ghi giảm.',
            'written_off_quantity.integer' => 'Số lượng ghi giảm phải là số nguyên không âm.',
            'written_off_quantity.min' => 'Số lượng ghi giảm không được âm.',
            'written_off_quantity.max' => 'Số lượng ghi giảm vượt giới hạn cho phép.',
            'destination_location_id.integer' => 'Vị trí nhập kho không hợp lệ.',
            'destination_location_id.min' => 'Vị trí nhập kho không hợp lệ.',
            'physical_condition.in' => 'Tình trạng thiết bị thu hồi không hợp lệ.',
            'damage_description.max' => 'Mô tả hư hỏng không được vượt quá 2.000 ký tự.',
        ]);

        $changed = DB::transaction(function () use ($data, $id, $user) {
            $lossCase = DB::table('loss_cases')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();
            abort_unless($lossCase, 404);
            if ($lossCase->status !== 'open') {
                throw ValidationException::withMessages([
                    'loss_case' => 'Hồ sơ thất lạc đã đóng và không thể xử lý thêm.',
                ]);
            }

            $oldRecovered = (int) $lossCase->recovered_quantity;
            $oldWrittenOff = (int) $lossCase->written_off_quantity;
            $newRecovered = (int) $data['recovered_quantity'];
            $newWrittenOff = (int) $data['written_off_quantity'];
            $quantityDecreaseErrors = [];
            if ($newRecovered < $oldRecovered) {
                $quantityDecreaseErrors['recovered_quantity'] = 'Số lượng đã thu hồi chỉ được tăng, không được giảm so với hồ sơ hiện tại.';
            }
            if ($newWrittenOff < $oldWrittenOff) {
                $quantityDecreaseErrors['written_off_quantity'] = 'Số lượng đã ghi giảm chỉ được tăng, không được giảm so với hồ sơ hiện tại.';
            }
            if ($quantityDecreaseErrors !== []) {
                throw ValidationException::withMessages($quantityDecreaseErrors);
            }
            if ($newRecovered + $newWrittenOff > (int) $lossCase->quantity) {
                throw ValidationException::withMessages([
                    'loss_case' => 'Tổng số lượng thu hồi và ghi giảm không được vượt số lượng thất lạc.',
                ]);
            }

            $recoveredDelta = $newRecovered - $oldRecovered;
            $writtenOffDelta = $newWrittenOff - $oldWrittenOff;
            $returnItem = DB::table('return_items as ri')
                ->join('handover_items as hi', 'hi.id', '=', 'ri.handover_item_id')
                ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                ->where('ri.id', $lossCase->return_item_id)
                ->lockForUpdate()
                ->first([
                    'ri.id',
                    'ri.missing_quantity',
                    'bri.equipment_type_id',
                ]);
            abort_unless($returnItem, 404);
            if ((int) $returnItem->missing_quantity !== (int) $lossCase->quantity) {
                throw ValidationException::withMessages([
                    'loss_case' => 'Số lượng hồ sơ không khớp dòng trả thiết bị; cần kiểm tra dữ liệu trước khi xử lý.',
                ]);
            }

            $isClosed = $newRecovered + $newWrittenOff === (int) $lossCase->quantity;
            if ($recoveredDelta === 0 && $writtenOffDelta === 0 && !$isClosed) {
                return false;
            }

            $now = now('UTC');
            $balance = null;
            $movementId = null;
            $damageReportId = null;
            $locationId = null;
            $condition = null;
            if ($recoveredDelta > 0) {
                $locationId = isset($data['destination_location_id'])
                    ? (int) $data['destination_location_id']
                    : null;
                $condition = $data['physical_condition'] ?? null;
                if ($locationId === null || $condition === null) {
                    throw ValidationException::withMessages([
                        'destination_location_id' => 'Khi tăng số lượng thu hồi, phải chọn vị trí và tình trạng thiết bị.',
                    ]);
                }
                $location = DB::table('locations as l')
                    ->join('rooms as r', 'r.id', '=', 'l.room_id')
                    ->where('l.id', $locationId)
                    ->where('l.is_active', true)
                    ->where('r.is_active', true)
                    ->lockForUpdate()
                    ->first(['l.id']);
                if (!$location) {
                    throw ValidationException::withMessages([
                        'destination_location_id' => 'Vị trí nhập kho không tồn tại hoặc đã ngừng hoạt động.',
                    ]);
                }
                if ($condition === 'damaged' && trim($data['damage_description'] ?? '') === '') {
                    throw ValidationException::withMessages([
                        'damage_description' => 'Vui lòng mô tả hư hỏng của thiết bị được thu hồi.',
                    ]);
                }

                $useState = $condition === 'good' ? 'ready' : 'blocked';
                $balance = $this->lockOrCreateBalance(
                    (int) $returnItem->equipment_type_id,
                    $locationId,
                    $condition,
                    $useState
                );
                $this->increaseBalance($balance, $recoveredDelta);
                if ($condition === 'damaged') {
                    $damageReportId = DB::table('damage_reports')->insertGetId([
                        'equipment_type_id' => $returnItem->equipment_type_id,
                        'quantity' => $recoveredDelta,
                        'source_balance_id' => $balance->id,
                        'handover_item_id' => null,
                        'return_item_id' => $returnItem->id,
                        'reporter_id' => $user->id,
                        'description' => trim($data['damage_description']),
                        'status' => 'open',
                        'reported_at' => $now,
                    ]);
                    DB::table('activity_logs')->insert([
                        'actor_id' => $user->id,
                        'subject_type' => 'damage_report',
                        'subject_id' => $damageReportId,
                        'action' => 'report',
                        'details_json' => json_encode([
                            'return_item_id' => (int) $returnItem->id,
                            'loss_case_id' => $id,
                            'quantity' => $recoveredDelta,
                            'source_balance_id' => (int) $balance->id,
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'happened_at' => $now,
                    ]);
                }
                $movementId = DB::table('stock_movements')->insertGetId([
                    'from_balance_id' => null,
                    'to_balance_id' => $balance->id,
                    'quantity' => $recoveredDelta,
                    'event_kind' => 'loss_recovery',
                    'handover_item_id' => null,
                    'return_item_id' => $returnItem->id,
                    'damage_report_id' => $damageReportId,
                    'maintenance_job_id' => null,
                    'inventory_item_id' => null,
                    'actor_id' => $user->id,
                    'idempotency_key' => 'loss-recovery-'.$lossCase->id.'-'.$newRecovered,
                    'happened_at' => $now,
                ]);
            }

            $updated = DB::table('loss_cases')
                ->where('id', $id)
                ->where('status', 'open')
                ->update([
                    'recovered_quantity' => $newRecovered,
                    'written_off_quantity' => $newWrittenOff,
                    'status' => $isClosed ? 'closed' : 'open',
                    'resolved_by' => $isClosed ? $user->id : null,
                    'resolved_at' => $isClosed ? $now : null,
                ]);
            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'loss_case' => 'Trạng thái hồ sơ đã thay đổi. Giao dịch đã được hủy.',
                ]);
            }

            if ($recoveredDelta > 0) {
                DB::table('activity_logs')->insert([
                    'actor_id' => $user->id,
                    'subject_type' => 'loss_case',
                    'subject_id' => $id,
                    'action' => 'recover',
                    'details_json' => json_encode([
                        'recovered_delta' => $recoveredDelta,
                        'recovered_total' => $newRecovered,
                        'destination_location_id' => $locationId,
                        'physical_condition' => $condition,
                        'stock_movement_id' => $movementId,
                        'damage_report_id' => $damageReportId,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'happened_at' => $now,
                ]);
            }
            if ($writtenOffDelta > 0) {
                DB::table('activity_logs')->insert([
                    'actor_id' => $user->id,
                    'subject_type' => 'loss_case',
                    'subject_id' => $id,
                    'action' => 'write_off',
                    'details_json' => json_encode([
                        'written_off_delta' => $writtenOffDelta,
                        'written_off_total' => $newWrittenOff,
                        'recovered_total' => $newRecovered,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'happened_at' => $now,
                ]);
            }
            if ($isClosed) {
                DB::table('activity_logs')->insert([
                    'actor_id' => $user->id,
                    'subject_type' => 'loss_case',
                    'subject_id' => $id,
                    'action' => 'close',
                    'details_json' => json_encode([
                        'quantity' => (int) $lossCase->quantity,
                        'recovered_quantity' => $newRecovered,
                        'written_off_quantity' => $newWrittenOff,
                        'resolved_by' => $user->id,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'happened_at' => $now,
                ]);
            }

            return true;
        });

        return redirect()->route('maintenance.loss-cases.show', $id)
            ->with('status', $changed
                ? 'Đã cập nhật tiến độ xử lý hồ sơ thất lạc.'
                : 'Không có thay đổi mới; số liệu hồ sơ được giữ nguyên.');
    }

    public function createDamageReport(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $isPersonal = $this->isPersonalContext($request);
        $canManage = !$isPersonal && $user->canManageEquipment();

        return view('maintenance.create-report', [
                'submissionToken' => (string) Str::ulid(),
                'stockBalances' => $canManage ? $this->reportableStockBalances() : collect(),
                'handoverItems' => $this->reportableHandoverItems($user->id, $canManage),
                'returnItems' => $canManage ? $this->reportableReturnItems($user->id, true) : collect(),
                'useBorrowerLayout' => $isPersonal || !$user->canManageEquipment(),
                'maintenanceRoutePrefix' => $isPersonal ? 'personal.maintenance.' : 'maintenance.',
                'borrowingRoutePrefix' => $isPersonal ? 'personal.borrowing.' : 'borrowing.',
        ]);
    }

    public function storeDamageReport(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $isPersonal = $this->isPersonalContext($request);
        $canManage = !$isPersonal && $user->canManageEquipment();
        $data = $request->validate([
                'source' => ['required', 'string', 'regex:/^(stock|handover|return):[1-9][0-9]*$/'],
                'quantity' => ['required', 'integer', 'min:1', 'max:4294967295'],
                'description' => ['required', 'string', 'max:5000'],
                'submission_token' => ['required', 'ulid'],
        ], [
                'source.required' => 'Vui lòng chọn nguồn thiết bị bị hỏng.',
                'source.regex' => 'Nguồn thiết bị bị hỏng không hợp lệ.',
                'quantity.required' => 'Vui lòng nhập số lượng thiết bị hỏng.',
                'quantity.integer' => 'Số lượng hỏng phải là số nguyên.',
                'quantity.min' => 'Số lượng hỏng phải lớn hơn 0.',
                'quantity.max' => 'Số lượng hỏng vượt giới hạn cho phép.',
                'description.required' => 'Vui lòng mô tả sự cố.',
                'description.string' => 'Mô tả sự cố không hợp lệ.',
                'description.max' => 'Mô tả sự cố không được vượt quá 5.000 ký tự.',
                'submission_token.required' => 'Biểu mẫu đã hết hạn. Vui lòng tải lại trang.',
                'submission_token.ulid' => 'Mã gửi báo cáo không hợp lệ. Vui lòng tải lại trang.',
        ]);
        [$sourceType, $sourceId] = explode(':', $data['source'], 2);
        if (in_array($sourceType, ['stock', 'return'], true)) {
            abort_unless($canManage, 403);
        }
        $quantity = (int) $data['quantity'];
        $description = trim($data['description']);
        if ($description === '') {
                throw ValidationException::withMessages([
                    'description' => 'Vui lòng mô tả sự cố.',
                ]);
        }

        [$reportId, $alreadySubmitted] = DB::transaction(function () use ($data, $description, $quantity, $sourceId, $sourceType, $user, $canManage) {
                DB::table('users')
                    ->where('id', $user->id)
                    ->lockForUpdate()
                    ->first(['id']);

                return match ($sourceType) {
                    'stock' => $this->reportWarehouseDamage(
                        (int) $sourceId,
                        $quantity,
                        $description,
                        $data['submission_token'],
                        $user->id
                    ),
                    'handover' => $this->reportBorrowedDamage(
                        (int) $sourceId,
                        $quantity,
                        $description,
                        $data['submission_token'],
                        $user,
                        $canManage
                    ),
                    'return' => $this->reportReturnedDamage(
                        (int) $sourceId,
                        $quantity,
                        $description,
                        $data['submission_token'],
                        $user
                    ),
                };
        });

        return redirect()->route($isPersonal ? 'personal.maintenance.reports.show' : 'maintenance.reports.show', $reportId)
                ->with('status', $alreadySubmitted
                    ? 'Báo cáo này đã được ghi nhận trước đó.'
                    : 'Đã gửi báo cáo hư hỏng thiết bị.');
    }

    public function showDamageReport(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $isPersonal = $this->isPersonalContext($request);
        $canManage = !$isPersonal && $user->canManageEquipment();

        $query = $this->damageReportQuery()->where('dr.id', $id);
        if (!$canManage) {
                $query->where('dr.reporter_id', $user->id);
        }
        $report = $query->first();
        abort_unless($report, 404);

        $jobs = DB::table('maintenance_jobs as mj')
                ->leftJoin('users as technician', 'technician.id', '=', 'mj.technician_id')
                ->leftJoin('stock_balances as sb', 'sb.id', '=', 'mj.source_balance_id')
                ->leftJoin('locations as l', 'l.id', '=', 'sb.location_id')
                ->leftJoin('rooms as r', 'r.id', '=', 'l.room_id')
                ->where('mj.damage_report_id', $id)
                ->orderBy('mj.id')
                ->get([
                    'mj.id',
                    'mj.quantity',
                    'mj.status',
                    'mj.source_balance_id',
                    'mj.technician_id',
                    'mj.planned_at',
                    'mj.started_at',
                    'mj.accepted_at',
                    'mj.repaired_quantity',
                    'mj.damaged_quantity',
                    'mj.retired_quantity',
                    'technician.full_name as technician_name',
                    'r.name as room_name',
                    'l.name as location_name',
                ]);
        $assignedQuantity = (int) DB::table('maintenance_jobs')
                ->where('damage_report_id', $id)
                ->sum('quantity');
        $activityLogs = DB::table('activity_logs as a')
                ->leftJoin('users as actor', 'actor.id', '=', 'a.actor_id')
                ->where('a.subject_type', 'damage_report')
                ->where('a.subject_id', $id)
                ->orderBy('a.happened_at')
                ->orderBy('a.id')
                ->get(['a.action', 'a.details_json', 'a.happened_at', 'actor.full_name as actor_name'])
                ->map(function ($activity) {
                    $activity->details = $activity->details_json === null
                        ? []
                        : json_decode($activity->details_json, true, 512, JSON_THROW_ON_ERROR);
                    $activity->summary_items = MaintenanceActivityFormatter::items($activity->details);
                    $activity->action_label = [
                        'report' => 'Gửi báo cáo hư hỏng',
                        'accept' => 'Tiếp nhận và lập lịch bảo trì',
                        'close' => 'Hoàn tất xử lý báo cáo',
                        'verify_return' => 'Đối chiếu tình trạng khi trả',
                    ][$activity->action] ?? $activity->action;

                    return $activity;
                });

        return view('maintenance.report', [
                'report' => $report,
                'jobs' => $jobs,
                'remainingQuantity' => max(0, (int) $report->quantity - $assignedQuantity),
                'canManage' => $canManage,
                'activityLogs' => $activityLogs,
                'useBorrowerLayout' => $isPersonal || !$user->canManageEquipment(),
                'maintenanceRoutePrefix' => $isPersonal ? 'personal.maintenance.' : 'maintenance.',
                'borrowingRoutePrefix' => $isPersonal ? 'personal.borrowing.' : 'borrowing.',
        ]);
    }

    public function maintenanceJobs(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $filters = $request->validate([
            'q' => 'nullable|string|max:255',
            'status' => 'nullable|string|max:32',
        ]);
        $query = $this->maintenanceJobQuery();
        if (!empty($filters['q'])) {
            $keyword = '%'.$filters['q'].'%';
            $query->where(function ($search) use ($keyword) {
                $search->whereLike('e.code', $keyword)
                    ->orWhereLike('e.name', $keyword)
                    ->orWhereLike('technician.full_name', $keyword)
                    ->orWhereLike('dr.description', $keyword)
                    ->orWhereRaw('CAST(mj.id AS CHAR) LIKE ?', [$keyword])
                    ->orWhereRaw('CAST(dr.id AS CHAR) LIKE ?', [$keyword]);
            });
        }
        if (!empty($filters['status'])) {
            $query->where('mj.status', $filters['status']);
        }

        return view('maintenance.jobs-index', [
            'jobs' => $query
                ->orderByRaw('mj.planned_at IS NULL, mj.planned_at ASC')
                ->orderByDesc('mj.id')
                ->paginate(15)
                ->withQueryString(),
            'filters' => $filters,
            'statuses' => DB::table('maintenance_jobs')->distinct()->orderBy('status')->pluck('status'),
            'scheduledCount' => DB::table('maintenance_jobs')->where('status', 'scheduled')->count(),
            'inProgressCount' => DB::table('maintenance_jobs')->where('status', 'in_progress')->count(),
            'completedCount' => DB::table('maintenance_jobs')->where('status', 'accepted')->count(),
        ]);
    }

    public function createMaintenanceJob(Request $request, int $reportId)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $report = $this->damageReportQuery()->where('dr.id', $reportId)->first();
        abort_unless($report, 404);
        abort_unless(in_array($report->status, ['open', 'in_progress'], true), 404);

        $assignedQuantity = (int) DB::table('maintenance_jobs')
            ->where('damage_report_id', $reportId)
            ->sum('quantity');
        $remainingQuantity = max(0, (int) $report->quantity - $assignedQuantity);
        $source = $this->maintenanceSourceAvailability($report, false);
        $maxSchedulable = $source['physical_expected']
            ? min($remainingQuantity, (int) $source['available'])
            : $remainingQuantity;
        $technicians = DB::table('users as u')
            ->join('roles as role', 'role.id', '=', 'u.role_id')
            ->where('role.code', 'staff')
            ->where('u.is_active', true)
            ->orderBy('u.full_name')
            ->get(['u.id', 'u.full_name']);

        return view('maintenance.job-create', [
            'report' => $report,
            'remainingQuantity' => $remainingQuantity,
            'source' => $source,
            'maxSchedulable' => $maxSchedulable,
            'technicians' => $technicians,
            'submissionToken' => (string) Str::ulid(),
        ]);
    }

    public function storeMaintenanceJob(Request $request, int $reportId)
    {
        $user = $request->user();
        abort_unless($user->canManageEquipment(), 403);
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'technician_id' => ['required', 'integer', 'min:1'],
            'planned_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'submission_token' => ['required', 'ulid'],
        ], [
            'quantity.required' => 'Vui lòng nhập số lượng thiết bị cần bảo trì.',
            'quantity.integer' => 'Số lượng cần bảo trì phải là số nguyên.',
            'quantity.min' => 'Số lượng cần bảo trì phải lớn hơn 0.',
            'quantity.max' => 'Số lượng cần bảo trì vượt giới hạn cho phép.',
            'technician_id.required' => 'Vui lòng chọn người phụ trách kỹ thuật.',
            'technician_id.integer' => 'Tài khoản kỹ thuật được chọn không hợp lệ.',
            'technician_id.min' => 'Tài khoản kỹ thuật được chọn không hợp lệ.',
            'planned_at.date_format' => 'Thời gian dự kiến không đúng định dạng.',
            'submission_token.required' => 'Biểu mẫu đã hết hạn. Vui lòng tải lại trang.',
            'submission_token.ulid' => 'Mã gửi lịch bảo trì không hợp lệ.',
        ]);
        $quantity = (int) $data['quantity'];
        $technicianId = (int) $data['technician_id'];
        $plannedAt = isset($data['planned_at']) && $data['planned_at'] !== ''
            ? \Illuminate\Support\Carbon::createFromFormat(
                'Y-m-d\TH:i',
                $data['planned_at'],
                'Asia/Ho_Chi_Minh'
            )->utc()->format('Y-m-d H:i:s')
            : null;

        [$jobId, $alreadyScheduled] = DB::transaction(function () use (
            $data,
            $plannedAt,
            $quantity,
            $reportId,
            $technicianId,
            $user
        ) {
            DB::table('users')
                ->where('id', $user->id)
                ->lockForUpdate()
                ->first(['id']);

            $report = DB::table('damage_reports')
                ->where('id', $reportId)
                ->lockForUpdate()
                ->first();
            abort_unless($report, 404);

            $duplicateId = $this->resolveDuplicateScheduledJob(
                $reportId,
                $user->id,
                $data['submission_token'],
                $quantity,
                $technicianId,
                $plannedAt
            );
            if ($duplicateId !== null) {
                return [$duplicateId, true];
            }
            if (!in_array($report->status, ['open', 'in_progress'], true)) {
                throw ValidationException::withMessages([
                    'report' => 'Báo cáo hư hỏng không còn ở trạng thái có thể lập lịch.',
                ]);
            }

            $technician = DB::table('users as u')
                ->join('roles as role', 'role.id', '=', 'u.role_id')
                ->where('u.id', $technicianId)
                ->where('u.is_active', true)
                ->where('role.code', 'staff')
                ->lockForUpdate()
                ->first(['u.id']);
            if (!$technician) {
                throw ValidationException::withMessages([
                    'technician_id' => 'Người phụ trách phải là tài khoản nhân viên đang hoạt động.',
                ]);
            }

            $assignedQuantity = (int) DB::table('maintenance_jobs')
                ->where('damage_report_id', $reportId)
                ->sum('quantity');
            $remainingQuantity = (int) $report->quantity - $assignedQuantity;
            if ($remainingQuantity < 0 || $quantity > $remainingQuantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'Số lượng vượt phần thiết bị hỏng chưa được phân công xử lý.',
                ]);
            }

            $source = $this->maintenanceSourceAvailability($report, true);
            if ($source['physical_expected'] && $quantity > (int) $source['available']) {
                throw ValidationException::withMessages([
                    'quantity' => 'Tồn hỏng chờ xử lý chưa phân công tại vị trí không đủ số lượng đã chọn.',
                ]);
            }
            if (!$source['physical_expected']
                && ($report->handover_item_id === null || $report->return_item_id !== null)
            ) {
                throw ValidationException::withMessages([
                    'report' => 'Không xác định được nguồn thiết bị thực tế để lập lịch bảo trì.',
                ]);
            }

            $now = now('UTC');
            $jobId = DB::table('maintenance_jobs')->insertGetId([
                'damage_report_id' => $reportId,
                'equipment_type_id' => $report->equipment_type_id,
                'source_balance_id' => $source['balance'] ? $source['balance']->id : null,
                'quantity' => $quantity,
                'technician_id' => $technicianId,
                'planned_at' => $plannedAt,
                'started_at' => null,
                'accepted_at' => null,
                'status' => 'scheduled',
                'repaired_quantity' => 0,
                'damaged_quantity' => 0,
                'retired_quantity' => 0,
                'cost_amount' => null,
            ]);

            if ($report->status === 'open') {
                $updated = DB::table('damage_reports')
                    ->where('id', $reportId)
                    ->where('status', 'open')
                    ->update(['status' => 'in_progress']);
                if ($updated !== 1) {
                    throw ValidationException::withMessages([
                        'report' => 'Trạng thái báo cáo đã thay đổi; lịch bảo trì chưa được lưu.',
                    ]);
                }
                DB::table('activity_logs')->insert([
                    'actor_id' => $user->id,
                    'subject_type' => 'damage_report',
                    'subject_id' => $reportId,
                    'action' => 'accept',
                    'details_json' => json_encode([
                        'maintenance_job_id' => $jobId,
                        'quantity' => $quantity,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'happened_at' => $now,
                ]);
            }

            DB::table('activity_logs')->insert([
                'actor_id' => $user->id,
                'subject_type' => 'maintenance_job',
                'subject_id' => $jobId,
                'action' => 'schedule',
                'details_json' => json_encode([
                    'damage_report_id' => $reportId,
                    'quantity' => $quantity,
                    'technician_id' => $technicianId,
                    'planned_at' => $plannedAt,
                    'source_balance_id' => $source['balance'] ? (int) $source['balance']->id : null,
                    'submission_token' => $data['submission_token'],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'happened_at' => $now,
            ]);

            return [$jobId, false];
        });

        return redirect()->route('maintenance.jobs.show', $jobId)
            ->with('status', $alreadyScheduled
                ? 'Lịch bảo trì này đã được ghi nhận trước đó.'
                : 'Đã tiếp nhận báo cáo và lập lịch bảo trì.');
    }

    public function showMaintenanceJob(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $job = $this->maintenanceJobQuery()->where('mj.id', $id)->first();
        abort_unless($job, 404);
        $executionDuration = null;
        if ($job->started_at !== null) {
            $startedAt = \Illuminate\Support\Carbon::parse($job->started_at, 'UTC');
            $endedAt = $job->accepted_at !== null
                ? \Illuminate\Support\Carbon::parse($job->accepted_at, 'UTC')
                : now('UTC');
            $elapsedMinutes = max(0, (int) $startedAt->diffInMinutes($endedAt));
            $executionDuration = intdiv($elapsedMinutes, 60).' giờ '.($elapsedMinutes % 60).' phút';
            if ($job->accepted_at === null) {
                $executionDuration .= ' (đang thực hiện)';
            }
        }

        $movements = DB::table('stock_movements as sm')
            ->leftJoin('stock_balances as source', 'source.id', '=', 'sm.from_balance_id')
            ->join('stock_balances as destination', 'destination.id', '=', 'sm.to_balance_id')
            ->join('locations as l', 'l.id', '=', 'destination.location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('sm.maintenance_job_id', $id)
            ->where('sm.event_kind', 'maintenance')
            ->orderBy('sm.id')
            ->get([
                'sm.quantity',
                'sm.happened_at',
                'source.physical_condition as source_condition',
                'source.use_state as source_use_state',
                'destination.physical_condition',
                'destination.use_state',
                'r.name as room_name',
                'l.name as location_name',
            ]);
        $activityLogs = DB::table('activity_logs as a')
            ->leftJoin('users as actor', 'actor.id', '=', 'a.actor_id')
            ->where('a.subject_type', 'maintenance_job')
            ->where('a.subject_id', $id)
            ->orderBy('a.happened_at')
            ->orderBy('a.id')
            ->get(['a.action', 'a.details_json', 'a.happened_at', 'actor.full_name as actor_name'])
            ->map(function ($activity) {
                $activity->details = $activity->details_json === null
                    ? []
                    : json_decode($activity->details_json, true, 512, JSON_THROW_ON_ERROR);
                $activity->summary_items = MaintenanceActivityFormatter::items($activity->details);
                $activity->action_label = [
                    'schedule' => 'Lập lịch bảo trì',
                    'start' => 'Bắt đầu bảo trì',
                    'progress' => 'Cập nhật kết quả xử lý',
                    'accept' => 'Nghiệm thu bảo trì',
                ][$activity->action] ?? $activity->action;

                return $activity;
            });

        $isAssignedTechnician = $request->user()->canManageEquipment()
            && (int) $job->technician_id === (int) $request->user()->id;

        return view('maintenance.job-show', [
            'job' => $job,
            'movements' => $movements,
            'activityLogs' => $activityLogs,
            'executionDuration' => $executionDuration,
            'canStart' => $isAssignedTechnician,
            'canUpdateProgress' => $isAssignedTechnician,
            'canAccept' => $request->user()->canManageEquipment(),
        ]);
    }

    public function startMaintenanceJob(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canManageEquipment(), 403);
        DB::transaction(function () use ($id, $user) {
            $job = DB::table('maintenance_jobs')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();
            abort_unless($job, 404);
            if ($job->status !== 'scheduled' || $job->started_at !== null) {
                throw ValidationException::withMessages([
                    'job' => 'Chỉ công việc đã lập lịch và chưa bắt đầu mới được chuyển sang bảo trì.',
                ]);
            }
            if ($job->technician_id === null) {
                throw ValidationException::withMessages([
                    'job' => 'Chỉ công việc đã được phân công người phụ trách mới được bắt đầu.',
                ]);
            }
            abort_unless((int) $job->technician_id === (int) $user->id, 403);

            $report = DB::table('damage_reports')
                ->where('id', $job->damage_report_id)
                ->lockForUpdate()
                ->first();
            abort_unless($report, 404);
            $source = $this->maintenanceSourceAvailability($report, true);
            $balance = $source['balance'];
            if ($source['return_damage_quantity'] !== null
                && $source['return_allocated_quantity'] > $source['return_damage_quantity']
            ) {
                throw ValidationException::withMessages([
                    'job' => 'Tổng số lượng công việc vượt số thiết bị hỏng đã xác nhận khi trả.',
                ]);
            }
            if (!$balance) {
                throw ValidationException::withMessages([
                    'job' => 'Thiết bị chưa có trong kho hỏng chờ xử lý; chỉ có thể bắt đầu bảo trì sau khi thiết bị được trả về.',
                ]);
            }
            if ($job->source_balance_id !== null
                && (int) $job->source_balance_id !== (int) $balance->id
            ) {
                throw ValidationException::withMessages([
                    'job' => 'Vị trí tồn kho của thiết bị đã thay đổi; cần kiểm tra báo cáo trước khi bắt đầu.',
                ]);
            }

            $reservedForOtherJobs = (int) DB::table('maintenance_jobs')
                ->where('source_balance_id', $balance->id)
                ->where('status', 'scheduled')
                ->where('id', '<>', $id)
                ->sum('quantity');
            if ((int) $balance->quantity < (int) $job->quantity + $reservedForOtherJobs) {
                throw ValidationException::withMessages([
                    'job' => 'Tồn hỏng chờ xử lý không đủ sau khi tính các lịch bảo trì đã được phân công.',
                ]);
            }

            $maintenanceBalance = $this->lockOrCreateBalance(
                (int) $job->equipment_type_id,
                (int) $balance->location_id,
                'damaged',
                'maintenance'
            );
            if ((int) $maintenanceBalance->quantity > 4294967295 - (int) $job->quantity) {
                throw ValidationException::withMessages([
                    'job' => 'Số lượng tồn kho bảo trì sau cập nhật vượt giới hạn dữ liệu.',
                ]);
            }
            if (DB::table('stock_balances')
                ->where('id', $balance->id)
                ->where('quantity', '>=', $job->quantity)
                ->decrement('quantity', $job->quantity) !== 1
            ) {
                throw new \RuntimeException('Unable to decrement damaged stock for maintenance.');
            }
            if (DB::table('stock_balances')
                ->where('id', $maintenanceBalance->id)
                ->increment('quantity', $job->quantity) !== 1
            ) {
                throw new \RuntimeException('Unable to increase maintenance stock.');
            }

            $now = now('UTC');
            $updated = DB::table('maintenance_jobs')
                ->where('id', $id)
                ->where('status', 'scheduled')
                ->whereNull('started_at')
                ->update([
                    'source_balance_id' => $balance->id,
                    'status' => 'in_progress',
                    'started_at' => $now,
                ]);
            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'job' => 'Trạng thái công việc đã thay đổi; giao dịch đã được hủy.',
                ]);
            }

            $movementId = DB::table('stock_movements')->insertGetId([
                'from_balance_id' => $balance->id,
                'to_balance_id' => $maintenanceBalance->id,
                'quantity' => $job->quantity,
                'event_kind' => 'maintenance',
                'handover_item_id' => null,
                'return_item_id' => $report->return_item_id,
                'damage_report_id' => $report->id,
                'maintenance_job_id' => $id,
                'inventory_item_id' => null,
                'actor_id' => $user->id,
                'idempotency_key' => 'maintenance-start-'.$id,
                'happened_at' => $now,
            ]);
            DB::table('activity_logs')->insert([
                'actor_id' => $user->id,
                'subject_type' => 'maintenance_job',
                'subject_id' => $id,
                'action' => 'start',
                'details_json' => json_encode([
                    'quantity' => (int) $job->quantity,
                    'source_balance_id' => (int) $balance->id,
                    'maintenance_balance_id' => (int) $maintenanceBalance->id,
                    'stock_movement_id' => $movementId,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'happened_at' => $now,
            ]);
        });

        return redirect()->route('maintenance.jobs.show', $id)
            ->with('status', 'Đã bắt đầu bảo trì và chuyển thiết bị sang nhóm tồn kho maintenance.');
    }

    public function updateMaintenanceProgress(Request $request, int $id)
    {
        $data = $request->validate([
            'repaired_quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'damaged_quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'retired_quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'cost_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
        ], [
            'repaired_quantity.required' => 'Vui lòng nhập số lượng đã sửa được.',
            'damaged_quantity.required' => 'Vui lòng nhập số lượng vẫn còn hỏng.',
            'retired_quantity.required' => 'Vui lòng nhập số lượng không thể sửa.',
            'repaired_quantity.integer' => 'Số lượng sửa được phải là số nguyên.',
            'repaired_quantity.min' => 'Số lượng sửa được không được âm.',
            'repaired_quantity.max' => 'Số lượng sửa được vượt giới hạn cho phép.',
            'damaged_quantity.integer' => 'Số lượng còn hỏng phải là số nguyên.',
            'damaged_quantity.min' => 'Số lượng còn hỏng không được âm.',
            'damaged_quantity.max' => 'Số lượng còn hỏng vượt giới hạn cho phép.',
            'retired_quantity.integer' => 'Số lượng không thể sửa phải là số nguyên.',
            'retired_quantity.min' => 'Số lượng không thể sửa không được âm.',
            'retired_quantity.max' => 'Số lượng không thể sửa vượt giới hạn cho phép.',
            'cost_amount.numeric' => 'Chi phí bảo trì phải là số hợp lệ.',
            'cost_amount.min' => 'Chi phí bảo trì không được âm.',
            'cost_amount.max' => 'Chi phí bảo trì vượt giới hạn dữ liệu.',
            'cost_amount.decimal' => 'Chi phí bảo trì chỉ được có tối đa hai chữ số thập phân.',
        ]);

        $user = $request->user();
        DB::transaction(function () use ($data, $id, $user) {
            $job = DB::table('maintenance_jobs')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();
            abort_unless($job, 404);
            abort_unless(
                $user->canManageEquipment() && (int) $job->technician_id === (int) $user->id,
                403
            );
            if ($job->status !== 'in_progress' || $job->started_at === null || $job->accepted_at !== null) {
                throw ValidationException::withMessages([
                    'job' => 'Chỉ kỹ thuật viên được phân công mới có thể cập nhật công việc đang bảo trì.',
                ]);
            }

            $repairedQuantity = (int) $data['repaired_quantity'];
            $damagedQuantity = (int) $data['damaged_quantity'];
            $retiredQuantity = (int) $data['retired_quantity'];
            if ($repairedQuantity + $damagedQuantity + $retiredQuantity > (int) $job->quantity) {
                throw ValidationException::withMessages([
                    'repaired_quantity' => 'Tổng số lượng kết quả không được vượt quá số lượng bảo trì.',
                ]);
            }

            $costAmount = isset($data['cost_amount']) && $data['cost_amount'] !== ''
                ? $data['cost_amount']
                : null;
            $now = now('UTC');
            DB::table('maintenance_jobs')
                ->where('id', $id)
                ->where('status', 'in_progress')
                ->whereNull('accepted_at')
                ->update([
                    'repaired_quantity' => $repairedQuantity,
                    'damaged_quantity' => $damagedQuantity,
                    'retired_quantity' => $retiredQuantity,
                    'cost_amount' => $costAmount,
                ]);

            DB::table('activity_logs')->insert([
                'actor_id' => $user->id,
                'subject_type' => 'maintenance_job',
                'subject_id' => $id,
                'action' => 'progress',
                'details_json' => json_encode([
                    'previous' => [
                        'repaired_quantity' => (int) $job->repaired_quantity,
                        'damaged_quantity' => (int) $job->damaged_quantity,
                        'retired_quantity' => (int) $job->retired_quantity,
                        'cost_amount' => $job->cost_amount,
                    ],
                    'current' => [
                        'repaired_quantity' => $repairedQuantity,
                        'damaged_quantity' => $damagedQuantity,
                        'retired_quantity' => $retiredQuantity,
                        'cost_amount' => $costAmount,
                    ],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'happened_at' => $now,
            ]);
        });

        return redirect()->route('maintenance.jobs.show', $id)
            ->with('status', 'Đã cập nhật tiến độ và kết quả xử lý bảo trì.');
    }

    public function acceptMaintenanceJob(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canManageEquipment(), 403);

        try {
            DB::transaction(function () use ($id, $user) {
                $job = DB::table('maintenance_jobs')
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first();
                abort_unless($job, 404);
                if ($job->status !== 'in_progress' || $job->started_at === null || $job->accepted_at !== null) {
                    throw ValidationException::withMessages([
                        'job' => 'Chỉ công việc đang bảo trì và chưa nghiệm thu mới được nghiệm thu.',
                    ]);
                }

                $resultQuantity = (int) $job->repaired_quantity
                    + (int) $job->damaged_quantity
                    + (int) $job->retired_quantity;
                if ($resultQuantity !== (int) $job->quantity) {
                    throw ValidationException::withMessages([
                        'job' => 'Cần phân loại đủ toàn bộ số lượng bảo trì trước khi nghiệm thu.',
                    ]);
                }

                $report = DB::table('damage_reports')
                    ->where('id', $job->damage_report_id)
                    ->lockForUpdate()
                    ->first();
                abort_unless($report, 404);

                $source = DB::table('stock_balances')
                    ->where('id', $job->source_balance_id)
                    ->lockForUpdate()
                    ->first(['id', 'equipment_type_id', 'location_id', 'physical_condition', 'use_state']);
                if (!$source
                    || (int) $source->equipment_type_id !== (int) $job->equipment_type_id
                    || $source->physical_condition !== 'damaged'
                    || $source->use_state !== 'blocked'
                ) {
                    throw ValidationException::withMessages([
                        'job' => 'Không xác định được vị trí tồn kho nguồn để nghiệm thu công việc.',
                    ]);
                }

                $maintenanceBalance = DB::table('stock_balances')
                    ->where('equipment_type_id', $job->equipment_type_id)
                    ->where('location_id', $source->location_id)
                    ->where('physical_condition', 'damaged')
                    ->where('use_state', 'maintenance')
                    ->lockForUpdate()
                    ->first(['id', 'quantity']);
                if (!$maintenanceBalance || (int) $maintenanceBalance->quantity < (int) $job->quantity) {
                    throw ValidationException::withMessages([
                        'job' => 'Tồn kho đang bảo trì không đủ để nghiệm thu số lượng công việc.',
                    ]);
                }

                $outcomes = [
                    [
                        'quantity' => (int) $job->repaired_quantity,
                        'physical_condition' => 'good',
                        'use_state' => 'ready',
                        'key' => 'repaired',
                    ],
                    [
                        'quantity' => (int) $job->damaged_quantity,
                        'physical_condition' => 'damaged',
                        'use_state' => 'blocked',
                        'key' => 'damaged',
                    ],
                    [
                        'quantity' => (int) $job->retired_quantity,
                        'physical_condition' => 'damaged',
                        'use_state' => 'retired',
                        'key' => 'retired',
                    ],
                ];
                $destinations = [];
                foreach ($outcomes as $outcome) {
                    if ($outcome['quantity'] === 0) {
                        continue;
                    }
                    $destination = $this->lockOrCreateBalance(
                        (int) $job->equipment_type_id,
                        (int) $source->location_id,
                        $outcome['physical_condition'],
                        $outcome['use_state']
                    );
                    if ((int) $destination->quantity > 4294967295 - $outcome['quantity']) {
                        throw ValidationException::withMessages([
                            'job' => 'Số lượng tồn kho sau nghiệm thu vượt giới hạn dữ liệu.',
                        ]);
                    }
                    $destinations[] = [$outcome, $destination];
                }

                if (DB::table('stock_balances')
                    ->where('id', $maintenanceBalance->id)
                    ->where('quantity', '>=', $job->quantity)
                    ->decrement('quantity', $job->quantity) !== 1
                ) {
                    throw new \RuntimeException('Unable to decrement stock after maintenance acceptance.');
                }

                $movementIds = [];
                $now = now('UTC');
                foreach ($destinations as [$outcome, $destination]) {
                    if (DB::table('stock_balances')->where('id', $destination->id)->increment(
                        'quantity',
                        $outcome['quantity']
                    ) !== 1) {
                        throw new \RuntimeException('Unable to increase stock after maintenance acceptance.');
                    }
                    $movementIds[] = DB::table('stock_movements')->insertGetId([
                        'from_balance_id' => $maintenanceBalance->id,
                        'to_balance_id' => $destination->id,
                        'quantity' => $outcome['quantity'],
                        'event_kind' => 'maintenance',
                        'handover_item_id' => null,
                        'return_item_id' => $report->return_item_id,
                        'damage_report_id' => $report->id,
                        'maintenance_job_id' => $id,
                        'inventory_item_id' => null,
                        'actor_id' => $user->id,
                        'idempotency_key' => 'maintenance-accept-'.$id.'-'.$outcome['key'],
                        'happened_at' => $now,
                    ]);
                }

                $updated = DB::table('maintenance_jobs')
                    ->where('id', $id)
                    ->where('status', 'in_progress')
                    ->whereNull('accepted_at')
                    ->update([
                        'status' => 'accepted',
                        'accepted_at' => $now,
                    ]);
                if ($updated !== 1) {
                    throw ValidationException::withMessages([
                        'job' => 'Trạng thái công việc đã thay đổi; giao dịch nghiệm thu đã được hủy.',
                    ]);
                }

                $reportProgress = DB::table('maintenance_jobs')
                    ->where('damage_report_id', $report->id)
                    ->selectRaw(
                        'COUNT(*) AS job_count,
                        COALESCE(SUM(quantity), 0) AS assigned_quantity,
                        COALESCE(SUM(CASE WHEN status = ? AND accepted_at IS NOT NULL THEN quantity ELSE 0 END), 0) AS accepted_quantity,
                        COALESCE(SUM(CASE WHEN status = ? AND accepted_at IS NOT NULL THEN 0 ELSE 1 END), 0) AS unfinished_count',
                        ['accepted', 'accepted']
                    )
                    ->first();
                $reportFullyProcessed = (int) $reportProgress->job_count > 0
                    && (int) $reportProgress->assigned_quantity === (int) $report->quantity
                    && (int) $reportProgress->accepted_quantity === (int) $report->quantity
                    && (int) $reportProgress->unfinished_count === 0;
                if ($reportFullyProcessed && in_array($report->status, ['open', 'in_progress'], true)) {
                    $reportUpdated = DB::table('damage_reports')
                        ->where('id', $report->id)
                        ->whereIn('status', ['open', 'in_progress'])
                        ->update(['status' => 'closed']);
                    if ($reportUpdated !== 1) {
                        throw ValidationException::withMessages([
                            'job' => 'Trạng thái báo cáo hư hỏng đã thay đổi; giao dịch nghiệm thu đã được hủy.',
                        ]);
                    }

                    DB::table('activity_logs')->insert([
                        'actor_id' => $user->id,
                        'subject_type' => 'damage_report',
                        'subject_id' => $report->id,
                        'action' => 'close',
                        'details_json' => json_encode([
                            'maintenance_job_id' => $id,
                            'processed_quantity' => (int) $reportProgress->accepted_quantity,
                            'report_quantity' => (int) $report->quantity,
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'happened_at' => $now,
                    ]);
                }

                DB::table('activity_logs')->insert([
                    'actor_id' => $user->id,
                    'subject_type' => 'maintenance_job',
                    'subject_id' => $id,
                    'action' => 'accept',
                    'details_json' => json_encode([
                        'quantity' => (int) $job->quantity,
                        'repaired_quantity' => (int) $job->repaired_quantity,
                        'damaged_quantity' => (int) $job->damaged_quantity,
                        'retired_quantity' => (int) $job->retired_quantity,
                        'cost_amount' => $job->cost_amount,
                        'stock_movement_ids' => $movementIds,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'happened_at' => $now,
                ]);
            });
        } catch (ValidationException $e) {
            return redirect()->route('maintenance.jobs.show', $id)
                ->withErrors($e->errors());
        }

        return redirect()->route('maintenance.jobs.show', $id)
            ->with('status', 'Đã nghiệm thu công việc và cập nhật tồn kho theo kết quả bảo trì.');
    }

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $isPersonal = $this->isPersonalContext($request);
        $canManage = !$isPersonal && $user->canManageEquipment();
        $filters = $request->validate([
            'q' => 'nullable|string|max:255',
            'status' => 'nullable|string|max:32',
        ]);

        $monthStart = now('UTC')->startOfMonth();
        $nextMonth = $monthStart->copy()->addMonth();
        $visibleReports = DB::table('damage_reports as visible_report');
        if (!$canManage) {
                $visibleReports->where('visible_report.reporter_id', $user->id);
        }
        $visibleReportIds = (clone $visibleReports)->select('visible_report.id');
        $reportCount = (clone $visibleReports)->count('visible_report.id');
        $jobCount = DB::table('maintenance_jobs as visible_job')
                ->whereIn('visible_job.damage_report_id', $visibleReportIds)
                ->count('visible_job.id');
        $awaitingAcceptanceCount = DB::table('maintenance_jobs as visible_job')
                ->whereNull('visible_job.accepted_at')
                ->whereIn('visible_job.damage_report_id', $visibleReportIds)
                ->count('visible_job.id');
        $acceptedThisMonthCount = DB::table('maintenance_jobs as visible_job')
            ->where('accepted_at', '>=', $monthStart)
            ->where('accepted_at', '<', $nextMonth)
                ->whereIn('visible_job.damage_report_id', $visibleReportIds)
            ->count();
        $retiredQuery = DB::table('maintenance_jobs as visible_job')
                ->whereIn('visible_job.damage_report_id', $visibleReportIds);
        $retiredQuantity = (int) ($retiredQuery->sum('visible_job.retired_quantity') ?? 0);

        $statuses = (clone $visibleReports)
                ->whereNotNull('visible_report.status')
            ->distinct()
                ->orderBy('visible_report.status')
                ->pluck('visible_report.status');

        $latestJobs = DB::table('maintenance_jobs as visible_job')
                ->whereIn('visible_job.damage_report_id', $visibleReportIds)
                ->selectRaw('MAX(visible_job.id) AS id, visible_job.damage_report_id')
                ->groupBy('visible_job.damage_report_id');

        $query = $this->damageReportQuery()
                ->leftJoinSub($latestJobs, 'latest_job', 'latest_job.damage_report_id', '=', 'dr.id')
                ->leftJoin('maintenance_jobs as mj', 'mj.id', '=', 'latest_job.id')
                ->leftJoin('users as technician', 'technician.id', '=', 'mj.technician_id')
                ->when(!$canManage, fn ($reports) => $reports->where('dr.reporter_id', $user->id))
                ->select([
                    'dr.id',
                    'dr.quantity',
                    'dr.source_balance_id',
                    'dr.handover_item_id',
                    'dr.return_item_id',
                    'dr.description',
                    'dr.status',
                    'dr.reported_at',
                    'e.code as equipment_code',
                    'e.name as equipment_name',
                    'reporter.full_name as reporter_name',
                    'l.name as location_name',
                    'r.name as room_name',
                    DB::raw('COALESCE(br.id, return_br.id) as request_id'),
                    DB::raw('COALESCE(borrower.full_name, return_borrower.full_name) as borrower_name'),
                    DB::raw('COALESCE(borrower_role.code, return_borrower_role.code) as borrower_role_code'),
                    'mj.id as maintenance_job_id',
                    'mj.status as job_status',
                    'mj.planned_at',
                    'mj.started_at',
                    'mj.accepted_at',
                    'mj.repaired_quantity',
                    'mj.damaged_quantity',
                    'mj.retired_quantity',
                    'technician.full_name as technician_name',
                ])
                ->orderByDesc('dr.reported_at')
                ->orderByDesc('dr.id');

        if (!empty($filters['q'])) {
                $keyword = '%'.$filters['q'].'%';
                $query->where(function ($search) use ($keyword) {
                    $search->whereLike('e.code', $keyword)
                        ->orWhereLike('e.name', $keyword)
                        ->orWhereLike('reporter.full_name', $keyword)
                        ->orWhereLike('dr.description', $keyword)
                        ->orWhereRaw('CAST(dr.id AS CHAR) LIKE ?', [$keyword]);
                });
        }
        if (!empty($filters['status'])) {
                $query->where('dr.status', $filters['status']);
        }

        return view('maintenance.index', [
                'reports' => $query->paginate(15)->withQueryString(),
                'filters' => $filters,
                'statuses' => $statuses,
                'reportCount' => $reportCount,
                'jobCount' => $jobCount,
                'awaitingAcceptanceCount' => $awaitingAcceptanceCount,
                'acceptedThisMonthCount' => $acceptedThisMonthCount,
                'retiredQuantity' => $retiredQuantity,
                'canManage' => $canManage,
                'useBorrowerLayout' => $isPersonal || !$user->canManageEquipment(),
                'maintenanceRoutePrefix' => $isPersonal ? 'personal.maintenance.' : 'maintenance.',
                'borrowingRoutePrefix' => $isPersonal ? 'personal.borrowing.' : 'borrowing.',
        ]);
    }

    private function maintenanceJobQuery(): Builder
    {
        return DB::table('maintenance_jobs as mj')
            ->join('damage_reports as dr', 'dr.id', '=', 'mj.damage_report_id')
            ->join('equipment_types as e', 'e.id', '=', 'mj.equipment_type_id')
            ->join('users as reporter', 'reporter.id', '=', 'dr.reporter_id')
            ->leftJoin('users as technician', 'technician.id', '=', 'mj.technician_id')
            ->leftJoin('stock_balances as sb', 'sb.id', '=', 'mj.source_balance_id')
            ->leftJoin('locations as l', 'l.id', '=', 'sb.location_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'l.room_id')
            ->leftJoin('handover_items as hi', 'hi.id', '=', 'dr.handover_item_id')
            ->leftJoin('handovers as h', 'h.id', '=', 'hi.handover_id')
            ->leftJoin('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
            ->leftJoin('borrow_requests as br', 'br.id', '=', 'bri.request_id')
            ->leftJoin('return_items as ri', 'ri.id', '=', 'dr.return_item_id')
            ->leftJoin('return_records as rr', 'rr.id', '=', 'ri.return_record_id')
            ->leftJoin('handovers as return_h', 'return_h.id', '=', 'rr.handover_id')
            ->leftJoin('borrow_requests as return_br', 'return_br.id', '=', 'return_h.request_id')
            ->select([
                'mj.id',
                'mj.damage_report_id',
                'mj.equipment_type_id',
                'mj.source_balance_id',
                'mj.quantity',
                'mj.technician_id',
                'mj.planned_at',
                'mj.started_at',
                'mj.accepted_at',
                'mj.status',
                'mj.repaired_quantity',
                'mj.damaged_quantity',
                'mj.retired_quantity',
                'mj.cost_amount',
                'dr.quantity as report_quantity',
                'dr.status as report_status',
                'dr.handover_item_id',
                'dr.return_item_id',
                'dr.description as report_description',
                'dr.reported_at',
                'e.code as equipment_code',
                'e.name as equipment_name',
                'reporter.full_name as reporter_name',
                'technician.full_name as technician_name',
                'r.name as room_name',
                'l.name as location_name',
                DB::raw('COALESCE(br.id, return_br.id) as request_id'),
            ]);
    }

    private function maintenanceSourceAvailability(object $report, bool $lock): array
    {
        $locationId = null;
        $physicalExpected = $report->source_balance_id !== null || $report->return_item_id !== null;
        $returnDamageQuantity = null;
        $returnAllocatedQuantity = 0;
        $returnItem = null;

        if ($report->return_item_id !== null) {
            $returnItemQuery = DB::table('return_items')
                ->where('id', $report->return_item_id);
            if ($lock) {
                $returnItemQuery->lockForUpdate();
            }
            $returnItem = $returnItemQuery->first(['destination_location_id', 'damaged_quantity']);
            if ($returnItem) {
                $recoveredDamagedQuantity = (int) DB::table('stock_movements as sm')
                    ->join('damage_reports as dr', 'dr.id', '=', 'sm.damage_report_id')
                    ->where('dr.return_item_id', $report->return_item_id)
                    ->where('sm.event_kind', 'loss_recovery')
                    ->sum('dr.quantity');
                $returnDamageQuantity = (int) $returnItem->damaged_quantity + $recoveredDamagedQuantity;
                $returnAllocatedQuantity = (int) DB::table('maintenance_jobs as mj')
                    ->join('damage_reports as dr', 'dr.id', '=', 'mj.damage_report_id')
                    ->where('dr.return_item_id', $report->return_item_id)
                    ->sum('mj.quantity');
            }
        }

        if ($report->source_balance_id !== null) {
            $sourceQuery = DB::table('stock_balances')
                ->where('id', $report->source_balance_id);
            if ($lock) {
                $sourceQuery->lockForUpdate();
            }
            $source = $sourceQuery->first(['location_id']);
            $locationId = $source ? (int) $source->location_id : null;
        }
        if ($locationId === null && $returnItem && $returnItem->destination_location_id !== null) {
            $locationId = (int) $returnItem->destination_location_id;
        }

        if ($locationId === null) {
            return [
                'physical_expected' => $physicalExpected,
                'balance' => null,
                'available' => 0,
                'return_damage_quantity' => $returnDamageQuantity,
                'return_allocated_quantity' => $returnAllocatedQuantity,
            ];
        }

        $balanceQuery = DB::table('stock_balances as sb')
            ->join('locations as l', 'l.id', '=', 'sb.location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('sb.equipment_type_id', $report->equipment_type_id)
            ->where('sb.location_id', $locationId)
            ->where('sb.physical_condition', 'damaged')
            ->where('sb.use_state', 'blocked');
        if ($lock) {
            $balanceQuery->lockForUpdate();
        }
        $balance = $balanceQuery->first([
            'sb.id',
            'sb.location_id',
            'sb.quantity',
            'r.name as room_name',
            'l.name as location_name',
        ]);
        if (!$balance) {
            return [
                'physical_expected' => true,
                'balance' => null,
                'available' => 0,
                'return_damage_quantity' => $returnDamageQuantity,
                'return_allocated_quantity' => $returnAllocatedQuantity,
            ];
        }

        $scheduledQuantity = (int) DB::table('maintenance_jobs')
            ->where('source_balance_id', $balance->id)
            ->where('status', 'scheduled')
            ->sum('quantity');

        $available = max(0, (int) $balance->quantity - $scheduledQuantity);
        if ($returnDamageQuantity !== null) {
            $available = min(
                $available,
                max(0, $returnDamageQuantity - $returnAllocatedQuantity)
            );
        }

        return [
            'physical_expected' => true,
            'balance' => $balance,
            'available' => $available,
            'return_damage_quantity' => $returnDamageQuantity,
            'return_allocated_quantity' => $returnAllocatedQuantity,
        ];
    }

    private function resolveDuplicateScheduledJob(
        int $reportId,
        int $actorId,
        string $submissionToken,
        int $quantity,
        int $technicianId,
        ?string $plannedAt
    ): ?int {
        $existing = DB::table('activity_logs as a')
            ->join('maintenance_jobs as mj', 'mj.id', '=', 'a.subject_id')
            ->where('a.subject_type', 'maintenance_job')
            ->where('a.action', 'schedule')
            ->where('a.actor_id', $actorId)
            ->where('a.details_json->submission_token', $submissionToken)
            ->lockForUpdate()
            ->first([
                'mj.id',
                'mj.damage_report_id',
                'mj.quantity',
                'mj.technician_id',
                'mj.planned_at',
            ]);

        if (!$existing) {
            return null;
        }

        if ((int) $existing->damage_report_id !== $reportId
            || (int) $existing->quantity !== $quantity
            || (int) $existing->technician_id !== $technicianId
            || (string) ($existing->planned_at ?? '') !== (string) ($plannedAt ?? '')
        ) {
            throw ValidationException::withMessages([
                'submission_token' => 'Mã gửi lịch bảo trì này đã được dùng cho nội dung khác. Vui lòng mở lại biểu mẫu mới.',
            ]);
        }

        return (int) $existing->id;
    }

    private function reportableStockBalances()
    {
        return DB::table('stock_balances as sb')
                ->join('equipment_types as e', 'e.id', '=', 'sb.equipment_type_id')
                ->join('locations as l', 'l.id', '=', 'sb.location_id')
                ->join('rooms as r', 'r.id', '=', 'l.room_id')
                ->where('sb.physical_condition', 'good')
                ->where('sb.use_state', 'ready')
                ->where('sb.quantity', '>', 0)
                ->where('e.is_active', true)
                ->where('l.is_active', true)
                ->where('r.is_active', true)
                ->orderBy('e.name')
                ->orderBy('r.name')
                ->orderBy('l.name')
                ->get([
                    'sb.id',
                    'sb.quantity',
                    'e.code as equipment_code',
                    'e.name as equipment_name',
                    'r.name as room_name',
                    'l.name as location_name',
                ]);
    }

    private function reportableHandoverItems(int $userId, bool $canManage)
    {
        $reported = DB::table('damage_reports')
                ->selectRaw('handover_item_id, SUM(quantity) AS reported_quantity')
                ->whereNotNull('handover_item_id')
                ->groupBy('handover_item_id');
        $query = DB::table('handover_items as hi')
                ->join('handovers as h', 'h.id', '=', 'hi.handover_id')
                ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
                ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
                ->leftJoinSub($reported, 'reported', 'reported.handover_item_id', '=', 'hi.id')
                ->where('h.status', 'handed_over')
                ->where('br.status', 'handed_over')
                ->whereRaw('hi.quantity > COALESCE(reported.reported_quantity, 0)')
                ->whereNotExists(function ($confirmedReturn) {
                    $confirmedReturn->selectRaw('1')
                        ->from('return_records as rr')
                        ->whereColumn('rr.handover_id', 'h.id')
                        ->where('rr.status', 'confirmed');
                });
        if (!$canManage) {
                $query->where('br.borrower_id', $userId);
        }

        return $query->orderByDesc('h.handed_at')
                ->get([
                    'hi.id',
                    'hi.quantity',
                    'h.handed_at',
                    'br.id as request_id',
                    'br.borrower_id',
                    'e.code as equipment_code',
                    'e.name as equipment_name',
                    DB::raw('(hi.quantity - COALESCE(reported.reported_quantity, 0)) as reportable_quantity'),
                ]);
    }

    private function reportableReturnItems(int $userId, bool $canManage)
    {
        $reported = DB::table('damage_reports')
                ->selectRaw('return_item_id, SUM(quantity) AS reported_quantity')
                ->whereNotNull('return_item_id')
                ->groupBy('return_item_id');
        $query = DB::table('return_items as ri')
                ->join('return_records as rr', 'rr.id', '=', 'ri.return_record_id')
                ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
                ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
                ->join('handover_items as hi', 'hi.id', '=', 'ri.handover_item_id')
                ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
                ->leftJoinSub($reported, 'reported', 'reported.return_item_id', '=', 'ri.id')
                ->where('rr.status', 'confirmed')
                ->whereRaw('ri.damaged_quantity > COALESCE(reported.reported_quantity, 0)');
        if (!$canManage) {
                $query->where('br.borrower_id', $userId);
        }

        return $query->orderByDesc('rr.received_at')
                ->get([
                    'ri.id',
                    'ri.damaged_quantity',
                    'rr.received_at',
                    'br.id as request_id',
                    'e.code as equipment_code',
                    'e.name as equipment_name',
                    DB::raw('(ri.damaged_quantity - COALESCE(reported.reported_quantity, 0)) as reportable_quantity'),
                ]);
    }

    private function reportWarehouseDamage(
        int $balanceId,
        int $quantity,
        string $description,
        string $submissionToken,
        int $reporterId
    ): array {
        $source = DB::table('stock_balances as sb')
                ->join('equipment_types as e', 'e.id', '=', 'sb.equipment_type_id')
                ->join('locations as l', 'l.id', '=', 'sb.location_id')
                ->join('rooms as r', 'r.id', '=', 'l.room_id')
                ->where('sb.id', $balanceId)
                ->lockForUpdate()
                ->first([
                    'sb.id',
                    'sb.equipment_type_id',
                    'sb.location_id',
                    'sb.physical_condition',
                    'sb.use_state',
                    'sb.quantity',
                    'e.is_active as equipment_is_active',
                    'l.is_active as location_is_active',
                    'r.is_active as room_is_active',
                ]);
        if (!$source
                || $source->physical_condition !== 'good'
                || $source->use_state !== 'ready'
                || !(bool) $source->equipment_is_active
                || !(bool) $source->location_is_active
                || !(bool) $source->room_is_active
        ) {
                throw ValidationException::withMessages([
                    'source' => 'Nguồn tồn kho không còn hoạt động hoặc không thuộc nhóm thiết bị sẵn sàng.',
                ]);
        }

        $duplicateId = $this->resolveDuplicateReportSubmission(
                $submissionToken,
                $reporterId,
                'stock',
                $balanceId,
                $quantity,
                $description
        );
        if ($duplicateId !== null) {
                return [$duplicateId, true];
        }
        if ($quantity > (int) $source->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'Số lượng hỏng vượt số thiết bị sẵn sàng còn tại vị trí đã chọn.',
                ]);
        }

        $damagedBalance = $this->lockOrCreateBalance(
                (int) $source->equipment_type_id,
                (int) $source->location_id,
                'damaged',
                'blocked'
        );
        if ((int) $damagedBalance->quantity > 4294967295 - $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'Số lượng tồn kho hỏng sau cập nhật vượt giới hạn dữ liệu.',
                ]);
        }

        $now = now('UTC');
        $reportId = DB::table('damage_reports')->insertGetId([
                'equipment_type_id' => $source->equipment_type_id,
                'quantity' => $quantity,
                'source_balance_id' => $source->id,
                'handover_item_id' => null,
                'return_item_id' => null,
                'reporter_id' => $reporterId,
                'description' => $description,
                'status' => 'open',
                'reported_at' => $now,
        ]);
        if (DB::table('stock_balances')->where('id', $source->id)->where('quantity', '>=', $quantity)->decrement('quantity', $quantity) !== 1) {
                throw new \RuntimeException('Unable to decrement damaged equipment source stock.');
        }
        if (DB::table('stock_balances')->where('id', $damagedBalance->id)->increment('quantity', $quantity) !== 1) {
                throw new \RuntimeException('Unable to increase damaged equipment stock.');
        }

        $movementId = DB::table('stock_movements')->insertGetId([
                'from_balance_id' => $source->id,
                'to_balance_id' => $damagedBalance->id,
                'quantity' => $quantity,
                'event_kind' => 'damage_report',
                'handover_item_id' => null,
                'return_item_id' => null,
                'damage_report_id' => $reportId,
                'maintenance_job_id' => null,
                'inventory_item_id' => null,
                'actor_id' => $reporterId,
                'idempotency_key' => 'damage-report-'.$reportId,
                'happened_at' => $now,
        ]);
        $this->logDamageReport($reportId, $reporterId, $submissionToken, [
                'source_type' => 'stock',
                'source_balance_id' => (int) $source->id,
                'destination_balance_id' => (int) $damagedBalance->id,
                'quantity' => $quantity,
                'stock_movement_id' => $movementId,
        ], $now);

        return [$reportId, false];
    }

    private function reportBorrowedDamage(
        int $handoverItemId,
        int $quantity,
        string $description,
        string $submissionToken,
        $user,
        bool $canManage = false
    ): array {
        $borrowRequest = DB::table('handovers as h')
                ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
                ->where('h.status', 'handed_over')
                ->where('br.status', 'handed_over')
                ->when(!$canManage, fn ($query) => $query->where('br.borrower_id', $user->id))
                ->where('h.id', function ($query) use ($handoverItemId) {
                    $query->select('hi.handover_id')
                        ->from('handover_items as hi')
                        ->where('hi.id', $handoverItemId);
                })
                ->lockForUpdate()
                ->first(['h.id as handover_id', 'br.id as request_id', 'br.borrower_id']);
        if (!$borrowRequest) {
                throw ValidationException::withMessages([
                    'source' => 'Thiết bị không còn thuộc một phiếu đang mượn mà bạn có quyền báo.',
                ]);
        }

        $handoverItem = DB::table('handover_items')
                ->where('id', $handoverItemId)
                ->where('handover_id', $borrowRequest->handover_id)
                ->lockForUpdate()
                ->first(['id', 'quantity', 'request_item_id']);
        if (!$handoverItem) {
                throw ValidationException::withMessages([
                    'source' => 'Dòng bàn giao không còn tồn tại.',
                ]);
        }
        $existingReports = DB::table('damage_reports')
                ->where('handover_item_id', $handoverItemId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'quantity', 'reporter_id', 'description']);
        $duplicateId = $this->resolveDuplicateReportSubmission(
                $submissionToken,
                $user->id,
                'handover',
                $handoverItemId,
                $quantity,
                $description
        );
        if ($duplicateId !== null) {
                return [$duplicateId, true];
        }
        if (DB::table('return_records')
                ->where('handover_id', $borrowRequest->handover_id)
                ->where('status', 'confirmed')
                ->exists()
        ) {
                throw ValidationException::withMessages([
                    'source' => 'Thiết bị đã được xác nhận trả; hãy dùng thông tin báo hỏng của phiếu trả.',
                ]);
        }
        if ($existingReports->contains(fn ($report) => (int) $report->reporter_id === (int) $user->id
                && (int) $report->quantity === $quantity
                && $report->description === $description
        )) {
                throw ValidationException::withMessages([
                    'source' => 'Báo cáo trùng nội dung cho dòng bàn giao này đã tồn tại.',
                ]);
        }
        $reportedQuantity = (int) $existingReports->sum('quantity');
        if ($reportedQuantity + $quantity > (int) $handoverItem->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'Tổng số lượng báo hỏng vượt số thiết bị đã bàn giao.',
                ]);
        }

        $now = now('UTC');
        $reportId = DB::table('damage_reports')->insertGetId([
                'equipment_type_id' => DB::table('borrow_request_items')
                    ->where('id', $handoverItem->request_item_id)
                    ->value('equipment_type_id'),
                'quantity' => $quantity,
                'source_balance_id' => null,
                'handover_item_id' => $handoverItemId,
                'return_item_id' => null,
                'reporter_id' => $user->id,
                'description' => $description,
                'status' => 'open',
                'reported_at' => $now,
        ]);
        $this->logDamageReport($reportId, $user->id, $submissionToken, [
                'source_type' => 'handover',
                'handover_item_id' => $handoverItemId,
                'request_id' => (int) $borrowRequest->request_id,
                'quantity' => $quantity,
        ], $now);

        return [$reportId, false];
    }

    private function reportReturnedDamage(
        int $returnItemId,
        int $quantity,
        string $description,
        string $submissionToken,
        $user
    ): array {
        $returnItem = DB::table('return_items as ri')
                ->join('return_records as rr', 'rr.id', '=', 'ri.return_record_id')
                ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
                ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
                ->join('handover_items as hi', 'hi.id', '=', 'ri.handover_item_id')
                ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                ->where('ri.id', $returnItemId)
                ->where('rr.status', 'confirmed')
                ->when(!$user->canManageEquipment(), fn ($query) => $query->where('br.borrower_id', $user->id))
                ->lockForUpdate()
                ->first([
                    'ri.id',
                    'ri.damaged_quantity',
                    'ri.handover_item_id',
                    'bri.equipment_type_id',
                ]);
        if (!$returnItem || (int) $returnItem->damaged_quantity < 1) {
                throw ValidationException::withMessages([
                    'source' => 'Dòng trả này không có thiết bị hỏng đã được xác nhận hoặc bạn không có quyền truy cập.',
                ]);
        }

        $existingReports = DB::table('damage_reports')
                ->where('return_item_id', $returnItemId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'quantity', 'reporter_id', 'description']);
        $duplicateId = $this->resolveDuplicateReportSubmission(
                $submissionToken,
                $user->id,
                'return',
                $returnItemId,
                $quantity,
                $description
        );
        if ($duplicateId !== null) {
                return [$duplicateId, true];
        }
        if ($existingReports->contains(fn ($report) => (int) $report->reporter_id === (int) $user->id
                && (int) $report->quantity === $quantity
                && $report->description === $description
        )) {
                throw ValidationException::withMessages([
                    'source' => 'Báo cáo trùng nội dung cho dòng trả này đã tồn tại.',
                ]);
        }
        $reportedQuantity = (int) $existingReports->sum('quantity');
        if ($reportedQuantity + $quantity > (int) $returnItem->damaged_quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'Tổng số lượng báo hỏng vượt số lượng hỏng đã xác nhận khi trả.',
                ]);
        }

        $now = now('UTC');
        $reportId = DB::table('damage_reports')->insertGetId([
                'equipment_type_id' => $returnItem->equipment_type_id,
                'quantity' => $quantity,
                'source_balance_id' => null,
                'handover_item_id' => null,
                'return_item_id' => $returnItemId,
                'reporter_id' => $user->id,
                'description' => $description,
                'status' => 'open',
                'reported_at' => $now,
        ]);
        $this->logDamageReport($reportId, $user->id, $submissionToken, [
                'source_type' => 'return',
                'return_item_id' => $returnItemId,
                'handover_item_id' => (int) $returnItem->handover_item_id,
                'quantity' => $quantity,
        ], $now);

        return [$reportId, false];
    }

    private function resolveDuplicateReportSubmission(
        string $submissionToken,
        int $reporterId,
        string $sourceType,
        int $sourceId,
        int $quantity,
        string $description
    ): ?int {
        $existing = DB::table('activity_logs as a')
                ->join('damage_reports as dr', 'dr.id', '=', 'a.subject_id')
                ->where('a.subject_type', 'damage_report')
                ->where('a.action', 'report')
                ->where('a.actor_id', $reporterId)
                ->where('dr.reporter_id', $reporterId)
                ->where('a.details_json->submission_token', $submissionToken)
                ->lockForUpdate()
                ->first([
                    'dr.id',
                    'dr.source_balance_id',
                    'dr.handover_item_id',
                    'dr.return_item_id',
                    'dr.quantity',
                    'dr.description',
                ]);
        if (!$existing) {
                return null;
        }

        $sameSource = match ($sourceType) {
                'stock' => (int) $existing->source_balance_id === $sourceId
                    && $existing->handover_item_id === null
                    && $existing->return_item_id === null,
                'handover' => (int) $existing->handover_item_id === $sourceId
                    && $existing->source_balance_id === null
                    && $existing->return_item_id === null,
                'return' => (int) $existing->return_item_id === $sourceId
                    && $existing->source_balance_id === null
                    && $existing->handover_item_id === null,
        };
        if (!$sameSource
            || (int) $existing->quantity !== $quantity
            || trim((string) $existing->description) !== $description
        ) {
                throw ValidationException::withMessages([
                    'submission_token' => 'Mã gửi báo cáo này đã được dùng cho nội dung khác. Vui lòng mở lại biểu mẫu mới.',
                ]);
        }

        return (int) $existing->id;
    }

    private function logDamageReport(
        int $reportId,
        int $actorId,
        string $submissionToken,
        array $details,
        $happenedAt
    ): void {
        $details['submission_token'] = $submissionToken;
        DB::table('activity_logs')->insert([
                'actor_id' => $actorId,
                'subject_type' => 'damage_report',
                'subject_id' => $reportId,
                'action' => 'report',
                'details_json' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'happened_at' => $happenedAt,
        ]);
    }

    private function damageReportQuery(): Builder
    {
        return DB::table('damage_reports as dr')
                ->join('equipment_types as e', 'e.id', '=', 'dr.equipment_type_id')
                ->join('users as reporter', 'reporter.id', '=', 'dr.reporter_id')
                ->leftJoin('handover_items as hi', 'hi.id', '=', 'dr.handover_item_id')
                ->leftJoin('handovers as h', 'h.id', '=', 'hi.handover_id')
                ->leftJoin('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
                ->leftJoin('borrow_requests as br', 'br.id', '=', 'bri.request_id')
                ->leftJoin('users as borrower', 'borrower.id', '=', 'br.borrower_id')
                ->leftJoin('roles as borrower_role', 'borrower_role.id', '=', 'borrower.role_id')
                ->leftJoin('return_items as ri', 'ri.id', '=', 'dr.return_item_id')
                ->leftJoin('return_records as rr', 'rr.id', '=', 'ri.return_record_id')
                ->leftJoin('handovers as return_h', 'return_h.id', '=', 'rr.handover_id')
                ->leftJoin('borrow_requests as return_br', 'return_br.id', '=', 'return_h.request_id')
                ->leftJoin('users as return_borrower', 'return_borrower.id', '=', 'return_br.borrower_id')
                ->leftJoin('roles as return_borrower_role', 'return_borrower_role.id', '=', 'return_borrower.role_id')
                ->leftJoin('stock_balances as sb', 'sb.id', '=', 'dr.source_balance_id')
                ->leftJoin('locations as l', 'l.id', '=', 'sb.location_id')
                ->leftJoin('rooms as r', 'r.id', '=', 'l.room_id')
                ->select([
                    'dr.id',
                    'dr.equipment_type_id',
                    'dr.quantity',
                    'dr.source_balance_id',
                    'dr.handover_item_id',
                    'dr.return_item_id',
                    'dr.description',
                    'dr.status',
                    'dr.reported_at',
                    'dr.reporter_id',
                    'e.code as equipment_code',
                    'e.name as equipment_name',
                    'reporter.full_name as reporter_name',
                    'l.name as location_name',
                    'r.name as room_name',
                    DB::raw('COALESCE(br.id, return_br.id) as request_id'),
                    DB::raw('COALESCE(br.borrower_id, return_br.borrower_id) as borrower_id'),
                    DB::raw('COALESCE(borrower.full_name, return_borrower.full_name) as borrower_name'),
                    DB::raw('COALESCE(borrower_role.code, return_borrower_role.code) as borrower_role_code'),
                    'rr.status as return_status',
                    'rr.requested_at as return_requested_at',
                    'rr.received_at as return_received_at',
                    'ri.damaged_quantity as returned_damaged_quantity',
                ]);
    }

    private function lossCaseQuery(): Builder
    {
        return DB::table('loss_cases as lc')
            ->join('return_items as ri', 'ri.id', '=', 'lc.return_item_id')
            ->join('handover_items as hi', 'hi.id', '=', 'ri.handover_item_id')
            ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
            ->join('borrow_requests as br', 'br.id', '=', 'bri.request_id')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('roles as borrower_role', 'borrower_role.id', '=', 'borrower.role_id')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->leftJoin('locations as l', 'l.id', '=', 'ri.destination_location_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'l.room_id')
            ->leftJoin('users as resolver', 'resolver.id', '=', 'lc.resolved_by')
            ->select([
                'lc.id',
                'lc.return_item_id',
                'lc.quantity',
                'lc.status',
                'lc.recovered_quantity',
                'lc.written_off_quantity',
                'lc.resolved_by',
                'lc.resolved_at',
                'ri.missing_quantity',
                'hi.id as handover_item_id',
                'br.id as request_id',
                'br.due_at',
                'borrower.full_name as borrower_name',
                'borrower_role.code as borrower_role_code',
                'e.code as equipment_code',
                'e.name as equipment_name',
                'l.name as return_location_name',
                'r.name as return_room_name',
                'resolver.full_name as resolver_name',
            ]);
    }

    private function lockOrCreateBalance(
        int $equipmentTypeId,
        int $locationId,
        string $physicalCondition,
        string $useState
    ): object {
        $bucket = DB::table('stock_balances')
            ->where('equipment_type_id', $equipmentTypeId)
            ->where('location_id', $locationId)
            ->where('physical_condition', $physicalCondition)
            ->where('use_state', $useState);
        $balance = $bucket->lockForUpdate()->first(['id', 'quantity']);
        if ($balance) {
            return $balance;
        }

        DB::table('stock_balances')->insertOrIgnore([
            'equipment_type_id' => $equipmentTypeId,
            'location_id' => $locationId,
            'physical_condition' => $physicalCondition,
            'use_state' => $useState,
            'quantity' => 0,
        ]);
        $balance = $bucket->lockForUpdate()->first(['id', 'quantity']);
        if (!$balance) {
            throw new \RuntimeException('Unable to create or lock an equipment stock bucket.');
        }

        return $balance;
    }

    private function increaseBalance(object $balance, int $quantity): void
    {
        if ((int) $balance->quantity > 4294967295 - $quantity) {
            throw ValidationException::withMessages([
                'recovered_quantity' => 'Số lượng tồn kho sau khi thu hồi vượt giới hạn dữ liệu.',
            ]);
        }

        if (DB::table('stock_balances')->where('id', $balance->id)->increment('quantity', $quantity) !== 1) {
            throw new \RuntimeException('Unable to increase recovered equipment stock.');
        }
    }

    private function isPersonalContext(Request $request): bool
    {
        return $request->is('muon-thiet-bi*');
    }
}
