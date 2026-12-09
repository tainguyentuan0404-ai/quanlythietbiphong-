<?php

namespace App\Support\Otp;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OtpService
{
    private const VALID_PURPOSES = ['register', 'password_reset', 'password_change'];

    public function issue(string $email, string $purpose): ?string
    {
        $normalized = $this->normalizeEmail($email);
        $this->assertPurpose($purpose);
        $now = CarbonImmutable::now('UTC');
        $nowStr = $now->format('Y-m-d H:i:s');
        $hourAgoStr = $now->subHour()->format('Y-m-d H:i:s');
        $resendSeconds = (int) config('otp.resend_seconds', 60);
        $hourlyCap = (int) config('otp.hourly_cap', 5);
        $ttlMinutes = (int) config('otp.ttl_minutes', 5);

        return DB::transaction(function () use (
            $normalized,
            $purpose,
            $now,
            $nowStr,
            $hourAgoStr,
            $resendSeconds,
            $hourlyCap,
            $ttlMinutes
        ): ?string {
            $latest = DB::table('email_otps')
                ->where('email', $normalized)
                ->where('purpose', $purpose)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($latest !== null) {
                $resendReadyAt = CarbonImmutable::parse($latest->created_at, 'UTC')->addSeconds($resendSeconds);
                if ($resendReadyAt->greaterThan($now)) {
                    return null;
                }
            }

            $hourlyCount = DB::table('email_otps')
                ->where('email', $normalized)
                ->where('purpose', $purpose)
                ->where('created_at', '>=', $hourAgoStr)
                ->lockForUpdate()
                ->count();

            if ($hourlyCount >= $hourlyCap) {
                return null;
            }

            DB::table('email_otps')
                ->where('email', $normalized)
                ->where('purpose', $purpose)
                ->whereNull('used_at')
                ->whereNull('verified_at')
                ->update(['used_at' => $nowStr]);

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            DB::table('email_otps')->insert([
                'email' => $normalized,
                'purpose' => $purpose,
                'code_hash' => $this->hashCode($code),
                'expires_at' => $now->addMinutes($ttlMinutes)->format('Y-m-d H:i:s'),
                'attempts' => 0,
                'verified_at' => null,
                'used_at' => null,
                'created_at' => $nowStr,
            ]);

            return $code;
        });
    }

    public function verify(string $email, string $purpose, string $code): ?int
    {
        $normalized = $this->normalizeEmail($email);
        $this->assertPurpose($purpose);
        $now = CarbonImmutable::now('UTC');
        $nowStr = $now->format('Y-m-d H:i:s');
        $maxAttempts = (int) config('otp.max_attempts', 5);

        $candidate = DB::table('email_otps')
            ->where('email', $normalized)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->whereNull('verified_at')
            ->where('expires_at', '>=', $nowStr)
            ->where('attempts', '<', $maxAttempts)
            ->orderByDesc('id')
            ->first();

        if ($candidate === null) {
            return null;
        }

        $this->incrementAttempts((int) $candidate->id);

        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }

        if (!hash_equals($candidate->code_hash, $this->hashCode($code))) {
            return null;
        }

        return DB::transaction(function () use ($candidate, $now, $nowStr, $maxAttempts): ?int {
            $locked = DB::table('email_otps')
                ->where('id', $candidate->id)
                ->lockForUpdate()
                ->first();

            if (
                $locked === null ||
                $locked->used_at !== null ||
                $locked->verified_at !== null ||
                (int) $locked->attempts > $maxAttempts ||
                CarbonImmutable::parse($locked->expires_at, 'UTC')->lessThan($now)
            ) {
                return null;
            }

            DB::table('email_otps')
                ->where('id', $locked->id)
                ->update(['verified_at' => $nowStr]);

            return (int) $locked->id;
        });
    }

    public function consume(int $ticketId, string $email, string $purpose): bool
    {
        $normalized = $this->normalizeEmail($email);
        $this->assertPurpose($purpose);
        $now = CarbonImmutable::now('UTC');
        $nowStr = $now->format('Y-m-d H:i:s');
        $ticketMinutes = (int) config('otp.ticket_minutes', 10);

        return DB::transaction(function () use ($ticketId, $normalized, $purpose, $now, $nowStr, $ticketMinutes): bool {
            $row = DB::table('email_otps')
                ->where('id', $ticketId)
                ->where('email', $normalized)
                ->where('purpose', $purpose)
                ->lockForUpdate()
                ->first();

            if ($row === null || $row->verified_at === null || $row->used_at !== null) {
                return false;
            }

            $verifiedAt = CarbonImmutable::parse($row->verified_at, 'UTC');
            if ($verifiedAt->addMinutes($ticketMinutes)->lessThan($now)) {
                return false;
            }

            $affected = DB::table('email_otps')
                ->where('id', $ticketId)
                ->whereNull('used_at')
                ->update(['used_at' => $nowStr]);

            return $affected === 1;
        });
    }

    public function nextResendAt(string $email, string $purpose): ?CarbonInterface
    {
        $normalized = $this->normalizeEmail($email);
        $this->assertPurpose($purpose);
        $resendSeconds = (int) config('otp.resend_seconds', 60);

        $createdAt = DB::table('email_otps')
            ->where('email', $normalized)
            ->where('purpose', $purpose)
            ->orderByDesc('id')
            ->value('created_at');

        if ($createdAt === null) {
            return null;
        }

        return CarbonImmutable::parse($createdAt, 'UTC')->addSeconds($resendSeconds);
    }

    private function incrementAttempts(int $otpId): void
    {
        if (DB::transactionLevel() > 0) {
            $defaultConn = DB::getDefaultConnection();
            config(['database.connections.otp_attempts' => config("database.connections.{$defaultConn}")]);
            DB::purge('otp_attempts');
            $attemptsConn = DB::connection('otp_attempts');
            $visible = $attemptsConn->table('email_otps')
                ->where('id', $otpId)
                ->whereNull('verified_at')
                ->whereNull('used_at')
                ->exists();
            if ($visible) {
                $attemptsConn->update(
                    'UPDATE email_otps SET attempts = attempts + 1 WHERE id = ? AND verified_at IS NULL AND used_at IS NULL',
                    [$otpId]
                );
                return;
            }
        }

        DB::update(
            'UPDATE email_otps SET attempts = attempts + 1 WHERE id = ? AND verified_at IS NULL AND used_at IS NULL',
            [$otpId]
        );
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private function assertPurpose(string $purpose): void
    {
        if (!in_array($purpose, self::VALID_PURPOSES, true)) {
            throw new InvalidArgumentException('Invalid OTP purpose.');
        }
    }
}
