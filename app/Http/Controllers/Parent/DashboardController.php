<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Chore;
use App\Models\ModuleProgress;
use App\Models\Plan;
use App\Models\Redemption;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $children = $user->children()->orderBy('id')->get();
        $ids = $children->pluck('id');
        $sub = $user->subscription?->load('plan');

        Redemption::whereIn('child_id', $ids)->where('status', 'cooling_off')->where('cooling_ends_at', '<=', now())->update(['status' => 'awaiting_parent']);

        return Inertia::render('Parent/Dashboard', [
            'subscription' => $sub ? [
                'plan' => $sub->plan->name,
                'status' => $sub->effectiveStatus(),
                'ends_at' => $sub->endsAt()?->toIso8601String(),
                'max_children' => $sub->plan->max_children,
            ] : null,
            'children' => $children->map->summary(),
            'centres' => \App\Models\Centre::openForRegistration()->orderBy('name')->get(['id', 'name', 'city', 'state']),
            'defaultCentre' => $user->centre_id,
            'missions' => ModuleProgress::with(['child:id,name,avatar', 'module:id,title,emoji,mission'])
                ->whereIn('child_id', $ids)->where('mission_status', 'submitted')->latest('updated_at')->get()
                ->map(fn ($p) => ['id' => $p->id, 'child' => $p->child, 'module' => $p->module, 'note' => $p->mission_note]),
            'chores' => Chore::with('child:id,name,avatar')->whereIn('child_id', $ids)->where('status', 'done')->get(),
            'redemptions' => Redemption::with('child')->whereIn('child_id', $ids)->whereIn('status', ['cooling_off', 'awaiting_parent'])
                ->oldest()->get()->map->toArrayForUi(),
            'activity' => Activity::with('child:id,name,avatar')->whereIn('child_id', $ids)->latest()->limit(12)->get()
                ->map(fn ($a) => ['emoji' => $a->emoji, 'message' => $a->message, 'at' => $a->created_at->toIso8601String()]),
        ]);
    }

    public function billing(Request $request)
    {
        $user = $request->user();
        $sub = $user->subscription?->load('plan');

        return Inertia::render('Parent/Billing', [
            'plans' => Plan::where('is_active', true)->orderBy('sort')->get(),
            'subscription' => $sub ? ['plan_id' => $sub->plan_id, 'plan' => $sub->plan->name, 'status' => $sub->effectiveStatus(), 'ends_at' => $sub->endsAt()?->toIso8601String()] : null,
            'trialUsed' => $user->subscriptions()->exists(),
            'payments' => $user->hasMany(\App\Models\Payment::class)->where('status', 'paid')->latest()->limit(10)->get(['id', 'amount_cents', 'gateway_reference', 'paid_at']),
        ]);
    }

    public function checkout(Request $request, SubscriptionService $subs)
    {
        $plan = Plan::where('is_active', true)->findOrFail($request->validate(['plan_id' => 'required|integer'])['plan_id']);

        return Inertia::location($subs->checkout($request->user(), $plan));
    }

    public function cancel(Request $request, SubscriptionService $subs)
    {
        $subs->cancel($request->user());

        return back()->with('success', 'Your subscription is cancelled. Access continues until the end of the paid period.');
    }
}
