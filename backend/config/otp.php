<?php

return [
    'required' => filter_var(env('OTP_REQUIRED', true), FILTER_VALIDATE_BOOLEAN),
    'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
    'resend_seconds' => (int) env('OTP_RESEND_SECONDS', 60),
    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
    'ticket_minutes' => (int) env('OTP_TICKET_MINUTES', 10),
    'hourly_cap' => (int) env('OTP_HOURLY_CAP', 5),
    'sandbox_enabled' => filter_var(env('OTP_SANDBOX_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'sandbox_pattern' => (string) env('OTP_SANDBOX_PATTERN', '/^dh(sv|gv)\d+@gmail\.com$/'),
    'push_url' => (string) env('OTP_PUSH_URL', ''),
    'push_token' => (string) env('OTP_PUSH_TOKEN', ''),
];
