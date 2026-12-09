<?php

namespace App\Support;

use Illuminate\Support\Carbon;

final class LocalTime
{
    public const ZONE = 'Asia/Ho_Chi_Minh';

    public static function format(\DateTimeInterface|string|null $utc, string $format = 'd/m/Y H:i'): string
    {
        if ($utc === null) {
            return '';
        }

        return Carbon::parse($utc, 'UTC')->tz(self::ZONE)->format($format);
    }
}
