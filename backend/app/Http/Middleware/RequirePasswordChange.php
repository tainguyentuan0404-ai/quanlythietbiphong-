<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequirePasswordChange
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()->must_change_password && !$request->routeIs('password.force', 'account.password')) {
            return redirect()->route('password.force');
        }

        return $next($request);
    }
}
