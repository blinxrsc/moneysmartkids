<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Parent plan & billing (URS FR-003 subscribe per child, FR-005, FR-006, FR-008). */
class BillingController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $children = $user->children()->with(['subscription.plan', 'subscription.paymentMethod', 'centre:id,name'])->orderBy('id')->get();
        $family = $user->activeSubscription()?->load('plan');

        return Inertia::render('Parent/Billing', [
            'plans' => Plan::where('is_active', true)->orderBy('sort')->get(['id', 'slug', 'name', 'tagline', 'price_cents', 'interval', 'trial_days', 'features']),
            'children' => $children->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'avatar' => $c->avatar, 'centre' => $c->centre?->name,
                'subscription' => $c->subscription?->toUi(),
                'family_plan' => ! $c->subscription?->grantsAccess() && $family ? $family->toUi() : null,
                'trial_used' => (bool) $c->subscription,
            ]),
            'cards' => $user->paymentMethods()->latest()->get()->map->toUi(),
            'payments' => $user->payments()->whereNull('payable_type')->whereIn('status', ['paid', 'failed'])->latest()->limit(20)->get()->map->toUi(),
            'graceDays' => Subscription::graceDays(),
        ]);
    }

    public function checkout(Request $request, SubscriptionService $subs)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:10',
            'items.*.child_id' => 'required|integer|distinct',
            'items.*.plan_id' => 'required|integer',
        ]);
        $selection = collect($data['items'])->mapWithKeys(fn ($i) => [(int) $i['child_id'] => (int) $i['plan_id']])->all();

        return Inertia::location($subs->checkout($request->user(), $selection));
    }

    public function cancel(Request $request, Subscription $subscription, SubscriptionService $subs)
    {
        $this->own($request, $subscription);
        $subs->cancel($subscription);
        $name = $subscription->child?->name;

        return back()->with('success', "Auto-renewal is off for {$name}. Learning continues until the end of the paid period.");
    }

    public function resume(Request $request, Subscription $subscription, SubscriptionService $subs)
    {
        $this->own($request, $subscription);
        abort_if(in_array($subscription->effectiveStatus(), ['expired', 'trialing']), 422, 'This plan has ended. Please pay for a new period.');
        $cardId = $request->validate(['payment_method_id' => 'nullable|integer'])['payment_method_id'] ?? null;
        $card = $cardId ? $request->user()->paymentMethods()->findOrFail($cardId) : null;
        $subs->resume($subscription, $card);

        return back()->with('success', $subscription->fresh()->auto_renew ? 'Auto-renewal is on.' : 'Your plan will continue. Pay before it ends to keep access.');
    }

    public function removeCard(Request $request, int $card)
    {
        $method = $request->user()->paymentMethods()->findOrFail($card);
        DB::transaction(function () use ($method) {
            Subscription::where('payment_method_id', $method->id)->update(['payment_method_id' => null, 'auto_renew' => false]);
            $method->delete();
        });

        return back()->with('success', 'Card removed. Plans that used it will not renew automatically.');
    }

    private function own(Request $request, Subscription $subscription): void
    {
        abort_unless($subscription->user_id === $request->user()->id && $subscription->child_id, 404);
    }
}
