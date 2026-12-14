<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ReportableHandoverItems
{
    public static function for(int $userId, bool $canManage, ?int $requestId = null): Collection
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

        if ($requestId !== null) {
            $query->where('br.id', $requestId);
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
}
