<?php

namespace App\Http\Controllers;

use App\Support\StockLedger;
use App\Support\ActivityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockMovementController
{
    private const MAX_QUANTITY = 4294967295;
    private const MISMATCH_MESSAGE = 'Biểu mẫu cũ đã được ghi cho một thao tác khác trước đó nên hệ thống giữ nguyên tồn kho. Vui lòng kiểm tra lại và gửi yêu cầu mới.';

    public function receipt(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        $data = $request->validate(
            [
                'token' => 'required|ulid',
                'location_id' => 'required|integer|min:1',
                'quantity' => 'required|integer|min:1|max:'.self::MAX_QUANTITY,
                'reason' => 'nullable|string|max:500',
            ],
            [
                'token.required' => 'Thiếu mã xác nhận thao tác.',
                'token.ulid' => 'Mã xác nhận thao tác không hợp lệ.',
                'location_id.required' => 'Vui lòng chọn tủ nhận.',
                'location_id.integer' => 'Tủ nhận không hợp lệ.',
                'location_id.min' => 'Tủ nhận không hợp lệ.',
                'quantity.required' => 'Vui lòng nhập số lượng nhập thêm.',
                'quantity.integer' => 'Số lượng nhập thêm phải là số nguyên.',
                'quantity.min' => 'Số lượng nhập thêm phải lớn hơn 0.',
                'quantity.max' => 'Số lượng nhập thêm vượt quá giới hạn cho phép.',
                'reason.max' => 'Lý do tối đa 500 ký tự.',
            ]
        );

        $token = strtoupper($data['token']);
        $locationId = (int) $data['location_id'];
        $qty = (int) $data['quantity'];
        $reason = $this->parseReason($data['reason'] ?? null);
        $expected = [
            'action' => 'receipt',
            'actor_id' => (int) $request->user()->id,
            'equipment_type_id' => $id,
            'location_id' => $locationId,
            'quantity' => $qty,
            'reason' => $reason,
        ];

        $result = $this->executeIdempotent(
            $request,
            $id,
            $token,
            $expected,
            function ($now) use ($request, $id, $token, $locationId, $qty, $reason) {
                $loc = DB::table('locations as l')
                    ->join('rooms as r', 'r.id', '=', 'l.room_id')
                    ->where('l.id', $locationId)
                    ->lockForUpdate()
                    ->first([
                        'l.id',
                        'l.name',
                        'l.is_active as loc_active',
                        'r.name as room',
                        'r.is_active as room_active',
                    ]);

                if (!$loc || !$loc->loc_active || !$loc->room_active) {
                    throw ValidationException::withMessages([
                        'location_id' => 'Tủ hoặc phòng nhận đã ngừng sử dụng hoặc không tồn tại.',
                    ]);
                }

                $balance = DB::table('stock_balances')
                    ->where('equipment_type_id', $id)
                    ->where('location_id', $locationId)
                    ->where('physical_condition', 'good')
                    ->where('use_state', 'ready')
                    ->lockForUpdate()
                    ->first();

                if ($balance) {
                    $current = (int) $balance->quantity;
                    if ($qty > self::MAX_QUANTITY - $current) {
                        throw ValidationException::withMessages([
                            'quantity' => 'Số lượng tại tủ nhận vượt quá giới hạn lưu trữ.',
                        ]);
                    }
                    DB::table('stock_balances')->where('id', $balance->id)->update([
                        'quantity' => $current + $qty,
                    ]);
                    $toBalanceId = (int) $balance->id;
                } else {
                    $toBalanceId = (int) DB::table('stock_balances')->insertGetId([
                        'equipment_type_id' => $id,
                        'location_id' => $locationId,
                        'physical_condition' => 'good',
                        'use_state' => 'ready',
                        'quantity' => $qty,
                    ]);
                }

                StockLedger::record([
                    'to_balance_id' => $toBalanceId,
                    'quantity' => $qty,
                    'event_kind' => 'receipt',
                    'actor_id' => $request->user()->id,
                    'idempotency_key' => 'stock-op-'.$token,
                    'happened_at' => $now,
                ]);

                ActivityLog::record(
                    $request->user()->id,
                    'equipment_type',
                    $id,
                    'receipt',
                    [
                        'token' => $token,
                        'location_id' => $locationId,
                        'quantity' => $qty,
                        'reason' => $reason,
                    ],
                    $now
                );

                return [
                    'state' => 'recorded',
                    'message' => 'Đã nhập thêm '.$qty.' chiếc vào '.$loc->room.' / '.$loc->name.'.',
                ];
            }
        );

        return $this->respond($request, $id, $result);
    }

    public function transfer(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        $data = $request->validate(
            [
                'token' => 'required|ulid',
                'from_location_id' => 'required|integer|min:1',
                'to_location_id' => 'required|integer|min:1|different:from_location_id',
                'quantity' => 'required|integer|min:1|max:'.self::MAX_QUANTITY,
                'reason' => 'nullable|string|max:500',
            ],
            [
                'token.required' => 'Thiếu mã xác nhận thao tác.',
                'token.ulid' => 'Mã xác nhận thao tác không hợp lệ.',
                'from_location_id.required' => 'Vui lòng chọn tủ nguồn.',
                'from_location_id.integer' => 'Tủ nguồn không hợp lệ.',
                'from_location_id.min' => 'Tủ nguồn không hợp lệ.',
                'to_location_id.required' => 'Vui lòng chọn tủ đích.',
                'to_location_id.integer' => 'Tủ đích không hợp lệ.',
                'to_location_id.min' => 'Tủ đích không hợp lệ.',
                'to_location_id.different' => 'Tủ đích phải khác tủ nguồn.',
                'quantity.required' => 'Vui lòng nhập số lượng chuyển.',
                'quantity.integer' => 'Số lượng chuyển phải là số nguyên.',
                'quantity.min' => 'Số lượng chuyển phải lớn hơn 0.',
                'quantity.max' => 'Số lượng chuyển vượt quá giới hạn cho phép.',
                'reason.max' => 'Lý do tối đa 500 ký tự.',
            ]
        );

        $token = strtoupper($data['token']);
        $fromId = (int) $data['from_location_id'];
        $toId = (int) $data['to_location_id'];
        $qty = (int) $data['quantity'];
        $reason = $this->parseReason($data['reason'] ?? null);
        $expected = [
            'action' => 'transfer',
            'actor_id' => (int) $request->user()->id,
            'equipment_type_id' => $id,
            'from_location_id' => $fromId,
            'to_location_id' => $toId,
            'quantity' => $qty,
            'reason' => $reason,
        ];

        $result = $this->executeIdempotent(
            $request,
            $id,
            $token,
            $expected,
            function ($now) use ($request, $id, $token, $fromId, $toId, $qty, $reason) {
                $sortedIds = [$fromId, $toId];
                sort($sortedIds, SORT_NUMERIC);

                $locations = DB::table('locations as l')
                    ->join('rooms as r', 'r.id', '=', 'l.room_id')
                    ->whereIn('l.id', $sortedIds)
                    ->orderBy('l.id')
                    ->lockForUpdate()
                    ->get([
                        'l.id',
                        'l.name',
                        'l.is_active as loc_active',
                        'r.name as room',
                        'r.is_active as room_active',
                    ])
                    ->keyBy('id');

                $fromLoc = $locations->get($fromId);
                if (!$fromLoc || !$fromLoc->loc_active || !$fromLoc->room_active) {
                    throw ValidationException::withMessages([
                        'from_location_id' => 'Tủ hoặc phòng nguồn đã ngừng sử dụng hoặc không tồn tại.',
                    ]);
                }

                $toLoc = $locations->get($toId);
                if (!$toLoc || !$toLoc->loc_active || !$toLoc->room_active) {
                    throw ValidationException::withMessages([
                        'to_location_id' => 'Tủ hoặc phòng đích đã ngừng sử dụng hoặc không tồn tại.',
                    ]);
                }

                $balances = DB::table('stock_balances')
                    ->where('equipment_type_id', $id)
                    ->whereIn('location_id', $sortedIds)
                    ->where('physical_condition', 'good')
                    ->where('use_state', 'ready')
                    ->orderBy('location_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('location_id');

                $fromBalance = $balances->get($fromId);
                $available = $fromBalance ? (int) $fromBalance->quantity : 0;
                if ($available < $qty) {
                    throw ValidationException::withMessages([
                        'quantity' => $fromLoc->name.' chỉ có '.$available.' chiếc sẵn sàng, không đủ để chuyển '.$qty.' chiếc.',
                    ]);
                }

                $toBalance = $balances->get($toId);
                if ($toBalance && $qty > self::MAX_QUANTITY - (int) $toBalance->quantity) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Số lượng tại tủ đích vượt quá giới hạn lưu trữ.',
                    ]);
                }

                DB::table('stock_balances')->where('id', $fromBalance->id)->update([
                    'quantity' => $available - $qty,
                ]);

                if ($toBalance) {
                    DB::table('stock_balances')->where('id', $toBalance->id)->update([
                        'quantity' => (int) $toBalance->quantity + $qty,
                    ]);
                    $toBalanceId = (int) $toBalance->id;
                } else {
                    $toBalanceId = (int) DB::table('stock_balances')->insertGetId([
                        'equipment_type_id' => $id,
                        'location_id' => $toId,
                        'physical_condition' => 'good',
                        'use_state' => 'ready',
                        'quantity' => $qty,
                    ]);
                }

                StockLedger::record([
                    'from_balance_id' => $fromBalance->id,
                    'to_balance_id' => $toBalanceId,
                    'quantity' => $qty,
                    'event_kind' => 'transfer',
                    'actor_id' => $request->user()->id,
                    'idempotency_key' => 'stock-op-'.$token,
                    'happened_at' => $now,
                ]);

                ActivityLog::record(
                    $request->user()->id,
                    'equipment_type',
                    $id,
                    'transfer',
                    [
                        'token' => $token,
                        'from_location_id' => $fromId,
                        'to_location_id' => $toId,
                        'quantity' => $qty,
                        'reason' => $reason,
                    ],
                    $now
                );

                return [
                    'state' => 'recorded',
                    'message' => 'Đã chuyển '.$qty.' chiếc từ '.$fromLoc->name.' sang '.$toLoc->name.'.',
                ];
            }
        );

        return $this->respond($request, $id, $result);
    }

    public function retire(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        $data = $request->validate(
            [
                'token' => 'required|ulid',
                'balance_id' => 'required|integer|min:1',
                'quantity' => 'required|integer|min:1|max:'.self::MAX_QUANTITY,
                'reason' => 'required|string|max:500',
            ],
            [
                'token.required' => 'Thiếu mã xác nhận thao tác.',
                'token.ulid' => 'Mã xác nhận thao tác không hợp lệ.',
                'balance_id.required' => 'Vui lòng chọn nơi thanh lý.',
                'quantity.required' => 'Vui lòng nhập số lượng thanh lý.',
                'quantity.min' => 'Số lượng thanh lý phải lớn hơn 0.',
                'reason.required' => 'Vui lòng nhập lý do thanh lý.',
                'reason.max' => 'Lý do tối đa 500 ký tự.',
            ]
        );

        $token = strtoupper($data['token']);
        $balanceId = (int) $data['balance_id'];
        $qty = (int) $data['quantity'];
        $reason = $this->parseReason($data['reason']);
        $expected = [
            'action' => 'retire',
            'actor_id' => (int) $request->user()->id,
            'equipment_type_id' => $id,
            'balance_id' => $balanceId,
            'quantity' => $qty,
            'reason' => $reason,
        ];

        $result = $this->executeIdempotent(
            $request,
            $id,
            $token,
            $expected,
            function ($now) use ($request, $id, $token, $balanceId, $qty, $reason) {
                $source = DB::table('stock_balances')
                    ->where('id', $balanceId)
                    ->where('equipment_type_id', $id)
                    ->whereIn('use_state', ['ready', 'blocked'])
                    ->lockForUpdate()
                    ->first();
                $available = $source ? (int) $source->quantity : 0;
                $held = $source && $source->use_state === 'blocked'
                    ? $this->unitsHeldByDamageReports($id, (int) $source->location_id)
                    : 0;
                $free = max(0, $available - $held);
                if ($free < $qty) {
                    throw ValidationException::withMessages([
                        'quantity' => $held > 0
                            ? 'Chỉ thanh lý được '.$free.' chiếc. '.min($held, $available).' chiếc đang chờ xử lý báo hỏng.'
                            : 'Chỉ còn '.$available.' chiếc, không đủ để thanh lý '.$qty.' chiếc.',
                    ]);
                }

                $retired = StockLedger::lockOrCreate($id, (int) $source->location_id, $source->physical_condition, 'retired');
                DB::table('stock_balances')->where('id', $source->id)->update(['quantity' => $available - $qty]);
                StockLedger::increase($retired, $qty, 'quantity', 'Số lượng thanh lý vượt quá giới hạn lưu trữ.');
                StockLedger::record([
                    'from_balance_id' => $source->id,
                    'to_balance_id' => $retired->id,
                    'quantity' => $qty,
                    'event_kind' => 'retire',
                    'actor_id' => $request->user()->id,
                    'idempotency_key' => 'stock-op-'.$token,
                    'happened_at' => $now,
                ]);
                ActivityLog::record($request->user()->id, 'equipment_type', $id, 'retire', [
                    'token' => $token,
                    'location_id' => (int) $source->location_id,
                    'quantity' => $qty,
                    'reason' => $reason,
                ], $now);

                return ['state' => 'recorded', 'message' => 'Đã thanh lý '.$qty.' chiếc.'];
            }
        );

        return $this->respond($request, $id, $result);
    }

    private function unitsHeldByDamageReports(int $equipmentTypeId, int $locationId): int
    {
        return (int) DB::table('damage_reports as dr')
            ->leftJoin('stock_balances as sb', 'sb.id', '=', 'dr.source_balance_id')
            ->leftJoin('return_items as ri', 'ri.id', '=', 'dr.return_item_id')
            ->where('dr.equipment_type_id', $equipmentTypeId)
            ->whereIn('dr.status', ['open', 'in_progress'])
            ->whereRaw('COALESCE(sb.location_id, ri.destination_location_id) = ?', [$locationId])
            ->selectRaw('COALESCE(SUM(dr.quantity - (SELECT COALESCE(SUM(mj.quantity), 0) FROM maintenance_jobs mj WHERE mj.damage_report_id = dr.id AND mj.started_at IS NOT NULL)), 0) AS held')
            ->value('held');
    }

    private function executeIdempotent(Request $request, int $id, string $token, array $expected, callable $writer): array
    {
        $key = 'stock-op-'.$token;

        try {
            return DB::transaction(function () use ($id, $token, $key, $expected, $writer) {
                $equipment = DB::table('equipment_types')->where('id', $id)->lockForUpdate()->first();
                abort_unless($equipment, 404);
                if (!$equipment->is_active && $expected['action'] !== 'retire') {
                    throw ValidationException::withMessages([
                        'equipment' => 'Loại thiết bị đã ngừng sử dụng nên không thể ghi biến động kho.',
                    ]);
                }

                $existing = DB::table('stock_movements')->where('idempotency_key', $key)->first();
                if ($existing) {
                    return $this->classifyExistingMovement($existing, $token, $expected);
                }

                return $writer(now('UTC'));
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = DB::table('stock_movements')->where('idempotency_key', $key)->first();
            if (!$existing) {
                throw $e;
            }
            return $this->classifyExistingMovement($existing, $token, $expected);
        }
    }

    private function classifyExistingMovement(object $existing, string $token, array $expected): array
    {
        $fromBalance = $existing->from_balance_id
            ? DB::table('stock_balances')->where('id', $existing->from_balance_id)->first(['equipment_type_id', 'location_id'])
            : null;
        $toBalance = $existing->to_balance_id
            ? DB::table('stock_balances')->where('id', $existing->to_balance_id)->first(['equipment_type_id', 'location_id'])
            : null;

        $log = DB::table('activity_logs')
            ->where('subject_type', 'equipment_type')
            ->where('action', $existing->event_kind)
            ->where('details_json->token', $token)
            ->orderBy('id')
            ->first(['subject_id', 'details_json']);
        $details = $log ? (json_decode((string) $log->details_json, true) ?: []) : [];
        $recordedReason = array_key_exists('reason', $details) ? $details['reason'] : null;

        $recordedTypeId = (int) ($toBalance->equipment_type_id ?? $fromBalance->equipment_type_id ?? 0);
        $baseMatches = $existing->event_kind === $expected['action']
            && (int) $existing->actor_id === (int) $expected['actor_id']
            && $recordedTypeId === (int) $expected['equipment_type_id']
            && (int) $existing->quantity === (int) $expected['quantity']
            && $recordedReason === $expected['reason'];

        $locationsMatch = false;
        if ($baseMatches && $expected['action'] === 'receipt') {
            $locationsMatch = $existing->from_balance_id === null
                && $toBalance !== null
                && (int) $toBalance->location_id === (int) $expected['location_id'];
        } elseif ($baseMatches && $expected['action'] === 'transfer') {
            $locationsMatch = $fromBalance !== null
                && $toBalance !== null
                && (int) $fromBalance->location_id === (int) $expected['from_location_id']
                && (int) $toBalance->location_id === (int) $expected['to_location_id'];
        } elseif ($baseMatches && $expected['action'] === 'retire') {
            $locationsMatch = (int) $existing->from_balance_id === (int) $expected['balance_id'];
        }

        if ($locationsMatch) {
            return [
                'state' => 'idempotent',
                'message' => 'Yêu cầu này đã được ghi nhận trước đó.',
            ];
        }

        return [
            'state' => 'mismatch',
            'message' => self::MISMATCH_MESSAGE,
        ];
    }

    private function respond(Request $request, int $id, array $result)
    {
        if ($result['state'] === 'mismatch') {
            return redirect('/equipment/'.$id)
                ->withErrors(['token' => $result['message']])
                ->withInput($request->except('token'));
        }

        return redirect('/equipment/'.$id)->with('status', $result['message']);
    }

    private function parseReason(?string $reason): ?string
    {
        $trimmed = trim((string) $reason);
        return $trimmed === '' ? null : $trimmed;
    }
}
