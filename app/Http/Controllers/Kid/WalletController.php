<?php

namespace App\Http\Controllers\Kid;

use App\Http\Controllers\Controller;
use App\Models\Child;
use App\Models\GoalLock;
use App\Models\GoldPrice;
use App\Models\Redemption;
use App\Models\Setting;
use App\Services\PointsService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WalletController extends Controller
{
    private function child(Request $request): Child
    {
        return $request->attributes->get('child');
    }

    public function show(Request $request)
    {
        $child = $this->child($request);
        $price = GoldPrice::latestPrice();
        $b = $child->balances();

        return Inertia::render('Kid/Wallet', [
            'balances' => $b,
            'pointsPerRm' => Setting::get('points_per_rm'),
            'interest' => ['percent' => Setting::get('vault_interest_percent'), 'cap' => Setting::get('vault_interest_cap')],
            'lock' => ['weeks' => Setting::get('goal_lock_weeks'), 'bonus' => Setting::get('goal_lock_bonus_percent')],
            'gold' => $child->age >= 11 && $price ? [
                'rm_per_gram' => $price,
                'grams' => round(($b['vault'] + $b['locked']) / Setting::get('points_per_rm') / $price, 4),
            ] : null,
            'locks' => $child->goalLocks()->latest()->get()->map(fn (GoalLock $l) => [
                'id' => $l->id, 'goal' => $l->goal, 'amount' => $l->amount, 'status' => $l->status, 'bonus_paid' => $l->bonus_paid,
                'unlocks_at' => $l->unlocks_at->toIso8601String(), 'created_at' => $l->created_at->toIso8601String(),
            ]),
            'transactions' => $child->transactions()->latest()->limit(20)->get(['bucket', 'amount', 'type', 'description', 'created_at']),
            'avatars' => collect(Child::AVATARS)->map(fn ($price, $emoji) => [
                'emoji' => $emoji, 'price' => $price, 'owned' => $price === 0 || in_array($emoji, $child->owned_avatars ?? []),
            ])->values(),
        ]);
    }

    public function transfer(Request $request, PointsService $points)
    {
        $data = $request->validate(['from' => 'required|in:pocket,vault', 'to' => 'required|in:pocket,vault|different:from', 'amount' => 'required|integer|min:1']);
        $points->transfer($this->child($request), $data['from'], $data['to'], $data['amount']);

        return back()->with('success', $data['to'] === 'vault' ? 'Saved! Your Vault is growing 🌱' : 'Moved to your Pocket.')
            ->with('celebrate', $data['to'] === 'vault');
    }

    public function lock(Request $request, PointsService $points)
    {
        $data = $request->validate(['goal' => 'required|string|max:60', 'amount' => 'required|integer|min:1']);
        $points->lockGoal($this->child($request), $data['goal'], $data['amount']);

        return back()->with('success', 'Locked! Keep it locked to earn your bonus 🔒');
    }

    public function breakLock(Request $request, GoalLock $lock, PointsService $points)
    {
        abort_unless($lock->child_id === $this->child($request)->id, 404);
        $points->breakLock($lock);

        return back()->with('success', 'Unlocked early. No bonus this time.');
    }

    public function buyAvatar(Request $request, PointsService $points)
    {
        $child = $this->child($request);
        $emoji = $request->validate(['emoji' => 'required|string|in:'.implode(',', array_keys(Child::AVATARS))])['emoji'];
        $price = Child::AVATARS[$emoji];
        $owned = $child->owned_avatars ?? [];
        if ($price > 0 && ! in_array($emoji, $owned)) {
            $points->spend($child, $price, "avatar {$emoji}");
            $owned[] = $emoji;
        }
        $child->update(['avatar' => $emoji, 'owned_avatars' => $owned]);

        return back()->with('success', "Looking great, {$emoji}!");
    }

    public function rewards(Request $request)
    {
        $child = $this->child($request);
        $child->redemptions()->where('status', 'cooling_off')->where('cooling_ends_at', '<=', now())->update(['status' => 'awaiting_parent']);
        $mins = collect(Redemption::TYPES)->mapWithKeys(fn ($t, $k) => [$k => Setting::get("min_{$k}")]);

        return Inertia::render('Kid/Rewards', [
            'balances' => $child->balances(),
            'threshold' => Setting::get('redemption_threshold'),
            'pointsPerRm' => Setting::get('points_per_rm'),
            'coolingDays' => Setting::get('cooling_off_days'),
            'cancelBonus' => Setting::get('cancel_bonus_percent'),
            'types' => collect(Redemption::TYPES)->map(fn ($t, $k) => [...$t, 'key' => $k, 'min' => $mins[$k]])->values(),
            'goldPrice' => GoldPrice::latestPrice(),
            'charities' => ['Yayasan Food Bank Malaysia', 'National Cancer Society Malaysia', 'SPCA Selangor', 'MERCY Malaysia'],
            'vouchers' => ['Bookstore voucher', 'Stationery pack', 'Free Money Smart Kids class', 'Money Smart Kids merch'],
            'history' => $child->redemptions()->latest()->get()->map->toArrayForUi(),
        ]);
    }

    public function redeem(Request $request, PointsService $points)
    {
        $data = $request->validate([
            'reward_type' => 'required|in:'.implode(',', array_keys(Redemption::TYPES)),
            'points' => 'required|integer|min:1',
            'choice' => 'nullable|string|max:80',
        ]);
        $points->requestRedemption($this->child($request), $data['reward_type'], $data['points'], $data['choice'] ?? null);

        return back()->with('success', 'Request sent! Wait '.Setting::get('cooling_off_days').' days — you can still change your mind.');
    }

    public function cancel(Request $request, Redemption $redemption, PointsService $points)
    {
        abort_unless($redemption->child_id === $this->child($request)->id, 404);
        $bonus = $points->cancelRedemption($redemption);

        return back()->with('success', "You kept saving! +{$bonus} BP bonus 💪")->with('celebrate', true);
    }
}
