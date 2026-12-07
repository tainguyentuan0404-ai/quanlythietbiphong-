<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class MaintenanceActivityFormatter
{
    private const LABELS = [
        'source_type' => 'Nguồn',
        'request_id' => 'Phiếu mượn',
        'quantity' => 'Số lượng',
        'report_quantity' => 'Số lượng báo hỏng',
        'processed_quantity' => 'Đã xử lý',
        'reported_quantity' => 'Đã báo hỏng trước đó',
        'confirmed_damaged_quantity' => 'Xác nhận hỏng khi trả',
        'planned_at' => 'Thời gian dự kiến',
        'repaired_quantity' => 'Sửa được',
        'damaged_quantity' => 'Còn hỏng',
        'retired_quantity' => 'Không thể sửa',
        'cost_amount' => 'Chi phí',
        'recovered_delta' => 'Thu hồi thêm',
        'recovered_total' => 'Tổng đã thu hồi',
        'recovered_quantity' => 'Thu hồi',
        'written_off_delta' => 'Ghi giảm thêm',
        'written_off_total' => 'Tổng đã ghi giảm',
        'written_off_quantity' => 'Ghi giảm',
        'physical_condition' => 'Tình trạng',
    ];

    private const SOURCES = [
        'stock' => 'Tồn kho',
        'handover' => 'Thiết bị đang mượn',
        'return' => 'Thiết bị khi nhận trả',
    ];

    private const CONDITIONS = [
        'good' => 'Tốt',
        'damaged' => 'Hỏng',
    ];

    public static function items(array $details): array
    {
        if (isset($details['current']) && is_array($details['current'])) {
            $details = $details['current'];
        }

        $items = [];
        foreach (self::LABELS as $key => $label) {
            if (!isset($details[$key]) || is_array($details[$key])) {
                continue;
            }
            $value = $details[$key];
            $items[] = $label.': '.match ($key) {
                'source_type' => self::SOURCES[$value] ?? $value,
                'physical_condition' => self::CONDITIONS[$value] ?? $value,
                'request_id' => '#'.sprintf('%03d', (int) $value),
                'planned_at' => Carbon::parse($value, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i'),
                'cost_amount' => number_format((float) $value, fmod((float) $value, 1.0) == 0.0 ? 0 : 2, ',', '.').' đ',
                default => $value,
            };
        }

        return $items;
    }
}
