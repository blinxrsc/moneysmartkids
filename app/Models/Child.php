<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Child extends Model
{
    protected $guarded = [];

    protected $casts = ['last_active_on' => 'date', 'owned_avatars' => 'array', 'dob' => 'date', 'consented_at' => 'datetime'];

    public const GENDERS = ['male' => 'Boy', 'female' => 'Girl'];

    /** Ages the programme accepts (URS: kids 5–13). */
    public const MIN_AGE = 5;

    public const MAX_AGE = 13;

    /** Age group key for an age, matching LearningModule::TIERS. */
    public static function ageGroupFor(int $age): string
    {
        return $age <= 7 ? 'little' : ($age <= 10 ? 'smart' : 'young');
    }

    /** Age is worked out from date of birth when we have it, so it stays right as the child grows. */
    protected function age(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::get(function ($value, array $attributes) {
            return ! empty($attributes['dob']) ? \Illuminate\Support\Carbon::parse($attributes['dob'])->age : (int) $value;
        });
    }

    /** Avatars kids can buy with Pocket points. */
    public const AVATARS = ['🐷' => 0, '🐱' => 0, '🐶' => 0, '🦊' => 150, '🐼' => 200, '🐸' => 200, '🦁' => 300, '🐯' => 300, '🤖' => 400, '🦄' => 500, '🐉' => 500, '👑' => 800];

    public static function newAccessCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = substr($code, 0, 3).'-'.substr($code, 3);
        } while (static::where('access_code', $code)->exists());

        return $code;
    }

    public function subscription(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /** The plan that gives this child access: their own, or an older family-wide plan of the parent. */
    public function accessSubscription(): ?Subscription
    {
        $own = $this->subscription;
        if ($own && $own->grantsAccess()) {
            return $own;
        }

        return $this->parent?->activeSubscription();
    }

    /** URS FR-008: learning is open while the child's plan is paid, on trial or in its grace period. */
    public function hasAccess(): bool
    {
        return $this->accessSubscription() !== null;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(ModuleProgress::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function goalLocks(): HasMany
    {
        return $this->hasMany(GoalLock::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(Redemption::class);
    }

    public function chores(): HasMany
    {
        return $this->hasMany(Chore::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function level(): int
    {
        return intdiv($this->xp, 500) + 1;
    }

    public function tierKey(): string
    {
        return $this->age_group ?: self::ageGroupFor($this->age);
    }

    /** @return array{pocket:int, vault:int, locked:int, held:int} */
    public function balances(): array
    {
        $sums = $this->transactions()->selectRaw('bucket, SUM(amount) as total')->groupBy('bucket')->pluck('total', 'bucket');

        return [
            'pocket' => (int) ($sums['pocket'] ?? 0),
            'vault' => (int) ($sums['vault'] ?? 0),
            'locked' => (int) ($sums['locked'] ?? 0),
            'held' => (int) ($sums['held'] ?? 0),
        ];
    }

    public function lifetimeEarned(): int
    {
        return (int) $this->transactions()->where('amount', '>', 0)->whereIn('bucket', ['pocket', 'vault'])
            ->whereNotIn('type', ['transfer', 'unlock', 'refund'])->sum('amount');
    }

    public function summary(): array
    {
        $b = $this->balances();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'age' => $this->age,
            'dob' => $this->dob?->toDateString(),
            'gender' => $this->gender,
            'age_group' => $this->tierKey(),
            'centre' => $this->centre ? ['id' => $this->centre->id, 'code' => $this->centre->code, 'name' => $this->centre->name] : null,
            'cohort' => $this->cohort ? ['id' => $this->cohort->id, 'name' => $this->cohort->name, 'status' => $this->cohort->status] : null,
            'avatar' => $this->avatar,
            'access_code' => $this->access_code,
            'xp' => $this->xp,
            'level' => $this->level(),
            'streak_days' => $this->streak_days,
            'balances' => $b,
            'total_points' => $b['pocket'] + $b['vault'] + $b['locked'],
            'modules_done' => $this->progress()->whereNotNull('completed_at')->count(),
            'subscription' => $this->accessSubscription()?->toUi() ?? $this->subscription?->toUi(),
            'has_access' => $this->hasAccess(),
        ];
    }
}
