<?php

namespace App\Support\Otp;

use App\Mail\OtpCodeMail;
use App\Support\MailQueue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

class OtpMailer
{
    public static function dispatchAfterResponse(string $email, string $code, string $purpose): void
    {
        MailQueue::push('otp', [$email, $code, $purpose], (int) config('otp.ttl_minutes'));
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

            $pushUrl = (string) config('otp.push_url', '');
            if ($pushUrl !== '') {
                try {
                    Http::timeout(3)->withToken((string) config('otp.push_token', ''))
                        ->post($pushUrl, ['email' => $normalized, 'purpose' => $purpose, 'code' => $code])
                        ->throw();
                } catch (Throwable $e) {
                    report($e);
                }
            }

            return;
        }

        Mail::to($normalized)->send(new OtpCodeMail($code, $purpose));
    }
}
