<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Child;
use App\Models\Chore;
use App\Models\GoalLock;
use App\Models\GoldPrice;
use App\Models\LearningModule;
use App\Models\ModuleProgress;
use App\Models\PointTransaction;
use App\Models\Redemption;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All Bonus Point movements go through here. Every movement is a ledger row,
 * and every multi-step change runs in a transaction with the child row locked.
 */
class PointsService
{
    // ------------------------------------------------------------------ basics

    public function credit(Child $child, string $bucket, int $amount, string $type, string $description, ?Model $source = null): void
    {
        if ($amount === 0) {
            return;
        }
        PointTransaction::create([
            'child_id' => $child->id,
            'bucket' => $bucket,
            'amount' => $amount,
            'type' => $type,
            'description' => $description,
            'source_type' => $source ? $source->getMorphClass() : null,
            'source_id' => $source?->getKey(),
        ]);
    }

    private function move(Child $child, string $from, string $to, int $amount, string $type, string $description, ?Model $source = null): void
    {
        $this->credit($child, $from, -$amount, $type, $description, $source);
        $this->credit($child, $to, $amount, $type, $description, $source);
    }

    private function locked(Child $child): Child
    {
        return Child::whereKey($child->id)->lockForUpdate()->firstOrFail();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function log(Child $child, string $emoji, string $message): void
    {
        Activity::create(['child_id' => $child->id, 'emoji' => $emoji, 'message' => $message]);
    }

    // ---------------------------------------------------------------- learning

    /** Call on every learning action: keeps the daily streak and pays the 7-day streak bonus. */
    public function touchStreak(Child $child): void
    {
        DB::transaction(function () use ($child) {
            $child = $this->locked($child);
            $today = today();
            if ($child->last_active_on?->isSameDay($today)) {
                return;
            }
            $streak = $child->last_active_on?->isSameDay($today->copy()->subDay()) ? $child->streak_days + 1 : 1;
            $child->update(['streak_days' => $streak, 'last_active_on' => $today]);
            if ($streak % 7 === 0) {
                $points = Setting::get('streak_points');
                $this->credit($child, 'pocket', $points, 'streak', "{$streak}-day learning streak");
                $this->log($child, '🔥', "{$child->name} reached a {$streak}-day streak (+{$points} BP)");
            }
        });
    }

    /** Completes the module once lesson, game and quiz are all done, then pays the reward once. */
    public function completeIfReady(ModuleProgress $progress): bool
    {
        return DB::transaction(function () use ($progress) {
            $progress = ModuleProgress::whereKey($progress->id)->lockForUpdate()->firstOrFail();
            if ($progress->completed_at || ! $progress->lesson_done_at || ! $progress->game_done_at || $progress->quiz_score === null) {
                return false;
            }
            $module = $progress->module;
            $child = $this->locked($progress->child);

            $progress->update(['completed_at' => now(), 'module_version_id' => $module->published_version_id]);   // FR-012: the version the child finished
            $this->credit($child, 'pocket', $module->bonus_points, 'module', "Completed Module {$module->number}: {$module->title}", $module);
            $earned = $module->bonus_points;
            if ($progress->perfect_first_try) {
                $bonus = intdiv($module->bonus_points * Setting::get('perfect_quiz_bonus_percent'), 100);
                $this->credit($child, 'pocket', $bonus, 'perfect_quiz', "Perfect quiz on first try: {$module->title}", $module);
                $earned += $bonus;
            }
            $child->increment('xp', $earned);
            $this->log($child, $module->emoji, "{$child->name} completed {$module->title} (+{$earned} BP)");

            $this->payTierBonusIfDone($child, $module->tier);

            return true;
        });
    }

    private function payTierBonusIfDone(Child $child, string $tier): void
    {
        $ids = LearningModule::where('tier', $tier)->where('is_published', true)->pluck('id');
        $done = ModuleProgress::where('child_id', $child->id)->whereIn('learning_module_id', $ids)->whereNotNull('completed_at')->count();
        $alreadyPaid = PointTransaction::where('child_id', $child->id)->where('type', 'tier')->where('description', 'like', "%[{$tier}]%")->exists();
        if ($ids->count() > 0 && $done === $ids->count() && ! $alreadyPaid) {
            $points = Setting::get('tier_bonus_points');
            $name = LearningModule::TIERS[$tier]['name'];
            $this->credit($child, 'pocket', $points, 'tier', "Finished the {$name} tier [{$tier}]");
            $child->increment('xp', $points);
            $this->log($child, '🏆', "{$child->name} finished the whole {$name} tier! (+{$points} BP)");
        }
    }

    public function confirmMission(ModuleProgress $progress, bool $approve): void
    {
        DB::transaction(function () use ($progress, $approve) {
            $progress = ModuleProgress::whereKey($progress->id)->lockForUpdate()->firstOrFail();
            if ($progress->mission_status !== 'submitted') {
                $this->fail('mission', 'This mission is not waiting for confirmation.');
            }
            $child = $this->locked($progress->child);
            if (! $approve) {
                $progress->update(['mission_status' => 'rejected']);

                return;
            }
            $progress->update(['mission_status' => 'confirmed']);
            $points = Setting::get('mission_points');
            $this->credit($child, 'pocket', $points, 'mission', "Home mission: {$progress->module->title}", $progress->module);
            $this->log($child, '🏠', "{$child->name}'s home mission was confirmed (+{$points} BP)");
        });
    }

    public function confirmChore(Chore $chore): int
    {
        return DB::transaction(function () use ($chore) {
            $chore = Chore::whereKey($chore->id)->lockForUpdate()->firstOrFail();
            if ($chore->status !== 'done') {
                $this->fail('chore', 'This chore is not marked as done yet.');
            }
            $child = $this->locked($chore->child);
            $thisWeek = (int) PointTransaction::where('child_id', $child->id)->where('type', 'chore')
                ->where('created_at', '>=', now()->startOfWeek())->sum('amount');
            $points = max(0, min($chore->bonus_points, Setting::get('chore_weekly_cap') - $thisWeek));
            $chore->update(['status' => 'confirmed', 'confirmed_at' => now()]);
            $this->credit($child, 'pocket', $points, 'chore', "Chore: {$chore->title}", $chore);
            $this->log($child, '🧹', "{$child->name} finished a chore: {$chore->title} (+{$points} BP)");

            return $points;
        });
    }

    // ------------------------------------------------------------------ saving

    public function transfer(Child $child, string $from, string $to, int $amount): void
    {
        if (! in_array("$from>$to", ['pocket>vault', 'vault>pocket'])) {
            $this->fail('amount', 'Points can only move between Pocket and Vault.');
        }
        DB::transaction(function () use ($child, $from, $to, $amount) {
            $child = $this->locked($child);
            if ($amount < 1 || $amount > $child->balances()[$from]) {
                $this->fail('amount', "You don't have that many points in your ".ucfirst($from).'.');
            }
            $this->move($child, $from, $to, $amount, 'transfer', $to === 'vault' ? 'Saved into the Vault' : 'Took out of the Vault');
            if ($to === 'vault') {
                $this->log($child, '🏦', "{$child->name} saved {$amount} BP in the Vault");
            }
        });
    }

    public function spend(Child $child, int $amount, string $what): void
    {
        DB::transaction(function () use ($child, $amount, $what) {
            $child = $this->locked($child);
            if ($amount > $child->balances()['pocket']) {
                $this->fail('amount', 'Not enough points in your Pocket.');
            }
            $this->credit($child, 'pocket', -$amount, 'spend', "Bought {$what}");
        });
    }

    public function lockGoal(Child $child, string $goal, int $amount): GoalLock
    {
        return DB::transaction(function () use ($child, $goal, $amount) {
            $child = $this->locked($child);
            if ($amount < 1 || $amount > $child->balances()['vault']) {
                $this->fail('amount', 'You can only lock points that are in your Vault.');
            }
            $lock = GoalLock::create([
                'child_id' => $child->id,
                'goal' => $goal,
                'amount' => $amount,
                'unlocks_at' => now()->addWeeks(Setting::get('goal_lock_weeks')),
            ]);
            $this->move($child, 'vault', 'locked', $amount, 'lock', "Locked for goal: {$goal}", $lock);
            $this->log($child, '🔒', "{$child->name} locked {$amount} BP for \"{$goal}\"");

            return $lock;
        });
    }

    /** Unlocking early returns the points with no bonus. */
    public function breakLock(GoalLock $lock): void
    {
        DB::transaction(function () use ($lock) {
            $lock = GoalLock::whereKey($lock->id)->lockForUpdate()->firstOrFail();
            if ($lock->status !== 'locked') {
                $this->fail('lock', 'This goal is not locked any more.');
            }
            $child = $this->locked($lock->child);
            $lock->update(['status' => 'broken']);
            $this->move($child, 'locked', 'vault', $lock->amount, 'unlock', "Unlocked early: {$lock->goal}", $lock);
        });
    }

    /** Pays out every goal lock whose time is up: the points plus the bonus. */
    public function matureLocks(): int
    {
        $count = 0;
        GoalLock::where('status', 'locked')->where('unlocks_at', '<=', now())->each(function (GoalLock $lock) use (&$count) {
            DB::transaction(function () use ($lock, &$count) {
                $lock = GoalLock::whereKey($lock->id)->lockForUpdate()->firstOrFail();
                if ($lock->status !== 'locked') {
                    return;
                }
                $child = $this->locked($lock->child);
                $bonus = intdiv($lock->amount * Setting::get('goal_lock_bonus_percent'), 100);
                $lock->update(['status' => 'matured', 'bonus_paid' => $bonus]);
                $this->move($child, 'locked', 'vault', $lock->amount, 'unlock', "Goal reached: {$lock->goal}", $lock);
                $this->credit($child, 'vault', $bonus, 'lock_bonus', "Goal lock bonus: {$lock->goal}", $lock);
                $this->log($child, '🎯', "{$child->name} kept \"{$lock->goal}\" locked to the end (+{$bonus} BP)");
                $count++;
            });
        });

        return $count;
    }

    /** Weekly "interest" on the Vault, capped per child. Run once a week by the scheduler. */
    public function payWeeklyInterest(): int
    {
        $rate = Setting::get('vault_interest_percent');
        $cap = Setting::get('vault_interest_cap');
        $paid = 0;
        Child::query()->each(function (Child $child) use ($rate, $cap, &$paid) {
            DB::transaction(function () use ($child, $rate, $cap, &$paid) {
                $child = $this->locked($child);
                $alreadyThisWeek = PointTransaction::where('child_id', $child->id)->where('type', 'interest')
                    ->where('created_at', '>=', now()->startOfWeek())->exists();
                if ($alreadyThisWeek) {
                    return;
                }
                $interest = min($cap, intdiv($child->balances()['vault'] * $rate, 100));
                if ($interest > 0) {
                    $this->credit($child, 'vault', $interest, 'interest', "Vault interest ({$rate}% this week)");
                    $this->log($child, '🌱', "{$child->name}'s Vault grew by {$interest} BP");
                    $paid++;
                }
            });
        });

        return $paid;
    }

    // ------------------------------------------------------------- redemption

    public function requestRedemption(Child $child, string $type, int $points, ?string $choice): Redemption
    {
        if (! array_key_exists($type, Redemption::TYPES)) {
            $this->fail('reward_type', 'Pick a reward.');
        }

        return DB::transaction(function () use ($child, $type, $points, $choice) {
            $child = $this->locked($child);
            $vault = $child->balances()['vault'];
            $threshold = Setting::get('redemption_threshold');
            if ($vault < $threshold) {
                $this->fail('points', "Save at least {$threshold} BP in your Vault to unlock rewards.");
            }
            $min = Setting::get("min_{$type}");
            if ($points < $min) {
                $this->fail('points', "This reward needs at least {$min} BP.");
            }
            if ($points > $vault) {
                $this->fail('points', 'You can only redeem points that are in your Vault.');
            }
            if ($type === 'gold' && ! GoldPrice::latestPrice()) {
                $this->fail('reward_type', 'Gold is not available yet. Please try another reward.');
            }
            $redemption = Redemption::create([
                'child_id' => $child->id,
                'reward_type' => $type,
                'points' => $points,
                'rm_value' => round($points / Setting::get('points_per_rm'), 2),
                'choice' => $choice,
                'status' => 'cooling_off',
                'cooling_ends_at' => now()->addDays(Setting::get('cooling_off_days')),
            ]);
            $this->move($child, 'vault', 'held', $points, 'hold', 'Waiting for reward: '.Redemption::TYPES[$type]['label'], $redemption);
            $this->log($child, '🎁', "{$child->name} asked to redeem {$points} BP for ".Redemption::TYPES[$type]['label']);

            return $redemption;
        });
    }

    /** The child changes their mind during cooling-off: points go back plus a "kept saving" bonus. */
    public function cancelRedemption(Redemption $redemption): int
    {
        return DB::transaction(function () use ($redemption) {
            $redemption = Redemption::whereKey($redemption->id)->lockForUpdate()->firstOrFail()->refreshStatus();
            if (! in_array($redemption->status, ['cooling_off', 'awaiting_parent'])) {
                $this->fail('redemption', 'This request can no longer be cancelled.');
            }
            $child = $this->locked($redemption->child);
            $bonus = intdiv($redemption->points * Setting::get('cancel_bonus_percent'), 100);
            $redemption->update(['status' => 'cancelled']);
            $this->move($child, 'held', 'vault', $redemption->points, 'refund', 'Cancelled reward, points back in Vault', $redemption);
            $this->credit($child, 'vault', $bonus, 'cancel_bonus', 'Bonus for choosing to keep saving', $redemption);
            $this->log($child, '💪', "{$child->name} chose to keep saving (+{$bonus} BP)");

            return $bonus;
        });
    }

    public function approveRedemption(Redemption $redemption, ?string $payoutDetails): void
    {
        DB::transaction(function () use ($redemption, $payoutDetails) {
            $redemption = Redemption::whereKey($redemption->id)->lockForUpdate()->firstOrFail()->refreshStatus();
            if ($redemption->status !== 'awaiting_parent') {
                $this->fail('redemption', $redemption->status === 'cooling_off'
                    ? 'The cooling-off period has not finished yet.'
                    : 'This request is not waiting for approval.');
            }
            $child = $this->locked($redemption->child);
            $update = ['status' => 'approved', 'approved_at' => now(), 'payout_details' => $payoutDetails];
            if ($redemption->reward_type === 'gold') {
                $price = GoldPrice::latestPrice();
                if (! $price) {
                    $this->fail('redemption', 'No gold price is set. Ask the program admin.');
                }
                // The conversion is fixed at the moment of approval.
                $update['gold_rm_per_gram'] = $price;
                $update['gold_grams'] = round($redemption->rm_value / $price, 4);
            }
            $redemption->update($update);
            $this->credit($child, 'held', -$redemption->points, 'redeemed', 'Reward approved: '.Redemption::TYPES[$redemption->reward_type]['label'], $redemption);
            $this->log($child, '✅', "Parent approved {$child->name}'s reward (RM".number_format($redemption->rm_value, 2).')');
        });
    }

    public function declineRedemption(Redemption $redemption, ?string $note): void
    {
        DB::transaction(function () use ($redemption, $note) {
            $redemption = Redemption::whereKey($redemption->id)->lockForUpdate()->firstOrFail()->refreshStatus();
            if (! in_array($redemption->status, ['cooling_off', 'awaiting_parent'])) {
                $this->fail('redemption', 'This request is not waiting for approval.');
            }
            $child = $this->locked($redemption->child);
            $redemption->update(['status' => 'declined', 'note' => $note]);
            $this->move($child, 'held', 'vault', $redemption->points, 'refund', 'Reward declined, points back in Vault', $redemption);
        });
    }

    public function fulfilRedemption(Redemption $redemption, string $reference): void
    {
        DB::transaction(function () use ($redemption, $reference) {
            $redemption = Redemption::whereKey($redemption->id)->lockForUpdate()->firstOrFail();
            if ($redemption->status !== 'approved') {
                $this->fail('redemption', 'Only approved requests can be paid out.');
            }
            $redemption->update(['status' => 'fulfilled', 'fulfilled_at' => now(), 'payout_reference' => $reference]);
            $this->log($redemption->child, '🎉', "{$redemption->child->name}'s reward has been delivered!");
        });
    }
}
