<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ExpectedReturns
{
    public static function byPair(string $pickupAtUtc, Carbon $now): array
    {
        $nowUtc = $now->copy()->utc()->format('Y-m-d H:i:s');
        $pickupUtc = Carbon::parse($pickupAtUtc, 'UTC')->format('Y-m-d H:i:s');
        if ($pickupUtc <= $nowUtc) {
            return [];
        }

        $reported = DB::table('damage_reports')
            ->selectRaw('handover_item_id, SUM(quantity) AS reported_quantity')
            ->whereNotNull('handover_item_id')
            ->groupBy('handover_item_id');

        $rows = DB::table('handover_items as hi')
            ->join('handovers as h', 'h.id', '=', 'hi.handover_id')
            ->join('borrow_requests as br', 'br.id', '=', 'h.request_id')
            ->join('stock_balances as sb', 'sb.id', '=', 'hi.source_balance_id')
            ->join('equipment_types as e', 'e.id', '=', 'sb.equipment_type_id')
            ->join('locations as l', 'l.id', '=', 'sb.location_id')
            ->join('rooms as r', 'r.id', '=', 'l.room_id')
            ->leftJoinSub($reported, 'reported', 'reported.handover_item_id', '=', 'hi.id')
            ->where('e.is_active', true)
            ->where('l.is_active', true)
            ->where('r.is_active', true)
            ->where('h.status', 'handed_over')
            ->where('br.status', 'handed_over')
            ->where('br.due_at', '>', $nowUtc)
            ->where('br.due_at', '<=', $pickupUtc)
            ->whereNotExists(function ($confirmedReturn) {
                $confirmedReturn->selectRaw('1')
                    ->from('return_records as rr')
                    ->whereColumn('rr.handover_id', 'h.id')
                    ->where('rr.status', 'confirmed');
            })
            ->groupBy('sb.equipment_type_id', 'sb.location_id')
            ->get([
                'sb.equipment_type_id',
                'sb.location_id',
                DB::raw('SUM(GREATEST(0, CAST(hi.quantity AS SIGNED) - CAST(COALESCE(reported.reported_quantity, 0) AS SIGNED))) as expected_quantity'),
            ]);

        $byPair = [];
        foreach ($rows as $row) {
            $quantity = (int) $row->expected_quantity;
            if ($quantity > 0) {
                $byPair[$row->equipment_type_id.':'.$row->location_id] = $quantity;
            }
        }

        return $byPair;
    }
}
