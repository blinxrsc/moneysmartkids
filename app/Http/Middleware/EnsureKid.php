<?php

namespace App\Http\Middleware;

use App\Models\Child;
use Closure;
use Illuminate\Http\Request;

/** Kids sign in with their access code; the parent's subscription must be active. */
class EnsureKid
{
    public function handle(Request $request, Closure $next)
    {
        $child = Child::with('parent')->find($request->session()->get('child_id'));
        if (! $child) {
            return redirect()->route('login', ['as' => 'kid']);
        }
        if (! $child->parent->activeSubscription()) {
            $request->session()->forget('child_id');

            return redirect()->route('login', ['as' => 'kid'])->withErrors(['code' => 'Your family\'s subscription has ended. Ask your parent to renew it!']);
        }
        $request->attributes->set('child', $child);

        return $next($request);
    }
}
