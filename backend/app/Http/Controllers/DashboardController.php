<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController
{
    public function index(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        $pendingApprovalCount = DB::table('borrow_requests')
            ->where('status', 'submitted')
            ->count('id');
        $pendingHandoverCount = DB::table('borrow_requests')
            ->where('status', 'approved')
            ->count('id');
        $pendingReturnCount = DB::table('return_records as rr')
            ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
            ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->where('rr.status', 'requested')
            ->count('rr.id');
        $openDamageCount = DB::table('damage_reports')
            ->where('status', 'open')
            ->count('id');

        $cards = [
            [
                'label' => 'Chờ duyệt',
                'count' => $pendingApprovalCount,
                'url' => route('borrowing.index', ['status' => 'submitted']),
                'icon' => 'hourglass-split',
                'tone' => 'default',
            ],
            [
                'label' => 'Chờ bàn giao',
                'count' => $pendingHandoverCount,
                'url' => route('borrowing.index', ['status' => 'approved']),
                'icon' => 'boxes',
                'tone' => 'default',
            ],
            [
                'label' => 'Chờ nhận trả',
                'count' => $pendingReturnCount,
                'url' => route('borrowing.index').'#yeu-cau-tra',
                'icon' => 'arrow-counterclockwise',
                'tone' => 'default',
            ],
            [
                'label' => 'Báo hỏng chờ xử lý',
                'count' => $openDamageCount,
                'url' => route('maintenance.index', ['status' => 'open']),
                'icon' => 'exclamation-triangle',
                'tone' => $openDamageCount > 0 ? 'warn' : 'default',
            ],
        ];

        $pendingSubmittedQuery = DB::table('borrow_requests as br')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('roles as borrower_role', 'borrower_role.id', '=', 'borrower.role_id')
            ->where('br.status', 'submitted')
            ->selectRaw("br.id as request_id, borrower.full_name as borrower_name, borrower_role.code as borrower_role_code, 'Chờ duyệt' as task_label, 'Đã gửi' as time_label, br.submitted_at as sort_at");

        $pendingApprovedQuery = DB::table('borrow_requests as br')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('roles as borrower_role', 'borrower_role.id', '=', 'borrower.role_id')
            ->where('br.status', 'approved')
            ->selectRaw("br.id as request_id, borrower.full_name as borrower_name, borrower_role.code as borrower_role_code, 'Chờ bàn giao' as task_label, 'Hẹn nhận' as time_label, br.pickup_at as sort_at");

        $pendingReturnQuery = DB::table('return_records as rr')
            ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
            ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->join('users as borrower', 'borrower.id', '=', 'br.borrower_id')
            ->join('roles as borrower_role', 'borrower_role.id', '=', 'borrower.role_id')
            ->where('rr.status', 'requested')
            ->selectRaw("br.id as request_id, borrower.full_name as borrower_name, borrower_role.code as borrower_role_code, 'Chờ nhận trả' as task_label, 'Yêu cầu trả' as time_label, rr.requested_at as sort_at");

        $pendingUnion = $pendingSubmittedQuery
            ->unionAll($pendingApprovedQuery)
            ->unionAll($pendingReturnQuery);

        $pendingQueue = DB::query()
            ->fromSub($pendingUnion, 'pending_queue')
            ->orderBy('sort_at')
            ->orderBy('request_id')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                $row->time_display = Carbon::parse($row->sort_at, 'UTC')
                    ->tz('Asia/Ho_Chi_Minh')
                    ->format('d/m/Y H:i');

                return $row;
            });

        $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
        $monthStartUtc = $nowVn->copy()->startOfMonth()->utc()->format('Y-m-d H:i:s');
        $nextMonthStartUtc = $nowVn->copy()->startOfMonth()->addMonth()->utc()->format('Y-m-d H:i:s');

        $monthlyUsage = DB::table('handover_items as hi')
            ->join('handovers as h', 'h.id', '=', 'hi.handover_id')
            ->join('borrow_request_items as bri', 'bri.id', '=', 'hi.request_item_id')
            ->join('equipment_types as et', 'et.id', '=', 'bri.equipment_type_id')
            ->where('h.handed_at', '>=', $monthStartUtc)
            ->where('h.handed_at', '<', $nextMonthStartUtc)
            ->groupBy('et.id', 'et.code', 'et.name')
            ->orderByDesc('total_quantity')
            ->orderBy('et.code')
            ->limit(5)
            ->get([
                'et.id',
                'et.code',
                'et.name',
                DB::raw('SUM(hi.quantity) as total_quantity'),
            ]);

        $maxUsage = (int) ($monthlyUsage->max('total_quantity') ?? 0);
        $monthlyUsage = $monthlyUsage->map(function ($item) use ($maxUsage) {
            $item->total_quantity = (int) $item->total_quantity;
            $item->percent = $maxUsage > 0
                ? max(8, (int) round(($item->total_quantity / $maxUsage) * 100))
                : 0;

            return $item;
        });

        return view('dashboard.index', [
            'cards' => $cards,
            'pendingQueue' => $pendingQueue,
            'monthlyUsage' => $monthlyUsage,
            'monthLabel' => $nowVn->format('m/Y'),
        ]);
    }
}
