<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Usage: ->middleware('role:admin') or 'role:admin,licensee'. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role, $roles, true)) {
            return $user ? redirect()->route($user->homeRoute()) : redirect()->route('login');
        }

        return $next($request);
    }
}
