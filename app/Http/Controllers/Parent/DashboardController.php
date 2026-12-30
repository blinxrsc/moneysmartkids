<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Chore;
use App\Models\ModuleProgress;
use App\Models\Redemption;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $children = $user->children()->with(['subscription.plan', 'subscription.paymentMethod', 'centre', 'cohort'])->orderBy('id')->get();
        $ids = $children->pluck('id');
        $family = $user->activeSubscription()?->load('plan');

        Redemption::whereIn('child_id', $ids)->where('status', 'cooling_off')->where('cooling_ends_at', '<=', now())->update(['status' => 'awaiting_parent']);

        return Inertia::render('Parent/Dashboard', [
            'familyPlan' => $family?->toUi(),
            'children' => $children->map->summary(),
            'centres' => \App\Models\Centre::openForRegistration()->orderBy('name')->get(['id', 'name', 'city', 'state']),
            'defaultCentre' => $user->centre_id,
            // URS FR-019: upcoming live classes, with the Meet link for children who have a place.
            'liveClasses' => app(\App\Services\LiveSessionService::class)->forChildren($children->pluck('id')),
            // URS FR-016: home actions waiting for the parent to check.
            'homeActions' => $children->flatMap(fn ($c) => app(\App\Services\HomeActionService::class)->sync($c))
                ->where('status', 'submitted')->each->load('child')->values()->map->toUi(true),
            'chores' => Chore::with('child:id,name,avatar')->whereIn('child_id', $ids)->where('status', 'done')->get(),
            'redemptions' => Redemption::with('child')->whereIn('child_id', $ids)->whereIn('status', ['cooling_off', 'awaiting_parent'])
                ->oldest()->get()->map->toArrayForUi(),
            'activity' => Activity::with('child:id,name,avatar')->whereIn('child_id', $ids)->latest()->limit(12)->get()
                ->map(fn ($a) => ['emoji' => $a->emoji, 'message' => $a->message, 'at' => $a->created_at->toIso8601String()]),
        ]);
    }
}
