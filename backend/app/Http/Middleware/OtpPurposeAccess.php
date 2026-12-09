<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OtpPurposeAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->route('purpose') === 'password') {
            return app(Authenticate::class)->handle(
                $request,
                fn (Request $authed) => app(ActiveAccount::class)->handle($authed, $next)
            );
        }

        return app(RedirectIfAuthenticated::class)->handle($request, $next);
    }
}
