<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class ActivityLog
{
    public static function record(
        ?int $actorId,
        string $subjectType,
        int $subjectId,
        string $action,
        array $details,
        \DateTimeInterface|string $happenedAt
    ): void {
        DB::table('activity_logs')->insert([
            'actor_id' => $actorId,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'action' => $action,
            'details_json' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'happened_at' => $happenedAt,
        ]);
    }
}
