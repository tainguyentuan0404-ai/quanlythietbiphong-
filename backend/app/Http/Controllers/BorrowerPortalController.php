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

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:120'],
            'only_ready' => ['nullable', 'in:1'],
        ]);
        $q = trim((string) ($filters['q'] ?? ''));
        $category = trim((string) ($filters['category'] ?? ''));
        $onlyReady = isset($filters['only_ready']);
        $categories = DB::table('equipment_types')
            ->where('is_active', true)
            ->whereNotNull('category')
            ->where('category', '<>', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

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

        if ($category !== '') {
            $equipmentQuery->where('e.category', $category);
        }
        if ($onlyReady) {
            $equipmentQuery->where('av.available_quantity', '>', 0);
        }

        $equipmentTypes = $equipmentQuery->paginate(18)->withQueryString()->through(function ($item) {
            $item->available_quantity = (int) $item->available_quantity;
            $item->image_url = $this->resolveImageUrl((string) $item->code);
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

        $dueAlerts = DB::table('borrow_requests as br')
            ->join('handovers as h', 'h.request_id', '=', 'br.id')
            ->leftJoin('return_records as rr', 'rr.handover_id', '=', 'h.id')
            ->where('br.borrower_id', $user->id)
            ->where('br.status', 'handed_over')
            ->where('h.status', 'handed_over')
            ->whereNull('rr.id')
            ->where('br.due_at', '<=', $now->copy()->addDay())
            ->orderBy('br.due_at')
            ->get(['br.id', 'br.due_at'])
            ->map(function ($alert) use ($now) {
                $dueAt = Carbon::parse($alert->due_at, 'UTC');
                $alert->is_overdue = $dueAt->lt($now);
                $alert->due_at_label = $dueAt->copy()->tz('Asia/Ho_Chi_Minh')->format('d/m H:i');
                $alert->overdue_duration = $alert->is_overdue ? BorrowRequestStatus::formatOverdueDuration($dueAt, $now) : null;
                return $alert;
            })
            ->sortByDesc('is_overdue')
            ->values();

        $totalRequestCount = DB::table('borrow_requests')
            ->where('borrower_id', $user->id)
            ->count();

        return view('borrower.home', [
            'equipmentTypes' => $equipmentTypes,
            'recentRequests' => $recentRequests,
            'totalRequestCount' => $totalRequestCount,
            'q' => $q,
            'category' => $category,
            'categories' => $categories,
            'onlyReady' => $onlyReady,
            'dueAlerts' => $dueAlerts,
            'borrowingRoutePrefix' => $usePersonalRoutes ? 'personal.borrowing.' : 'borrowing.',
            'maintenanceRoutePrefix' => $usePersonalRoutes ? 'personal.maintenance.' : 'maintenance.',
            'catalogStats' => $this->catalogStats($availability),
        ]);
    }

    public function showEquipment(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $equipment = DB::table('equipment_types')
            ->where('id', $id)
            ->where('is_active', true)
            ->first(['id', 'code', 'name', 'category', 'specification']);
        abort_unless($equipment, 404);
        $equipment->image_url = $this->resolveImageUrl((string) $equipment->code);
        $locations = DB::table('stock_balances as sb')
            ->join('locations as l', 'l.id', '=', 'sb.location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->where('sb.equipment_type_id', $id)
            ->where('sb.physical_condition', 'good')
            ->where('sb.use_state', 'ready')
            ->where('sb.quantity', '>', 0)
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->groupBy('l.id', 'r.name', 'l.name')
            ->orderBy('r.name')
            ->orderBy('l.name')
            ->get(['l.id', 'r.name as room_name', 'l.name as location_name', DB::raw('SUM(sb.quantity) as quantity')]);

        return view($request->ajax() ? 'borrower._equipment-detail' : 'borrower.equipment-show', [
            'equipment' => $equipment,
            'locations' => $locations,
            'availableQuantity' => (int) $locations->sum('quantity'),
            'borrowingRoutePrefix' => $user->canManageEquipment() ? 'personal.borrowing.' : 'borrowing.',
        ]);
    }

    private function resolveImageUrl(string $code): ?string
    {
        $base = strtolower(trim($code));
        if (preg_match('/\Atb-l\d{3}\z/', $base)) {
            foreach (['webp', 'png', 'jpg'] as $extension) {
                if (is_file(public_path("images/equipment/{$base}.{$extension}"))) {
                    return "/images/equipment/{$base}.{$extension}";
                }
            }
        }

        return null;
    }

    private function catalogStats($availability): array
    {
        $row = DB::table('equipment_types as e')
            ->where('e.is_active', true)
            ->leftJoinSub($availability, 'av', 'av.equipment_type_id', '=', 'e.id')
            ->selectRaw('COUNT(*) AS types, COALESCE(SUM(av.available_quantity), 0) AS ready')
            ->first();

        return ['types' => (int) $row->types, 'ready' => (int) $row->ready];
    }
}
