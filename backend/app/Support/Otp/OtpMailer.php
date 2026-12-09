<?php

namespace App\Support\Otp;

use App\Mail\OtpCodeMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class OtpMailer
{
    private static array $dispatchedTokens = [];

    public static function dispatchAfterResponse(string $email, string $code, string $purpose): void
    {
        $token = bin2hex(random_bytes(8));
        dispatch(static function () use ($token, $email, $code, $purpose): void {
            if (isset(self::$dispatchedTokens[$token])) {
                return;
            }
            if (count(self::$dispatchedTokens) >= 100) {
                array_shift(self::$dispatchedTokens);
            }
            self::$dispatchedTokens[$token] = true;
            self::send($email, $code, $purpose);
        })->afterResponse();
    }

    public static function send(string $email, string $code, string $purpose): void
    {
        $normalized = strtolower(trim($email));
        $sandboxEnabled = (bool) config('otp.sandbox_enabled', false);
        $pattern = (string) config('otp.sandbox_pattern', '/^dh(sv|gv)\d+@gmail\.com$/');

        if ($sandboxEnabled && $pattern !== '' && @preg_match($pattern, $normalized) === 1) {
            $now = CarbonImmutable::now('UTC');
            $retentionMinutes = (int) config('otp.ticket_minutes', 10);

            DB::table('otp_sandbox_messages')
                ->where('created_at', '<', $now->subMinutes($retentionMinutes)->format('Y-m-d H:i:s'))
                ->delete();

            DB::table('otp_sandbox_messages')->insert([
                'email' => $normalized,
                'purpose' => $purpose,
                'code' => $code,
                'created_at' => $now->format('Y-m-d H:i:s'),
            ]);

            return;
        }

        Mail::to($normalized)->send(new OtpCodeMail($code, $purpose));
    }
}
