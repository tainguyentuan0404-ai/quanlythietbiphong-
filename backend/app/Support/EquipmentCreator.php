<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class EquipmentCreator
{
    public static function nameTaken(string $name, ?callable $except = null): bool
    {
        return DB::table('equipment_types')
            ->where('name', $name)
            ->when($except !== null, fn ($query) => $query->where($except))
            ->lockForUpdate()
            ->exists();
    }

    public static function create(array $fields, string $code, int $locationId, int $quantity, int $actorId): int
    {
        $id = DB::table('equipment_types')->insertGetId($fields + ['code' => $code, 'qr_code' => $code]);
        $balanceId = DB::table('stock_balances')->insertGetId([
            'equipment_type_id' => $id,
            'location_id' => $locationId,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => $quantity,
        ]);
        if ($quantity > 0) {
            StockLedger::record([
                'to_balance_id' => $balanceId,
                'quantity' => $quantity,
                'event_kind' => 'opening',
                'actor_id' => $actorId,
                'idempotency_key' => 'opening-'.$code,
                'happened_at' => now('UTC'),
            ]);
        }
        ActivityLog::record($actorId, 'equipment_type', $id, 'create', ['location_id' => $locationId, 'quantity' => $quantity], now('UTC'));

        return $id;
    }
}
