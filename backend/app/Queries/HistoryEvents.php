<?php

namespace App\Queries;

use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class HistoryEvents
{
    public function __construct(private readonly User $user)
    {
    }

    public function all(array $filters): Builder
    {
        return $this->filter(DB::query()->fromSub($this->unionOf($this->branches()), 'history'), $filters);
    }

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        if (!empty($filters['q'])) {
            return $this->newestFirst($this->all($filters))->paginate($perPage);
        }

        $page = Paginator::resolveCurrentPage();
        $counts = $newest = [];
        foreach ($this->branches() as $branch) {
            $source = $this->filter(DB::query()->fromSub($branch, 'history'), $filters);
            $counts[] = (clone $source)->selectRaw('COUNT(*) AS total');
            $newest[] = $this->newestFirst($source)->limit($page * $perPage);
        }

        $total = (int) DB::query()->fromSub($this->unionOf($counts), 'counts')->sum('total');
        $rows = $this->newestFirst(DB::query()->fromSub($this->unionOf($newest), 'history'))
            ->forPage($page, $perPage)
            ->get();

        return new LengthAwarePaginator($rows, $total, $perPage, $page, ['path' => Paginator::resolveCurrentPath()]);
    }

    public function statuses(): Collection
    {
        $distinct = array_map(
            fn (Builder $branch) => $this->filter(DB::query()->fromSub($branch, 'history'), [])
                ->select('history.status')
                ->whereNotNull('history.status')
                ->distinct(),
            $this->branches()
        );

        return $this->unionOf($distinct)->pluck('status')->unique()->values();
    }

    private function newestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('history.occurred_at')->orderBy('history.event_key');
    }

    private function unionOf(array $queries): Builder
    {
        $union = array_shift($queries);
        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        return $union;
    }

    private function filter(Builder $events, array $filters): Builder
    {
        if (!$this->user->canManageEquipment()) {
            $events->where(function ($scope) {
                $scope->where('history.borrower_id', $this->user->id)
                    ->orWhere('history.reporter_id', $this->user->id);
            });
        }
        if (!empty($filters['equipment_type_id'])) {
            $events->where('history.equipment_type_id', (int) $filters['equipment_type_id']);
        }
        if (!empty($filters['user_id'])) {
            $personId = (int) $filters['user_id'];
            $events->where(function ($people) use ($personId) {
                $people->where('history.actor_id', $personId)
                    ->orWhere('history.borrower_id', $personId)
                    ->orWhere('history.recipient_id', $personId)
                    ->orWhere('history.reporter_id', $personId)
                    ->orWhere('history.technician_id', $personId);
            });
        }
        if (!empty($filters['status'])) {
            $events->whereIn('history.status', $filters['status'] === 'in_progress' ? ['in_progress', 'loss_open'] : [$filters['status']]);
        }
        if (!empty($filters['from'])) {
            $from = Carbon::createFromFormat('Y-m-d', $filters['from'], LocalTime::ZONE)
                ->startOfDay()
                ->utc()
                ->format('Y-m-d H:i:s');
            $events->where('history.occurred_at', '>=', $from);
        }
        if (!empty($filters['to'])) {
            $to = Carbon::createFromFormat('Y-m-d', $filters['to'], LocalTime::ZONE)
                ->addDay()
                ->startOfDay()
                ->utc()
                ->format('Y-m-d H:i:s');
            $events->where('history.occurred_at', '<', $to);
        }
        if (!empty($filters['q'])) {
            $keyword = '%'.ltrim(trim($filters['q']), '#').'%';
            $events->where(function ($search) use ($keyword) {
                $search->whereLike('history.event_type', $keyword)
                    ->orWhereLike('history.equipment_code', $keyword)
                    ->orWhereLike('history.equipment_name', $keyword)
                    ->orWhereLike('history.actor_name', $keyword)
                    ->orWhereLike('history.borrower_name', $keyword)
                    ->orWhereLike('history.recipient_name', $keyword)
                    ->orWhereLike('history.detail', $keyword)
                    ->orWhereLike('history.status', $keyword)
                    ->orWhereRaw('CAST(history.request_id AS CHAR) LIKE ?', [$keyword]);
            });
        }

        return $events;
    }

    private function branches(): array
    {
        $registration = DB::table('borrow_requests as br')
            ->join('borrow_request_items as bri', 'bri.request_id', '=', 'br.id')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->leftJoin('locations as l', 'l.id', '=', 'bri.source_location_id')
            ->select([
                DB::raw("CONCAT('request-', br.id, '-', bri.id) AS event_key"),
                DB::raw("'borrow_registered' AS event_type"),
                'br.submitted_at as occurred_at',
                'br.id as request_id',
                'bri.equipment_type_id',
                'e.code as equipment_code',
                'e.name as equipment_name',
                'bri.quantity',
                'br.borrower_id as actor_id',
                'borrower.full_name as actor_name',
                'br.borrower_id',
                'borrower.full_name as borrower_name',
                DB::raw('NULL AS recipient_id'),
                DB::raw('NULL AS recipient_name'),
                DB::raw('NULL AS reporter_id'),
                DB::raw('NULL AS technician_id'),
                DB::raw("'submitted' AS status"),
                DB::raw('NULL AS condition_summary'),
                DB::raw("CASE br.purpose WHEN 'teaching' THEN 'Mục đích: Dạy học' ELSE 'Mục đích: Thực hành' END AS detail"),
                'l.name as location_name',
            ]);

        $reviews = DB::table('activity_logs as a')
            ->join('borrow_requests as br', 'br.id', '=', 'a.subject_id')
            ->join('borrow_request_items as bri', 'bri.request_id', '=', 'br.id')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->leftJoin('users as actor', 'actor.id', '=', 'a.actor_id')
            ->leftJoin('locations as l', 'l.id', '=', 'bri.source_location_id')
            ->where('a.subject_type', 'borrow_request')
            ->whereIn('a.action', ['approve', 'reject', 'cancel'])
            ->select([
                DB::raw("CONCAT('review-', a.id, '-', bri.id) AS event_key"),
                DB::raw("CASE a.action WHEN 'approve' THEN 'request_approved' WHEN 'reject' THEN 'request_rejected' ELSE 'request_cancelled' END AS event_type"),
                'a.happened_at as occurred_at',
                'br.id as request_id',
                'bri.equipment_type_id',
                'e.code as equipment_code',
                'e.name as equipment_name',
                'bri.quantity',
                'a.actor_id',
                'actor.full_name as actor_name',
                'br.borrower_id',
                'borrower.full_name as borrower_name',
                DB::raw('NULL AS recipient_id'),
                DB::raw('NULL AS recipient_name'),
                DB::raw('NULL AS reporter_id'),
                DB::raw('NULL AS technician_id'),
                DB::raw("CASE a.action WHEN 'approve' THEN 'approved' WHEN 'reject' THEN 'rejected' ELSE 'cancelled' END AS status"),
                DB::raw('NULL AS condition_summary'),
                DB::raw("CASE WHEN a.action = 'reject' THEN br.rejection_reason ELSE NULL END AS detail"),
                'l.name as location_name',
            ]);

        $handovers = DB::table('handovers as h')
            ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('users as actor', 'actor.id', '=', 'h.handed_by')
            ->join('users as recipient', 'recipient.id', '=', 'h.received_by')
            ->join('handover_items as hi', 'hi.handover_id', '=', 'h.id')
            ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->leftJoin('stock_balances as sb', 'sb.id', '=', 'hi.source_balance_id')
            ->leftJoin('locations as l', 'l.id', '=', 'sb.location_id')
            ->select([
                DB::raw("CONCAT('handover-', h.id, '-', hi.id) AS event_key"),
                DB::raw("'handover' AS event_type"),
                'h.handed_at as occurred_at',
                'br.id as request_id',
                'bri.equipment_type_id',
                'e.code as equipment_code',
                'e.name as equipment_name',
                'hi.quantity',
                'h.handed_by as actor_id',
                'actor.full_name as actor_name',
                'br.borrower_id',
                'borrower.full_name as borrower_name',
                'h.received_by as recipient_id',
                'recipient.full_name as recipient_name',
                DB::raw('NULL AS reporter_id'),
                DB::raw('NULL AS technician_id'),
                DB::raw("CASE
                    WHEN br.status = 'handed_over'
                        AND br.due_at < UTC_TIMESTAMP()
                        AND NOT EXISTS (
                            SELECT 1
                            FROM handovers AS confirmed_handover
                            JOIN return_records AS confirmed_return
                                ON confirmed_return.handover_id = confirmed_handover.id
                            WHERE confirmed_handover.request_id = br.id
                                AND confirmed_return.status = 'confirmed'
                        )
                        AND NOT EXISTS (
                            SELECT 1
                            FROM handovers AS timely_handover
                            JOIN return_records AS timely_return
                                ON timely_return.handover_id = timely_handover.id
                            WHERE timely_handover.request_id = br.id
                                AND timely_return.status = 'requested'
                                AND timely_return.requested_at <= br.due_at
                        )
                    THEN 'overdue'
                    ELSE h.status
                END AS status"),
                'hi.condition_at_handover as condition_summary',
                DB::raw("'Bàn giao thiết bị' AS detail"),
                'l.name as location_name',
            ]);

        $returnRequests = DB::table('activity_logs as a')
            ->join('return_records as rr', 'rr.id', '=', 'a.subject_id')
            ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
            ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('users as actor', 'actor.id', '=', 'a.actor_id')
            ->join('handover_items as hi', 'hi.handover_id', '=', 'h.id')
            ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->leftJoin('stock_balances as sb', 'sb.id', '=', 'hi.source_balance_id')
            ->leftJoin('locations as l', 'l.id', '=', 'sb.location_id')
            ->where('a.subject_type', 'return_record')
            ->where('a.action', 'return')
            ->select([
                DB::raw("CONCAT('return-request-', a.id, '-', hi.id) AS event_key"),
                DB::raw("'return_requested' AS event_type"),
                'a.happened_at as occurred_at',
                'br.id as request_id',
                'bri.equipment_type_id',
                'e.code as equipment_code',
                'e.name as equipment_name',
                'hi.quantity',
                'rr.requested_by as actor_id',
                'actor.full_name as actor_name',
                'br.borrower_id',
                'borrower.full_name as borrower_name',
                DB::raw('NULL AS recipient_id'),
                DB::raw('NULL AS recipient_name'),
                DB::raw('NULL AS reporter_id'),
                DB::raw('NULL AS technician_id'),
                DB::raw("'requested' AS status"),
                DB::raw('NULL AS condition_summary'),
                DB::raw("'Đã gửi yêu cầu trả' AS detail"),
                'l.name as location_name',
            ]);

        $returnConfirmations = DB::table('return_records as rr')
            ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
            ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('users as actor', 'actor.id', '=', 'rr.received_by')
            ->join('return_items as ri', 'ri.return_record_id', '=', 'rr.id')
            ->join('handover_items as hi', 'hi.id', '=', 'ri.handover_item_id')
            ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->leftJoin('locations as l', 'l.id', '=', 'ri.destination_location_id')
            ->where('rr.status', 'confirmed')
            ->select([
                DB::raw("CONCAT('return-confirm-', rr.id, '-', ri.id) AS event_key"),
                DB::raw("'return_confirmed' AS event_type"),
                'rr.received_at as occurred_at',
                'br.id as request_id',
                'bri.equipment_type_id',
                'e.code as equipment_code',
                'e.name as equipment_name',
                DB::raw('(ri.good_quantity + ri.damaged_quantity + ri.missing_quantity) AS quantity'),
                'rr.received_by as actor_id',
                'actor.full_name as actor_name',
                'br.borrower_id',
                'borrower.full_name as borrower_name',
                'rr.received_by as recipient_id',
                'actor.full_name as recipient_name',
                DB::raw('NULL AS reporter_id'),
                DB::raw('NULL AS technician_id'),
                'rr.status',
                DB::raw("CONCAT('Tốt: ', ri.good_quantity, ', Hỏng: ', ri.damaged_quantity, ', Mất: ', ri.missing_quantity) AS condition_summary"),
                DB::raw("'Đã tiếp nhận và xác nhận trả' AS detail"),
                'l.name as location_name',
            ]);

        $damageReports = DB::table('damage_reports as dr')
            ->join('equipment_types as e', 'e.id', '=', 'dr.equipment_type_id')
            ->join('users as reporter', 'reporter.id', '=', 'dr.reporter_id')
            ->leftJoin('handover_items as hi', 'hi.id', '=', 'dr.handover_item_id')
            ->leftJoin('handovers as h', 'h.id', '=', 'hi.handover_id')
            ->leftJoin('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->leftJoin('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->leftJoin('return_items as ri', 'ri.id', '=', 'dr.return_item_id')
            ->leftJoin('return_records as rr', 'rr.id', '=', 'ri.return_record_id')
            ->leftJoin('handovers as return_h', 'return_h.id', '=', 'rr.handover_id')
            ->leftJoin('borrow_requests as return_br', 'return_br.id', '=', 'return_h.request_id')
            ->leftJoin('users as return_borrower', 'return_borrower.id', '=', 'return_br.borrower_id')
            ->select([
                DB::raw("CONCAT('damage-report-', dr.id) AS event_key"),
                DB::raw("'damage_report' AS event_type"),
                'dr.reported_at as occurred_at',
                DB::raw('COALESCE(br.id, return_br.id) as request_id'),
                'dr.equipment_type_id',
                'e.code as equipment_code',
                'e.name as equipment_name',
                'dr.quantity',
                'dr.reporter_id as actor_id',
                'reporter.full_name as actor_name',
                DB::raw('COALESCE(br.borrower_id, return_br.borrower_id) as borrower_id'),
                DB::raw('COALESCE(borrower.full_name, return_borrower.full_name) as borrower_name'),
                DB::raw('NULL AS recipient_id'),
                DB::raw('NULL AS recipient_name'),
                'dr.reporter_id',
                DB::raw('NULL AS technician_id'),
                'dr.status',
                DB::raw('NULL AS condition_summary'),
                'dr.description as detail',
                DB::raw('NULL AS location_name'),
            ]);

        $damageClosures = DB::table('activity_logs as a')
            ->join('damage_reports as dr', 'dr.id', '=', 'a.subject_id')
            ->join('equipment_types as e', 'e.id', '=', 'dr.equipment_type_id')
            ->join('users as actor', 'actor.id', '=', 'a.actor_id')
            ->leftJoin('handover_items as hi', 'hi.id', '=', 'dr.handover_item_id')
            ->leftJoin('handovers as h', 'h.id', '=', 'hi.handover_id')
            ->leftJoin('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->leftJoin('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->leftJoin('return_items as ri', 'ri.id', '=', 'dr.return_item_id')
            ->leftJoin('return_records as rr', 'rr.id', '=', 'ri.return_record_id')
            ->leftJoin('handovers as return_h', 'return_h.id', '=', 'rr.handover_id')
            ->leftJoin('borrow_requests as return_br', 'return_br.id', '=', 'return_h.request_id')
            ->leftJoin('users as return_borrower', 'return_borrower.id', '=', 'return_br.borrower_id')
            ->where('a.subject_type', 'damage_report')
            ->where('a.action', 'close')
            ->select([
                DB::raw("CONCAT('damage-close-', a.id) AS event_key"),
                DB::raw("'damage_report_closed' AS event_type"),
                'a.happened_at as occurred_at',
                DB::raw('COALESCE(br.id, return_br.id) as request_id'),
                'dr.equipment_type_id',
                'e.code as equipment_code',
                'e.name as equipment_name',
                'dr.quantity',
                'a.actor_id',
                'actor.full_name as actor_name',
                DB::raw('COALESCE(br.borrower_id, return_br.borrower_id) as borrower_id'),
                DB::raw('COALESCE(borrower.full_name, return_borrower.full_name) as borrower_name'),
                DB::raw('NULL AS recipient_id'),
                DB::raw('NULL AS recipient_name'),
                'dr.reporter_id',
                DB::raw('NULL AS technician_id'),
                DB::raw("'closed' AS status"),
                DB::raw('NULL AS condition_summary'),
                DB::raw("'Đã nghiệm thu toàn bộ số lượng báo hỏng' AS detail"),
                DB::raw('NULL AS location_name'),
            ]);

        $maintenanceEvents = DB::table('activity_logs as a')
            ->join('maintenance_jobs as mj', 'mj.id', '=', 'a.subject_id')
            ->join('damage_reports as dr', 'dr.id', '=', 'mj.damage_report_id')
            ->join('equipment_types as e', 'e.id', '=', 'mj.equipment_type_id')
            ->leftJoin('users as actor', 'actor.id', '=', 'a.actor_id')
            ->leftJoin('handover_items as hi', 'hi.id', '=', 'dr.handover_item_id')
            ->leftJoin('handovers as h', 'h.id', '=', 'hi.handover_id')
            ->leftJoin('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->leftJoin('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->leftJoin('return_items as ri', 'ri.id', '=', 'dr.return_item_id')
            ->leftJoin('return_records as rr', 'rr.id', '=', 'ri.return_record_id')
            ->leftJoin('handovers as return_h', 'return_h.id', '=', 'rr.handover_id')
            ->leftJoin('borrow_requests as return_br', 'return_br.id', '=', 'return_h.request_id')
            ->leftJoin('users as return_borrower', 'return_borrower.id', '=', 'return_br.borrower_id')
            ->where('a.subject_type', 'maintenance_job')
            ->whereIn('a.action', ['schedule', 'start', 'progress', 'accept'])
            ->select([
                DB::raw("CONCAT('maintenance-', a.id) AS event_key"),
                DB::raw("CONCAT('maintenance_', a.action) AS event_type"),
                'a.happened_at as occurred_at',
                DB::raw('COALESCE(br.id, return_br.id) as request_id'),
                'mj.equipment_type_id',
                'e.code as equipment_code',
                'e.name as equipment_name',
                'mj.quantity',
                'a.actor_id',
                'actor.full_name as actor_name',
                DB::raw('COALESCE(br.borrower_id, return_br.borrower_id) as borrower_id'),
                DB::raw('COALESCE(borrower.full_name, return_borrower.full_name) as borrower_name'),
                DB::raw('NULL AS recipient_id'),
                DB::raw('NULL AS recipient_name'),
                'dr.reporter_id',
                'mj.technician_id',
                DB::raw("CASE a.action WHEN 'schedule' THEN 'scheduled' WHEN 'accept' THEN 'accepted' ELSE 'repairing' END AS status"),
                DB::raw('NULL AS condition_summary'),
                DB::raw('CAST(a.details_json AS CHAR) AS detail'),
                DB::raw('NULL AS location_name'),
            ]);

        $lossCases = DB::table('activity_logs as a')
            ->join('loss_cases as lc', 'lc.id', '=', 'a.subject_id')
            ->join('return_items as ri', 'ri.id', '=', 'lc.return_item_id')
            ->join('return_records as rr', 'rr.id', '=', 'ri.return_record_id')
            ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
            ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('handover_items as hi', 'hi.id', '=', 'ri.handover_item_id')
            ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
            ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
            ->leftJoin('users as actor', 'actor.id', '=', 'a.actor_id')
            ->leftJoin('locations as l', 'l.id', '=', 'ri.destination_location_id')
            ->where('a.subject_type', 'loss_case')
            ->whereIn('a.action', ['open', 'recover', 'write_off', 'close'])
            ->select([
                DB::raw("CONCAT('loss-case-', a.id) AS event_key"),
                DB::raw("CONCAT('loss_case_', a.action) AS event_type"),
                'a.happened_at as occurred_at',
                'br.id as request_id',
                'bri.equipment_type_id',
                'e.code as equipment_code',
                'e.name as equipment_name',
                'lc.quantity',
                'a.actor_id',
                'actor.full_name as actor_name',
                'br.borrower_id',
                'borrower.full_name as borrower_name',
                DB::raw('NULL AS recipient_id'),
                DB::raw('NULL AS recipient_name'),
                DB::raw('NULL AS reporter_id'),
                DB::raw('NULL AS technician_id'),
                DB::raw("CASE WHEN a.action = 'close' THEN 'closed' WHEN a.action = 'open' OR lc.status = 'open' THEN 'loss_open' ELSE lc.status END AS status"),
                DB::raw('NULL AS condition_summary'),
                DB::raw('CAST(a.details_json AS CHAR) AS detail'),
                'l.name as location_name',
            ]);

        return [
            $registration,
            $reviews,
            $handovers,
            $returnRequests,
            $returnConfirmations,
            $damageReports,
            $damageClosures,
            $maintenanceEvents,
            $lossCases,
        ];
    }
}
