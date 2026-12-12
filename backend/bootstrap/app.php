<?php

use App\Http\Middleware\EnsureOtpEnabled;
use App\Http\Middleware\OtpPurposeAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '127.0.0.1');
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->homePath() ?? '/');
        $middleware->alias([
            'otp.enabled' => EnsureOtpEnabled::class,
            'otp.purpose' => OtpPurposeAccess::class,
        ]);
    })
    ->withExceptions()
    ->create();
