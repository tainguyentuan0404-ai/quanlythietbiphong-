<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

final class BorrowRequestScopes
{
    public static function confirmedReturnExists(Builder $query): Builder
    {
        return $query->selectRaw('1')
            ->from('handovers as return_handover')
            ->join('return_records as confirmed_record', 'confirmed_record.handover_id', '=', 'return_handover.id')
            ->whereColumn('return_handover.request_id', 'br.id')
            ->where('confirmed_record.status', 'confirmed');
    }

    public static function overdue(Builder $query, Carbon $now): Builder
    {
        return $query
            ->where('br.status', 'handed_over')
            ->where('br.due_at', '<', $now)
            ->whereExists(function ($handover) {
                $handover->selectRaw('1')
                    ->from('handovers as overdue_handover')
                    ->whereColumn('overdue_handover.request_id', 'br.id');
            })
            ->whereNotExists(fn ($confirmed) => self::confirmedReturnExists($confirmed))
            ->whereNotExists(function ($onTimeReturn) {
                $onTimeReturn->selectRaw('1')
                    ->from('handovers as timely_handover')
                    ->join('return_records as timely_record', 'timely_record.handover_id', '=', 'timely_handover.id')
                    ->whereColumn('timely_handover.request_id', 'br.id')
                    ->where('timely_record.status', 'requested')
                    ->whereColumn('timely_record.requested_at', '<=', 'br.due_at');
            });
    }
}
