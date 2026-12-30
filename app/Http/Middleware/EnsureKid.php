<?php

namespace App\Http\Middleware;

use App\Models\Child;
use Closure;
use Illuminate\Http\Request;

/** Kids sign in with their access code; their own plan (or an older family plan) must be active. */
class EnsureKid
{
    public function handle(Request $request, Closure $next)
    {
        $child = Child::with('parent')->find($request->session()->get('child_id'));
        if (! $child) {
            return redirect()->route('login', ['as' => 'kid']);
        }
        if (! $child->hasAccess()) {
            $request->session()->forget('child_id');

            return redirect()->route('login', ['as' => 'kid'])->withErrors(['code' => 'Your learning plan isn\'t active right now. Ask your parent to check it!']);
        }
        $request->attributes->set('child', $child);

        return $next($request);
    }
}
