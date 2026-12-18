<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Child extends Model
{
    protected $guarded = [];

    protected $casts = ['last_active_on' => 'date', 'owned_avatars' => 'array'];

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

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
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
        return $this->age <= 7 ? 'little' : ($this->age <= 10 ? 'smart' : 'young');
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
            'avatar' => $this->avatar,
            'access_code' => $this->access_code,
            'xp' => $this->xp,
            'level' => $this->level(),
            'streak_days' => $this->streak_days,
            'balances' => $b,
            'total_points' => $b['pocket'] + $b['vault'] + $b['locked'],
            'modules_done' => $this->progress()->whereNotNull('completed_at')->count(),
        ];
    }
}
