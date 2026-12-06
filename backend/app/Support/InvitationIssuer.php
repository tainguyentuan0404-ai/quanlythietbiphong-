<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class InvitationIssuer
{
    public const TYPES = ['sv' => 'student', 'gv' => 'lecturer'];
    private const CODE_PATTERNS = ['student' => '/\ADHSV\d{8}\z/', 'lecturer' => '/\ADHGV\d{7}\z/'];

    public static function parse(iterable $lines): array
    {
        $rows = [];
        $problems = [];
        foreach ($lines as $lineNumber => $cells) {
            $first = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cells[0] ?? ''))));
            if ($lineNumber === 1 && $first === 'nhom') {
                continue;
            }
            if (count(array_filter($cells, fn ($cell) => trim((string) $cell) !== '')) === 0) {
                continue;
            }
            $code = strtoupper(trim((string) ($cells[1] ?? '')));
            $email = strtolower(trim((string) ($cells[2] ?? '')));
            $type = self::TYPES[$first] ?? null;
            if ($type === null) {
                $problems[] = "Dòng {$lineNumber}: nhóm phải là sv hoặc gv.";
                continue;
            }
            if (preg_match(self::CODE_PATTERNS[$type], $code) !== 1) {
                $problems[] = "Dòng {$lineNumber}: mã {$code} không đúng mẫu của nhóm {$first}.";
                continue;
            }
            if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $problems[] = "Dòng {$lineNumber}: email không hợp lệ.";
                continue;
            }
            $rows[] = ['line' => $lineNumber, 'type' => $type, 'code' => $code, 'email' => $email];
        }

        foreach (['code' => 'mã', 'email' => 'email'] as $field => $label) {
            $seen = [];
            foreach ($rows as $row) {
                if (isset($seen[$row[$field]])) {
                    $problems[] = "Dòng {$row['line']}: trùng {$label} với dòng {$seen[$row[$field]]}.";
                } else {
                    $seen[$row[$field]] = $row['line'];
                }
            }
        }

        return [$rows, $problems];
    }

    public static function pending(array $rows): array
    {
        $newRows = [];
        $problems = [];
        foreach ($rows as $row) {
            $byCode = DB::table('registration_invitations')->where('school_code', $row['code'])->first();
            $byEmail = DB::table('registration_invitations')->where('email', $row['email'])->first();
            if ($byCode || $byEmail) {
                if ($byCode && $byEmail && (int) $byCode->id === (int) $byEmail->id && $byCode->account_type === $row['type']) {
                    continue;
                }
                $problems[] = "Dòng {$row['line']}: mã hoặc email đã được cấp với thông tin khác.";
                continue;
            }
            if (DB::table('users')->where('email', $row['email'])->orWhere('login', $row['email'])->exists()) {
                $problems[] = "Dòng {$row['line']}: email đã thuộc một tài khoản hiện có.";
                continue;
            }
            $newRows[] = $row;
        }

        return [$newRows, $problems];
    }

    public static function insert(array $newRows, ?int $actorId = null, string $source = 'cli'): void
    {
        DB::transaction(function () use ($newRows, $actorId, $source) {
            foreach ($newRows as $row) {
                $id = DB::table('registration_invitations')->insertGetId([
                    'school_code' => $row['code'],
                    'email' => $row['email'],
                    'account_type' => $row['type'],
                ]);
                if ($actorId !== null) {
                    DB::table('activity_logs')->insert([
                        'actor_id' => $actorId,
                        'subject_type' => 'registration_invitation',
                        'subject_id' => $id,
                        'action' => 'registration_issue',
                        'details_json' => json_encode(['email' => $row['email'], 'school_code' => $row['code'], 'account_type' => $row['type'], 'source' => $source], JSON_UNESCAPED_UNICODE),
                        'happened_at' => now('UTC'),
                    ]);
                }
            }
        });
    }
}
