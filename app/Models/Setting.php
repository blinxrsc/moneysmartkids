<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** Program-wide reward rules. Admins change these in Admin → Settings. */
    public const DEFAULTS = [
        'points_per_rm' => ['value' => 100, 'label' => 'Bonus Points per RM1'],
        'redemption_threshold' => ['value' => 1000, 'label' => 'Points saved before redemption opens'],
        'cooling_off_days' => ['value' => 7, 'label' => 'Cooling-off days before parent approval'],
        'vault_interest_percent' => ['value' => 1, 'label' => 'Weekly Vault interest (%)'],
        'vault_interest_cap' => ['value' => 50, 'label' => 'Max interest points per week'],
        'goal_lock_weeks' => ['value' => 4, 'label' => 'Goal lock length (weeks)'],
        'goal_lock_bonus_percent' => ['value' => 10, 'label' => 'Goal lock bonus (%)'],
        'cancel_bonus_percent' => ['value' => 5, 'label' => 'Bonus for cancelling a redemption (%)'],
        'perfect_quiz_bonus_percent' => ['value' => 20, 'label' => 'Perfect first-try quiz bonus (%)'],
        'mission_points' => ['value' => 50, 'label' => 'Points for a confirmed home mission'],
        'streak_points' => ['value' => 30, 'label' => 'Points for each 7-day streak'],
        'tier_bonus_points' => ['value' => 500, 'label' => 'Points for finishing a tier'],
        'chore_weekly_cap' => ['value' => 50, 'label' => 'Max chore points per week'],
        'min_cash' => ['value' => 1000, 'label' => 'Minimum points for cash'],
        'min_gold' => ['value' => 2000, 'label' => 'Minimum points for gold'],
        'min_voucher' => ['value' => 500, 'label' => 'Minimum points for vouchers'],
        'min_donate' => ['value' => 300, 'label' => 'Minimum points to donate'],
        // Subscriptions (URS FR-008)
        'grace_days' => ['value' => 7, 'label' => 'Grace period after a plan ends unpaid (days)', 'group' => 'billing'],
        'renewal_reminder_days' => ['value' => 7, 'label' => 'Remind parents this many days before a plan ends', 'group' => 'billing'],
        // Learning journey (URS FR-009)
        'evidence_retention_days' => ['value' => 180, 'label' => 'Delete home action photos this many days after completion', 'group' => 'journey'],
        'teacher_preview_days' => ['value' => 7, 'label' => 'Teachers see a module\'s materials this many days before it starts', 'group' => 'journey'],
    ];

    public static function get(string $key): int
    {
        return (int) Cache::rememberForever("setting.$key", function () use ($key) {
            return static::find($key)?->value ?? self::DEFAULTS[$key]['value'];
        });
    }

    public static function put(string $key, int $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        Cache::forget("setting.$key");
    }

    public static function all_(): array
    {
        $out = [];
        foreach (self::DEFAULTS as $k => $meta) {
            $out[$k] = ['value' => self::get($k), 'label' => $meta['label'], 'group' => $meta['group'] ?? 'rewards'];
        }

        return $out;
    }
}
