<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Parents must verify their email or phone before using the parent area (FR-003). */
class EnsureContactVerified
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && $user->role === \App\Models\User::PARENT && ! $user->hasVerifiedContact()) {
            return redirect()->route('verify.show');
        }

        return $next($request);
    }
}
