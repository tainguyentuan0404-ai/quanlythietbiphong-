<?php

namespace App\Http\Controllers;

use App\Support\BorrowRequestStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BorrowerPortalController
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $usePersonalRoutes = $user->canManageEquipment();

        $filters = $request->validate(['q' => ['nullable', 'string', 'max:255']]);
        $q = trim((string) ($filters['q'] ?? ''));

        $availability = DB::table('stock_balances as sb')
            ->join('locations as l', 'l.id', '=', 'sb.location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('sb.physical_condition', 'good')
            ->where('sb.use_state', 'ready')
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->groupBy('sb.equipment_type_id')
            ->select([
                'sb.equipment_type_id',
                DB::raw('SUM(sb.quantity) as available_quantity'),
            ]);

        $equipmentQuery = DB::table('equipment_types as e')
            ->leftJoinSub($availability, 'av', function ($join) {
                $join->on('av.equipment_type_id', '=', 'e.id');
            })
            ->where('e.is_active', true)
            ->orderByRaw('CASE WHEN COALESCE(av.available_quantity, 0) > 0 THEN 0 ELSE 1 END')
            ->orderBy('e.name')
            ->select([
                'e.id',
                'e.code',
                'e.name',
                'e.category',
                DB::raw('COALESCE(av.available_quantity, 0) as available_quantity'),
            ]);

        if ($q !== '') {
            $keyword = '%'.$q.'%';
            $equipmentQuery->where(function ($search) use ($keyword) {
                $search->whereLike('e.name', $keyword)
                    ->orWhereLike('e.code', $keyword);
            });
        }

        $equipmentTypes = $equipmentQuery->get()->map(function ($item) {
            $item->available_quantity = (int) $item->available_quantity;
            $item->image_url = $this->resolveImageUrl((string) $item->code, (string) $item->name);
            return $item;
        });

        $now = now('UTC');
        $recentRequests = DB::table('borrow_requests as br')
            ->leftJoin('handovers as h', 'h.request_id', '=', 'br.id')
            ->leftJoin('return_records as rr', 'rr.handover_id', '=', 'h.id')
            ->where('br.borrower_id', $user->id)
            ->orderByDesc('br.submitted_at')
            ->orderByDesc('br.id')
            ->limit(3)
            ->get([
                'br.id',
                'br.submitted_at',
                'br.pickup_at',
                'br.due_at',
                'br.status',
                'h.id as handover_id',
                'h.status as handover_status',
                'rr.id as return_record_id',
                'rr.status as return_status',
                'rr.requested_at as return_requested_at',
            ]);

        $requestIds = $recentRequests->pluck('id');
        $itemsByRequest = $requestIds->isEmpty()
            ? collect()
            : DB::table('borrow_request_items as bri')
                ->join('equipment_types as e', 'e.id', '=', 'bri.equipment_type_id')
                ->whereIn('bri.request_id', $requestIds)
                ->orderBy('bri.id')
                ->get([
                    'bri.request_id',
                    'e.code',
                    'e.name',
                    'bri.quantity',
                ])
                ->groupBy('request_id');

        foreach ($recentRequests as $borrowRequest) {
            BorrowRequestStatus::apply($borrowRequest, $now);
            $items = $itemsByRequest->get($borrowRequest->id, collect());
            $borrowRequest->items = $items;
            $first = $items->first();
            if ($first) {
                $extraCount = $items->count() - 1;
                $borrowRequest->summary_text = $first->quantity.' '.$first->name
                    .($extraCount > 0 ? ' (+'.$extraCount.' loại khác)' : '');
            } else {
                $borrowRequest->summary_text = 'Chưa có thiết bị';
            }
            $borrowRequest->can_request_return = $borrowRequest->status === 'handed_over'
                && $borrowRequest->handover_id
                && $borrowRequest->handover_status === 'handed_over'
                && !$borrowRequest->return_record_id;
            $borrowRequest->due_at_label = Carbon::parse($borrowRequest->due_at, 'UTC')
                ->tz('Asia/Ho_Chi_Minh')
                ->format('d/m H:i');
        }

        $totalRequestCount = DB::table('borrow_requests')
            ->where('borrower_id', $user->id)
            ->count();

        return view('borrower.home', [
            'equipmentTypes' => $equipmentTypes,
            'recentRequests' => $recentRequests,
            'totalRequestCount' => $totalRequestCount,
            'q' => $q,
            'borrowingRoutePrefix' => $usePersonalRoutes ? 'personal.borrowing.' : 'borrowing.',
            'maintenanceRoutePrefix' => $usePersonalRoutes ? 'personal.maintenance.' : 'maintenance.',
        ]);
    }

    private function resolveImageUrl(string $code, string $name): string
    {
        $normalizedCode = strtoupper(trim($code));
        $normalizedName = mb_strtolower($name, 'UTF-8');

        if ($normalizedCode === 'TB-L001' || str_contains($normalizedName, 'micro')) {
            return '/images/equipment/micro-khong-day.png';
        }
        if ($normalizedCode === 'TB-L002' || str_contains($normalizedName, 'usb-c') || str_contains($normalizedName, 'đầu chuyển')) {
            return '/images/equipment/dau-chuyen-usb-c.png';
        }

        return '/images/equipment/placeholder.svg';
    }
}
