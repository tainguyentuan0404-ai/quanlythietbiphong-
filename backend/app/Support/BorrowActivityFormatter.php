<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BorrowActivityFormatter
{
    private const SUBJECT_ACTION_LABELS = [
        'damage_report' => [
            'accept' => 'Tiếp nhận báo hỏng',
            'close' => 'Đã xử lý xong báo hỏng',
        ],
    ];

    private const ACTION_LABELS = [
        'create' => 'Tạo phiếu',
        'submit' => 'Gửi phiếu',
        'approve' => 'Duyệt phiếu',
        'reject' => 'Từ chối phiếu',
        'handover' => 'Bàn giao thiết bị',
        'return' => 'Xử lý trả thiết bị',
        'return_confirm' => 'Xác nhận trả thiết bị',
        'report' => 'Báo hỏng thiết bị',
        'verify_return' => 'Đối chiếu báo hỏng khi trả thiết bị',
        'open' => 'Ghi nhận thiết bị bị mất',
        'recover' => 'Tìm lại thiết bị bị mất',
        'write_off' => 'Xác nhận thiết bị mất hẳn',
        'resolve' => 'Cập nhật thiết bị bị mất',
        'close' => 'Xử lý xong thiết bị bị mất',
        'cancel' => 'Hủy phiếu',
        'debt_settle' => 'Hoàn tất nợ thiết bị',
        'update' => 'Cập nhật phiếu',
    ];

    private const STATUS_LABELS = [
        'submitted' => 'Chờ duyệt',
        'approved' => 'Đã duyệt',
        'rejected' => 'Từ chối',
        'cancelled' => 'Đã hủy',
        'handed_over' => 'Đang mượn',
        'returned' => 'Đã trả',
        'requested' => 'Chờ tiếp nhận trả',
        'confirmed' => 'Đã xác nhận trả',
    ];

    public static function formatCollection(
        Collection $activities,
        object $borrowRequest,
        Collection $requestItems,
        Collection $handoverItems,
        Collection $returnItems
    ): Collection {
        $parsed = $activities->map(function (object $activity): object {
            $decoded = null;
            if (is_string($activity->details_json) && $activity->details_json !== '') {
                try {
                    $decoded = json_decode($activity->details_json, true, 512, JSON_THROW_ON_ERROR);
                } catch (\Throwable) {
                    $decoded = null;
                }
            }
            $activity->details = is_array($decoded) ? $decoded : [];

            return $activity;
        });

        $equipmentIds = [];
        $locationIds = [];
        $userIds = [];
        $requestItemsById = [];
        $handoverItemsById = [];
        $returnItemsById = [];

        foreach ($requestItems as $item) {
            if (isset($item->id)) {
                $requestItemsById[(int) $item->id] = $item;
            }
            if (isset($item->equipment_type_id)) {
                $equipmentIds[] = (int) $item->equipment_type_id;
            }
            if (isset($item->source_location_id)) {
                $locationIds[] = (int) $item->source_location_id;
            }
        }
        foreach ($handoverItems as $item) {
            if (isset($item->handover_item_id)) {
                $handoverItemsById[(int) $item->handover_item_id] = $item;
            }
        }
        foreach ($returnItems as $item) {
            if (isset($item->return_item_id)) {
                $returnItemsById[(int) $item->return_item_id] = $item;
            }
        }

        foreach ($parsed as $activity) {
            $details = $activity->details;
            foreach (['received_by', 'resolved_by'] as $userKey) {
                if (isset($details[$userKey]) && is_numeric($details[$userKey])) {
                    $userIds[] = (int) $details[$userKey];
                }
            }
            if (isset($details['destination_location_id']) && is_numeric($details['destination_location_id'])) {
                $locationIds[] = (int) $details['destination_location_id'];
            }
            if (isset($details['capacity']) && is_array($details['capacity'])) {
                foreach ($details['capacity'] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    if (isset($row['equipment_type_id']) && is_numeric($row['equipment_type_id'])) {
                        $equipmentIds[] = (int) $row['equipment_type_id'];
                    }
                    if (isset($row['location_id']) && is_numeric($row['location_id'])) {
                        $locationIds[] = (int) $row['location_id'];
                    }
                }
            }
            if (isset($details['items']) && is_array($details['items'])) {
                foreach ($details['items'] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    if (isset($row['equipment_type_id']) && is_numeric($row['equipment_type_id'])) {
                        $equipmentIds[] = (int) $row['equipment_type_id'];
                    }
                    if (isset($row['location_id']) && is_numeric($row['location_id'])) {
                        $locationIds[] = (int) $row['location_id'];
                    }
                    if (isset($row['destination_location_id']) && is_numeric($row['destination_location_id'])) {
                        $locationIds[] = (int) $row['destination_location_id'];
                    }
                }
            }
        }

        $equipmentIds = array_values(array_unique(array_filter($equipmentIds, fn ($id) => $id > 0)));
        $locationIds = array_values(array_unique(array_filter($locationIds, fn ($id) => $id > 0)));
        $userIds = array_values(array_unique(array_filter($userIds, fn ($id) => $id > 0)));

        $equipmentNames = $equipmentIds === []
            ? []
            : DB::table('equipment_types')
                ->whereIn('id', $equipmentIds)
                ->pluck('name', 'id')
                ->all();

        $locationNames = $locationIds === []
            ? []
            : DB::table('locations as l')
                ->join('rooms as r', 'r.id', '=', 'l.room_id')
                ->whereIn('l.id', $locationIds)
                ->get(['l.id', 'l.name as location_name', 'r.name as room_name'])
                ->mapWithKeys(fn ($loc) => [(int) $loc->id => $loc->room_name.' / '.$loc->location_name])
                ->all();

        $userNames = $userIds === []
            ? []
            : DB::table('users')
                ->whereIn('id', $userIds)
                ->pluck('full_name', 'id')
                ->all();

        return $parsed->map(function (object $activity) use (
            $borrowRequest,
            $requestItemsById,
            $handoverItemsById,
            $returnItemsById,
            $equipmentNames,
            $locationNames,
            $userNames
        ): object {
            $details = $activity->details;
            $subjectType = (string) ($activity->subject_type ?? '');
            $action = (string) $activity->action;
            $activity->action_label = self::resolveActionLabel($subjectType, $action);
            $activity->summary_items = array_map(fn ($line) => (array) $line, self::buildSummaryLines(
                $subjectType,
                $action,
                $details,
                $borrowRequest,
                $requestItemsById,
                $handoverItemsById,
                $returnItemsById,
                $equipmentNames,
                $locationNames,
                $userNames
            ));
            $activity->summary_lines = array_map(fn ($parts) => implode(', ', $parts), $activity->summary_items);

            return $activity;
        });
    }

    private static function resolveActionLabel(string $subjectType, string $action): string
    {
        return self::SUBJECT_ACTION_LABELS[$subjectType][$action]
            ?? self::ACTION_LABELS[$action]
            ?? $action;
    }

    private static function buildSummaryLines(
        string $subjectType,
        string $action,
        array $details,
        object $borrowRequest,
        array $requestItemsById,
        array $handoverItemsById,
        array $returnItemsById,
        array $equipmentNames,
        array $locationNames,
        array $userNames
    ): array {
        if ($subjectType === 'damage_report' && in_array($action, ['accept', 'close'], true)) {
            return [];
        }

        return match ($action) {
            'approve' => self::formatApprove($details, $equipmentNames, $locationNames),
            'handover' => self::formatHandover(
                $details,
                $borrowRequest,
                $requestItemsById,
                $handoverItemsById,
                $equipmentNames,
                $locationNames,
                $userNames
            ),
            'return' => self::formatReturnRequest($details),
            'return_confirm' => self::formatReturnConfirm(
                $details,
                $handoverItemsById,
                $returnItemsById,
                $locationNames
            ),
            'reject' => self::formatReject($details),
            'cancel' => self::formatCancel($details),
            'debt_settle' => self::formatDebtSettle($details),
            'report' => self::formatReport($details, $handoverItemsById, $returnItemsById),
            'verify_return' => self::formatVerifyReturn($details, $returnItemsById),
            'open' => self::formatLossOpen($details, $returnItemsById),
            'recover' => self::formatLossRecover($details, $locationNames),
            'write_off' => self::formatLossWriteOff($details),
            'close' => self::formatLossClose($details),
            'create', 'submit', 'update' => self::formatBasicRequest($details),
            default => [],
        };
    }

    private static function formatApprove(array $details, array $equipmentNames, array $locationNames): array
    {
        $lines = [];
        $capacity = $details['capacity'] ?? null;
        if (is_array($capacity)) {
            foreach ($capacity as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $parts = [];
                if (isset($entry['equipment_type_id']) && isset($equipmentNames[(int) $entry['equipment_type_id']])) {
                    $parts[] = $equipmentNames[(int) $entry['equipment_type_id']];
                }
                if (isset($entry['location_id']) && isset($locationNames[(int) $entry['location_id']])) {
                    $parts[] = $locationNames[(int) $entry['location_id']];
                }
                if (isset($entry['quantity']) && is_numeric($entry['quantity'])) {
                    $parts[] = 'Duyệt '.((int) $entry['quantity']).' chiếc';
                }
                if ($parts !== []) {
                    $lines[] = $parts;
                }
            }
        }
        if ($lines === [] && isset($details['quantity']) && is_numeric($details['quantity'])) {
            $lines[] = 'Số lượng duyệt: '.((int) $details['quantity']).' chiếc';
        }

        return $lines;
    }

    private static function formatHandover(
        array $details,
        object $borrowRequest,
        array $requestItemsById,
        array $handoverItemsById,
        array $equipmentNames,
        array $locationNames,
        array $userNames
    ): array {
        $lines = [];
        if (isset($details['received_by']) && is_numeric($details['received_by'])) {
            $recipientId = (int) $details['received_by'];
            $recipientName = $userNames[$recipientId]
                ?? ((int) ($borrowRequest->borrower_id ?? 0) === $recipientId ? ($borrowRequest->borrower_name ?? null) : null);
            if ($recipientName !== null && $recipientName !== '') {
                $lines[] = 'Người nhận: '.$recipientName;
            }
        }

        $items = $details['items'] ?? null;
        if (is_array($items)) {
            foreach ($items as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                [$equipmentName, $locationLabel] = self::resolveHandoverItemMeta(
                    $entry,
                    $requestItemsById,
                    $handoverItemsById,
                    $equipmentNames,
                    $locationNames
                );
                $parts = [];
                if ($equipmentName !== null) {
                    $parts[] = $equipmentName;
                }
                if ($locationLabel !== null) {
                    $parts[] = $locationLabel;
                }
                if (isset($entry['quantity']) && is_numeric($entry['quantity'])) {
                    $parts[] = 'Số lượng: '.((int) $entry['quantity']).' chiếc';
                }
                $condition = isset($entry['condition_at_handover']) ? trim((string) $entry['condition_at_handover']) : '';
                if ($condition !== '') {
                    $parts[] = 'Tình trạng: '.$condition;
                }
                if ($parts !== []) {
                    $lines[] = $parts;
                }
            }
        }

        return $lines;
    }

    private static function formatReturnRequest(array $details): array
    {
        if (($details['status'] ?? null) === 'requested') {
            return ['Đã gửi yêu cầu tiếp nhận trả thiết bị.'];
        }

        return [];
    }

    private static function formatReturnConfirm(
        array $details,
        array $handoverItemsById,
        array $returnItemsById,
        array $locationNames
    ): array {
        $lines = [];
        $items = $details['items'] ?? null;
        if (!is_array($items)) {
            return [];
        }

        foreach ($items as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $meta = null;
            if (isset($entry['return_item_id'], $returnItemsById[(int) $entry['return_item_id']])) {
                $meta = $returnItemsById[(int) $entry['return_item_id']];
            } elseif (isset($entry['handover_item_id'], $handoverItemsById[(int) $entry['handover_item_id']])) {
                $meta = $handoverItemsById[(int) $entry['handover_item_id']];
            }

            $parts = [];
            if ($meta && !empty($meta->equipment_name ?? ($meta->equipment_name ?? $meta->name ?? null) ?? null)) {
                $parts[] = $meta->equipment_name ?? ($meta->equipment_name ?? $meta->name ?? null);
            }

            $quantities = [];
            foreach ([
                'good_quantity' => 'Trả',
                'damaged_quantity' => 'Hỏng',
                'missing_quantity' => 'Thiếu',
            ] as $key => $label) {
                if (isset($entry[$key]) && is_numeric($entry[$key]) && (int) $entry[$key] > 0) {
                    $quantities[] = $label.' '.((int) $entry[$key]).' chiếc';
                }
            }
            if ($quantities !== []) {
                $parts[] = implode(', ', $quantities);
            }

            if (isset($entry['destination_location_id']) && isset($locationNames[(int) $entry['destination_location_id']])) {
                $parts[] = 'Nhập về: '.$locationNames[(int) $entry['destination_location_id']];
            }

            if ($parts !== []) {
                $lines[] = $parts;
            }
        }
        if (isset($details['debt']['due_date'], $details['debt']['commitment_note'])) {
            $lines[] = ['Còn nợ, hẹn '.Carbon::parse($details['debt']['due_date'])->format('d/m/Y'), 'Cam kết: '.$details['debt']['commitment_note']];
        }

        return $lines;
    }

    private static function formatDebtSettle(array $details): array
    {
        $parts = [];
        if (isset($details['compensation_amount'])) {
            $parts[] = 'Tiền bồi thường: '.number_format((float) $details['compensation_amount'], 0, ',', '.').' đ';
        }
        if (isset($details['settle_note'])) {
            $parts[] = 'Ghi chú: '.$details['settle_note'];
        }

        return $parts !== [] ? [$parts] : [];
    }

    private static function formatReject(array $details): array
    {
        $reason = isset($details['rejection_reason']) ? trim((string) $details['rejection_reason']) : '';

        return $reason !== '' ? ['Lý do từ chối: '.$reason] : [];
    }

    private static function formatCancel(array $details): array
    {
        $prev = $details['previous_status'] ?? null;
        if (!is_string($prev) || $prev === '') {
            return [];
        }

        return ['Trạng thái trước khi hủy: '.(self::STATUS_LABELS[$prev] ?? $prev)];
    }

    private static function formatReport(array $details, array $handoverItemsById, array $returnItemsById): array
    {
        $parts = [];
        $meta = null;
        if (isset($details['return_item_id'], $returnItemsById[(int) $details['return_item_id']])) {
            $meta = $returnItemsById[(int) $details['return_item_id']];
        } elseif (isset($details['handover_item_id'], $handoverItemsById[(int) $details['handover_item_id']])) {
            $meta = $handoverItemsById[(int) $details['handover_item_id']];
        }
        if ($meta && !empty(($meta->equipment_name ?? $meta->name ?? null))) {
            $parts[] = ($meta->equipment_name ?? $meta->name ?? null);
        }
        if (isset($details['quantity']) && is_numeric($details['quantity'])) {
            $parts[] = 'Số lượng báo hỏng: '.((int) $details['quantity']).' chiếc';
        }
        if (isset($details['source_type'])) {
            $sourceLabel = match ($details['source_type']) {
                'handover' => 'Nguồn: Thiết bị đang mượn',
                'return' => 'Nguồn: Thiết bị khi nhận trả',
                'stock' => 'Nguồn: Tồn kho',
                default => null,
            };
            if ($sourceLabel !== null) {
                $parts[] = $sourceLabel;
            }
        }

        return $parts !== [] ? [$parts] : [];
    }

    private static function formatVerifyReturn(array $details, array $returnItemsById): array
    {
        $parts = [];
        if (isset($details['return_item_id'], $returnItemsById[(int) $details['return_item_id']])) {
            $meta = $returnItemsById[(int) $details['return_item_id']];
            if (!empty(($meta->equipment_name ?? $meta->name ?? null))) {
                $parts[] = ($meta->equipment_name ?? $meta->name ?? null);
            }
        }
        if (isset($details['reported_quantity']) && is_numeric($details['reported_quantity'])) {
            $parts[] = 'Đã báo hỏng trước đó: '.((int) $details['reported_quantity']).' chiếc';
        }
        if (isset($details['confirmed_damaged_quantity']) && is_numeric($details['confirmed_damaged_quantity'])) {
            $parts[] = 'Xác nhận hỏng khi trả: '.((int) $details['confirmed_damaged_quantity']).' chiếc';
        }

        return $parts !== [] ? [$parts] : [];
    }

    private static function formatLossOpen(array $details, array $returnItemsById): array
    {
        $parts = [];
        if (isset($details['return_item_id'], $returnItemsById[(int) $details['return_item_id']])) {
            $meta = $returnItemsById[(int) $details['return_item_id']];
            if (!empty(($meta->equipment_name ?? $meta->name ?? null))) {
                $parts[] = ($meta->equipment_name ?? $meta->name ?? null);
            }
        }
        if (isset($details['quantity']) && is_numeric($details['quantity'])) {
            $parts[] = 'Số lượng mất: '.((int) $details['quantity']).' chiếc';
        }

        return $parts !== [] ? [$parts] : [];
    }

    private static function formatLossRecover(array $details, array $locationNames): array
    {
        $parts = [];
        if (isset($details['recovered_delta']) && is_numeric($details['recovered_delta'])) {
            $parts[] = 'Tìm lại thêm '.((int) $details['recovered_delta']).' chiếc';
        }
        if (isset($details['recovered_total']) && is_numeric($details['recovered_total'])) {
            $parts[] = 'Tổng đã tìm lại '.((int) $details['recovered_total']).' chiếc';
        }
        if (isset($details['physical_condition']) && is_string($details['physical_condition'])) {
            $conditionLabel = $details['physical_condition'] === 'good'
                ? 'Tốt'
                : ($details['physical_condition'] === 'damaged' ? 'Hỏng' : $details['physical_condition']);
            $parts[] = 'Tình trạng: '.$conditionLabel;
        }
        if (isset($details['destination_location_id'], $locationNames[(int) $details['destination_location_id']])) {
            $parts[] = 'Nhập về: '.$locationNames[(int) $details['destination_location_id']];
        }

        return $parts !== [] ? [$parts] : [];
    }

    private static function formatLossWriteOff(array $details): array
    {
        $parts = [];
        if (isset($details['written_off_delta']) && is_numeric($details['written_off_delta'])) {
            $parts[] = 'Mất hẳn thêm '.((int) $details['written_off_delta']).' chiếc';
        }
        if (isset($details['written_off_total']) && is_numeric($details['written_off_total'])) {
            $parts[] = 'Tổng đã mất hẳn '.((int) $details['written_off_total']).' chiếc';
        }

        return $parts !== [] ? [$parts] : [];
    }

    private static function formatLossClose(array $details): array
    {
        $parts = ['Xử lý xong thiết bị bị mất'];
        if (isset($details['recovered_quantity']) && is_numeric($details['recovered_quantity'])) {
            $parts[] = 'Tìm lại '.((int) $details['recovered_quantity']).' chiếc';
        }
        if (isset($details['written_off_quantity']) && is_numeric($details['written_off_quantity'])) {
            $parts[] = 'Mất hẳn '.((int) $details['written_off_quantity']).' chiếc';
        }

        return count($parts) > 1 ? [$parts] : [];
    }

    private static function formatBasicRequest(array $details): array
    {
        if (isset($details['purpose']) && is_string($details['purpose'])) {
            $label = match ($details['purpose']) {
                'practice' => 'Thực hành',
                'teaching' => 'Dạy học',
                default => $details['purpose'],
            };

            return ['Mục đích mượn: '.$label];
        }

        return [];
    }

    private static function resolveHandoverItemMeta(
        array $entry,
        array $requestItemsById,
        array $handoverItemsById,
        array $equipmentNames,
        array $locationNames
    ): array {
        $meta = null;
        if (isset($entry['handover_item_id'], $handoverItemsById[(int) $entry['handover_item_id']])) {
            $meta = $handoverItemsById[(int) $entry['handover_item_id']];
        } elseif (isset($entry['request_item_id'], $requestItemsById[(int) $entry['request_item_id']])) {
            $meta = $requestItemsById[(int) $entry['request_item_id']];
        }

        $equipmentName = null;
        if ($meta && !empty(($meta->equipment_name ?? $meta->name ?? null))) {
            $equipmentName = ($meta->equipment_name ?? $meta->name ?? null);
        } elseif (isset($entry['equipment_type_id'], $equipmentNames[(int) $entry['equipment_type_id']])) {
            $equipmentName = $equipmentNames[(int) $entry['equipment_type_id']];
        }

        $locationLabel = null;
        if ($meta && !empty($meta->room_name) && !empty($meta->location_name)) {
            $locationLabel = $meta->room_name.' / '.$meta->location_name;
        } elseif (isset($entry['location_id'], $locationNames[(int) $entry['location_id']])) {
            $locationLabel = $locationNames[(int) $entry['location_id']];
        }

        return [$equipmentName, $locationLabel];
    }
}
