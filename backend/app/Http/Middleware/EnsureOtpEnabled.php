<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOtpEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('otp.required', true)) {
            abort(404);
        }

        return $next($request);
    }
}
