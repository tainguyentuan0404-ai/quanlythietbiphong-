<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StockLedger
{
    private const MAX_QUANTITY = 4294967295;

    public static function lockOrCreate(int $equipmentTypeId, int $locationId, string $condition, string $useState): object
    {
        $key = [
            'equipment_type_id' => $equipmentTypeId,
            'location_id' => $locationId,
            'physical_condition' => $condition,
            'use_state' => $useState,
        ];
        $bucket = DB::table('stock_balances')->where($key);

        $balance = $bucket->lockForUpdate()->first(['id', 'quantity']);
        if ($balance) {
            return $balance;
        }

        DB::table('stock_balances')->insertOrIgnore($key + ['quantity' => 0]);

        return $bucket->lockForUpdate()->first(['id', 'quantity'])
            ?? throw new \RuntimeException('Unable to create or lock an equipment stock bucket.');
    }

    public static function increase(object $balance, int $quantity, string $field, string $overflowMessage): void
    {
        if ((int) $balance->quantity > self::MAX_QUANTITY - $quantity) {
            throw ValidationException::withMessages([$field => $overflowMessage]);
        }

        if (DB::table('stock_balances')->where('id', $balance->id)->increment('quantity', $quantity) !== 1) {
            throw new \RuntimeException('Unable to increase an equipment stock bucket.');
        }
    }

    public static function record(array $movement): void
    {
        DB::table('stock_movements')->insert($movement + [
            'from_balance_id' => null,
            'to_balance_id' => null,
            'handover_item_id' => null,
            'return_item_id' => null,
            'damage_report_id' => null,
            'maintenance_job_id' => null,
            'inventory_item_id' => null,
        ]);
    }
}
