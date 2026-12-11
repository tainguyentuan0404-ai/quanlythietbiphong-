<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Queries\HistoryEvents;
use App\Support\BorrowRequestScopes;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HistoryReportController
{
    private const STATUS_LABELS = [
        'submitted' => 'Chờ duyệt',
        'approved' => 'Đã duyệt',
        'rejected' => 'Từ chối',
        'cancelled' => 'Đã hủy',
        'handed_over' => 'Đang mượn',
        'overdue' => 'Quá hạn',
        'returned' => 'Đã trả',
        'requested' => 'Chờ tiếp nhận trả',
        'confirmed' => 'Đã xác nhận trả',
        'open' => 'Chờ tiếp nhận',
        'in_progress' => 'Đang xử lý',
        'loss_open' => 'Đang xử lý',
        'repairing' => 'Đang bảo trì',
        'closed' => 'Đã xử lý',
        'scheduled' => 'Đã lập lịch',
        'accepted' => 'Đã nghiệm thu',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $filters = $this->validatedFilters($request, $user);

        $staffUserIds = DB::table('users')
            ->join('roles', 'roles.id', '=', 'users.role_id')
            ->where('roles.code', 'staff')
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $history = new HistoryEvents($user);
        $events = $history->paginate($filters, 30)->withQueryString();
        $events->getCollection()->transform(fn ($event) => $this->presentEvent($event, $staffUserIds));

        $statuses = $history->statuses()
            ->map(fn ($status) => $status === 'loss_open' ? 'in_progress' : $status)
            ->push('overdue')
            ->unique()
            ->sort()
            ->values();

        return view('history.index', [
            'events' => $events,
            'filters' => $filters,
            'statuses' => $statuses,
            'statusLabels' => self::STATUS_LABELS,
            'equipmentTypes' => DB::table('equipment_types')->orderBy('name')->get(['id', 'code', 'name']),
            'users' => $user->canManageEquipment()
                ? DB::table('users')->orderBy('full_name')->get(['id', 'full_name'])
                : DB::table('users')->where('id', $user->id)->get(['id', 'full_name']),
            'stats' => $this->statistics($filters, $user),
            'displayTimezone' => $this->localTimezone(),
        ]);
    }

    public function export(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $filters = $this->validatedFilters($request, $user);

        return $this->downloadCsv((new HistoryEvents($user))->all($filters));
    }

    private function validatedFilters(Request $request, User $user): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'equipment_type_id' => ['nullable', 'integer', 'exists:equipment_types,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'string', 'max:32'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (!$user->canManageEquipment()
            && isset($filters['user_id'])
            && (int) $filters['user_id'] !== (int) $user->id
        ) {
            abort(403);
        }
        if (!empty($filters['from']) && !empty($filters['to']) && $filters['from'] > $filters['to']) {
            throw ValidationException::withMessages([
                'to' => 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.',
            ]);
        }

        return $filters;
    }

    private function statistics(array $filters, User $user): array
    {
        $requests = $this->filteredBorrowRequests($filters, $user);
        $requestCount = (clone $requests)->count('br.id');
        $currentlyBorrowed = (clone $requests)
            ->where('br.status', 'handed_over')
            ->whereNotExists(fn ($confirmed) => BorrowRequestScopes::confirmedReturnExists($confirmed))
            ->count('br.id');
        $returned = (clone $requests)
            ->whereExists(fn ($confirmed) => BorrowRequestScopes::confirmedReturnExists($confirmed))
            ->count('br.id');
        $overdue = BorrowRequestScopes::overdue(clone $requests, now('UTC'))->count('br.id');

        $damaged = DB::table('stock_balances')
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'blocked');
        if (!empty($filters['equipment_type_id'])) {
            $damaged->where('equipment_type_id', (int) $filters['equipment_type_id']);
        }

        $maintenance = DB::table('stock_balances')->where('use_state', 'maintenance');
        if (!empty($filters['equipment_type_id'])) {
            $maintenance->where('equipment_type_id', (int) $filters['equipment_type_id']);
        }

        $completedJobs = $this->filteredMaintenanceJobs($filters, $user)
            ->where('mj.status', 'accepted')
            ->whereNotNull('mj.accepted_at');

        $discrepancy = DB::table('inventory_items as ii')
            ->join('inventory_sessions as s', 's.id', '=', 'ii.session_id')
            ->where('s.status', 'closed')
            ->whereNotNull('ii.counted_quantity')
            ->whereColumn('ii.counted_quantity', '<>', 'ii.expected_quantity');
        if (!empty($filters['equipment_type_id'])) {
            $discrepancy->where('ii.equipment_type_id', (int) $filters['equipment_type_id']);
        }
        if (!empty($filters['from'])) {
            $discrepancy->where('s.closed_at', '>=', \Illuminate\Support\Carbon::parse($filters['from'], 'Asia/Ho_Chi_Minh')->startOfDay()->utc());
        }
        if (!empty($filters['to'])) {
            $discrepancy->where('s.closed_at', '<=', \Illuminate\Support\Carbon::parse($filters['to'], 'Asia/Ho_Chi_Minh')->endOfDay()->utc());
        }

        return [
            'discrepancy' => $user->canManageEquipment() ? $discrepancy->count() : null,
            'request_count' => $requestCount,
            'currently_borrowed' => $currentlyBorrowed,
            'returned' => $returned,
            'overdue' => $overdue,
            'damaged' => (int) $damaged->sum('quantity'),
            'maintenance' => (int) $maintenance->sum('quantity'),
            'repaired' => (int) (clone $completedJobs)->sum('mj.repaired_quantity'),
            'maintenance_cost' => (float) ((clone $completedJobs)->sum('mj.cost_amount') ?? 0),
        ];
    }

    private function filteredBorrowRequests(array $filters, User $user): Builder
    {
        $requests = DB::table('borrow_requests as br');
        $this->applyBorrowRequestFilters($requests, $filters, $user, true);

        return $requests;
    }

    private function applyBorrowRequestFilters(
        Builder $requests,
        array $filters,
        User $user,
        bool $includeStatus
    ): void {
        if (!$user->canManageEquipment()) {
            $requests->where('br.borrower_id', $user->id);
        }
        if (!empty($filters['equipment_type_id'])) {
            $equipmentId = (int) $filters['equipment_type_id'];
            $requests->whereExists(function ($items) use ($equipmentId) {
                $items->selectRaw('1')
                    ->from('borrow_request_items as bri_filter')
                    ->whereColumn('bri_filter.request_id', 'br.id')
                    ->where('bri_filter.equipment_type_id', $equipmentId);
            });
        }
        if (!empty($filters['user_id'])) {
            $personId = (int) $filters['user_id'];
            $requests->where(function ($people) use ($personId) {
                $people->where('br.borrower_id', $personId)
                    ->orWhere('br.reviewed_by', $personId)
                    ->orWhereExists(function ($handover) use ($personId) {
                        $handover->selectRaw('1')->from('handovers as h_filter')
                            ->whereColumn('h_filter.request_id', 'br.id')
                            ->where(function ($participants) use ($personId) {
                                $participants->where('h_filter.handed_by', $personId)
                                    ->orWhere('h_filter.received_by', $personId);
                            });
                    })
                    ->orWhereExists(function ($return) use ($personId) {
                        $return->selectRaw('1')->from('handovers as h_filter')
                            ->join('return_records as rr_filter', 'rr_filter.handover_id', '=', 'h_filter.id')
                            ->whereColumn('h_filter.request_id', 'br.id')
                            ->where(function ($participants) use ($personId) {
                                $participants->where('rr_filter.requested_by', $personId)
                                    ->orWhere('rr_filter.received_by', $personId);
                            });
                    })
                    ->orWhereExists(function ($activity) use ($personId) {
                        $activity->selectRaw('1')->from('activity_logs as a_filter')
                            ->where('a_filter.subject_type', 'borrow_request')
                            ->whereColumn('a_filter.subject_id', 'br.id')
                            ->where('a_filter.actor_id', $personId);
                    });
            });
        }
        if (!empty($filters['from'])) {
            $from = Carbon::createFromFormat('Y-m-d', $filters['from'], $this->localTimezone())
                ->startOfDay()
                ->utc()
                ->format('Y-m-d H:i:s');
            $requests->where('br.submitted_at', '>=', $from);
        }
        if (!empty($filters['to'])) {
            $to = Carbon::createFromFormat('Y-m-d', $filters['to'], $this->localTimezone())
                ->addDay()
                ->startOfDay()
                ->utc()
                ->format('Y-m-d H:i:s');
            $requests->where('br.submitted_at', '<', $to);
        }
        if (!empty($filters['q'])) {
            $keyword = '%'.ltrim(trim($filters['q']), '#').'%';
            $requests->where(function ($search) use ($keyword) {
                $search->whereRaw('CAST(br.id AS CHAR) LIKE ?', [$keyword])
                    ->orWhereExists(function ($borrower) use ($keyword) {
                        $borrower->selectRaw('1')->from('users as user_filter')
                            ->whereColumn('user_filter.id', 'br.borrower_id')
                            ->whereLike('user_filter.full_name', $keyword);
                    })
                    ->orWhereExists(function ($equipment) use ($keyword) {
                        $equipment->selectRaw('1')->from('borrow_request_items as bri_filter')
                            ->join('equipment_types as e_filter', 'e_filter.id', '=', 'bri_filter.equipment_type_id')
                            ->whereColumn('bri_filter.request_id', 'br.id')
                            ->where(function ($names) use ($keyword) {
                                $names->whereLike('e_filter.code', $keyword)
                                    ->orWhereLike('e_filter.name', $keyword);
                            });
                    });
            });
        }
        if ($includeStatus && !empty($filters['status'])) {
            $requestStatuses = ['submitted', 'approved', 'rejected', 'cancelled', 'handed_over'];
            if (in_array($filters['status'], $requestStatuses, true)) {
                $requests->where('br.status', $filters['status']);
            } elseif ($filters['status'] === 'returned') {
                $requests->whereExists(fn ($confirmed) => BorrowRequestScopes::confirmedReturnExists($confirmed));
            } elseif ($filters['status'] === 'overdue') {
                BorrowRequestScopes::overdue($requests, now('UTC'));
            } else {
                $requests->whereRaw('1 = 0');
            }
        }
    }

    private function filteredMaintenanceJobs(array $filters, User $user): Builder
    {
        $jobs = DB::table('maintenance_jobs as mj')
            ->join('damage_reports as dr', 'dr.id', '=', 'mj.damage_report_id')
            ->join('equipment_types as e', 'e.id', '=', 'mj.equipment_type_id')
            ->leftJoin('handover_items as hi', 'hi.id', '=', 'dr.handover_item_id')
            ->leftJoin('handovers as h', 'h.id', '=', 'hi.handover_id')
            ->leftJoin('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->leftJoin('return_items as ri', 'ri.id', '=', 'dr.return_item_id')
            ->leftJoin('return_records as rr', 'rr.id', '=', 'ri.return_record_id')
            ->leftJoin('handovers as return_h', 'return_h.id', '=', 'rr.handover_id')
            ->leftJoin('borrow_requests as return_br', 'return_br.id', '=', 'return_h.request_id');
        if (!$user->canManageEquipment()) {
            $jobs->where(function ($scope) use ($user) {
                $scope->where('dr.reporter_id', $user->id)
                    ->orWhere('br.borrower_id', $user->id)
                    ->orWhere('return_br.borrower_id', $user->id);
            });
        }
        if (!empty($filters['equipment_type_id'])) {
            $jobs->where('mj.equipment_type_id', (int) $filters['equipment_type_id']);
        }
        if (!empty($filters['user_id'])) {
            $personId = (int) $filters['user_id'];
            $jobs->where(function ($people) use ($personId) {
                $people->where('mj.technician_id', $personId)
                    ->orWhere('dr.reporter_id', $personId)
                    ->orWhere('br.borrower_id', $personId)
                    ->orWhere('return_br.borrower_id', $personId)
                    ->orWhereExists(function ($activity) use ($personId) {
                        $activity->selectRaw('1')->from('activity_logs as a_filter')
                            ->where('a_filter.subject_type', 'maintenance_job')
                            ->whereColumn('a_filter.subject_id', 'mj.id')
                            ->where('a_filter.actor_id', $personId);
                    });
            });
        }
        if (!empty($filters['from'])) {
            $from = Carbon::createFromFormat('Y-m-d', $filters['from'], $this->localTimezone())
                ->startOfDay()
                ->utc()
                ->format('Y-m-d H:i:s');
            $jobs->where('mj.accepted_at', '>=', $from);
        }
        if (!empty($filters['to'])) {
            $to = Carbon::createFromFormat('Y-m-d', $filters['to'], $this->localTimezone())
                ->addDay()
                ->startOfDay()
                ->utc()
                ->format('Y-m-d H:i:s');
            $jobs->where('mj.accepted_at', '<', $to);
        }
        if (!empty($filters['q'])) {
            $keyword = '%'.ltrim(trim($filters['q']), '#').'%';
            $jobs->where(function ($search) use ($keyword) {
                $search->whereLike('e.code', $keyword)
                    ->orWhereLike('e.name', $keyword)
                    ->orWhereLike('dr.description', $keyword)
                    ->orWhereRaw('CAST(mj.id AS CHAR) LIKE ?', [$keyword])
                    ->orWhereRaw('CAST(dr.id AS CHAR) LIKE ?', [$keyword]);
            });
        }
        if (!empty($filters['status'])) {
            $jobStatuses = ['scheduled' => 'scheduled', 'repairing' => 'in_progress', 'accepted' => 'accepted'];
            if (isset($jobStatuses[$filters['status']])) {
                $jobs->where('mj.status', $jobStatuses[$filters['status']]);
            } else {
                $jobs->whereRaw('1 = 0');
            }
        }

        return $jobs->select('mj.*');
    }

    private function localTimezone(): string
    {
        return 'Asia/Ho_Chi_Minh';
    }

    private function downloadCsv(Builder $events)
    {
        return response()->streamDownload(function () use ($events) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Thời điểm',
                'Sự kiện',
                'Mã phiếu',
                'Thiết bị',
                'Số lượng',
                'Người mượn',
                'Người thực hiện',
                'Người tiếp nhận',
                'Trạng thái',
                'Tình trạng',
                'Chi tiết',
                'Vị trí',
            ]);

            foreach ($events->orderByDesc('history.occurred_at')->orderBy('history.event_key')->cursor() as $row) {
                $event = $this->presentEvent($row);
                fputcsv($output, array_map($this->csvSafe(...), [
                    Carbon::parse($event->occurred_at, 'UTC')->tz($this->localTimezone())->format('d/m/Y H:i'),
                    $event->event_label,
                    $event->request_id,
                    trim(($event->equipment_code ?? '').' '.$event->equipment_name),
                    $event->quantity,
                    $event->borrower_name,
                    $event->actor_name,
                    $event->recipient_name,
                    $event->status_label,
                    $event->condition_summary,
                    $event->detail,
                    $event->location_name,
                ]));
            }
            fclose($output);
        }, 'lich-su-bao-cao-'.now($this->localTimezone())->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function presentEvent(object $event, array $staffUserIds = []): object
    {
        $eventLabels = [
            'borrow_registered' => 'Đăng ký mượn',
            'request_approved' => 'Duyệt phiếu',
            'request_rejected' => 'Từ chối phiếu',
            'request_cancelled' => 'Hủy phiếu',
            'handover' => 'Bàn giao thiết bị',
            'return_requested' => 'Yêu cầu trả',
            'return_confirmed' => 'Xác nhận trả',
            'damage_report' => 'Báo hỏng thiết bị',
            'damage_report_closed' => 'Hoàn tất xử lý báo hỏng',
            'maintenance_schedule' => 'Lập lịch bảo trì',
            'maintenance_start' => 'Bắt đầu bảo trì',
            'maintenance_progress' => 'Cập nhật tiến độ bảo trì',
            'maintenance_accept' => 'Nghiệm thu bảo trì',
            'loss_case_open' => 'Mở hồ sơ thất lạc',
            'loss_case_recover' => 'Thu hồi thiết bị thất lạc',
            'loss_case_write_off' => 'Ghi giảm thiết bị thất lạc',
            'loss_case_close' => 'Đóng hồ sơ thất lạc',
        ];
        $event->event_label = $eventLabels[$event->event_type] ?? $event->event_type;
        $event->status_label = self::STATUS_LABELS[$event->status] ?? $event->status;
        $event->detail_items = [];
        $event->condition_items = $event->event_type === 'return_confirmed' && $event->condition_summary
            ? array_map(fn ($part) => explode(': ', $part, 2) + [1 => ''], explode(', ', $event->condition_summary))
            : [];

        if (str_starts_with($event->event_type, 'maintenance_') && $event->detail !== null) {
            $details = json_decode($event->detail, true, 512, JSON_THROW_ON_ERROR);
            $result = $details['current'] ?? $details;
            if (isset($result['repaired_quantity'], $result['damaged_quantity'], $result['retired_quantity'])) {
                $event->detail_items = [
                    ['Sửa được', $result['repaired_quantity']],
                    ['Còn hỏng', $result['damaged_quantity']],
                    ['Không thể sửa', $result['retired_quantity']],
                ];
                if (isset($result['cost_amount']) && $result['cost_amount'] !== null) {
                    $cost = (float) $result['cost_amount'];
                    $event->detail_items[] = ['Chi phí', number_format($cost, fmod($cost, 1.0) == 0.0 ? 0 : 2, ',', '.').' đ'];
                }
            } elseif (isset($details['quantity'])) {
                $event->detail_items = [['Số lượng', $details['quantity']]];
            } else {
                $event->detail = 'Cập nhật công việc bảo trì';
            }
        }
        if (str_starts_with($event->event_type, 'loss_case_') && $event->detail !== null) {
            $details = json_decode($event->detail, true, 512, JSON_THROW_ON_ERROR);
            $event->detail_items = match ($event->event_type) {
                'loss_case_open' => [['Số lượng thất lạc', $details['quantity'] ?? $event->quantity]],
                'loss_case_recover' => [['Thu hồi thêm', $details['recovered_delta'] ?? 0], ['Tổng đã thu hồi', $details['recovered_total'] ?? 0]],
                'loss_case_write_off' => [['Ghi giảm thêm', $details['written_off_delta'] ?? 0], ['Tổng đã ghi giảm', $details['written_off_total'] ?? 0]],
                'loss_case_close' => [['Thu hồi', $details['recovered_quantity'] ?? 0], ['Ghi giảm', $details['written_off_quantity'] ?? 0]],
                default => [],
            };
            if ($event->detail_items === []) {
                $event->detail = 'Cập nhật hồ sơ thất lạc';
            }
        }
        if ($event->detail_items !== []) {
            $event->detail = implode(', ', array_map(fn ($item) => $item[0].': '.$item[1], $event->detail_items));
        }

        $event->is_staff_borrower = $event->borrower_id !== null
            && in_array((int) $event->borrower_id, $staffUserIds, true);

        return $event;
    }

    private function csvSafe(mixed $value): mixed
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^\s*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }
}
