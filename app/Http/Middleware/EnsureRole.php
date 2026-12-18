<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role)
    {
        if (! $request->user() || $request->user()->role !== $role) {
            return $request->user()?->isAdmin() ? redirect()->route('admin.dashboard') : redirect()->route('parent.dashboard');
        }

        return $next($request);
    }
}
