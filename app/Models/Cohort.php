<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Cohort extends Model
{
    protected $guarded = [];

    protected $casts = ['intake_month' => 'date', 'starts_on' => 'date', 'journey_open' => 'boolean'];

    public const STATUSES = ['planned', 'active', 'completed'];

    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }

    public function students(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Child::class);
    }

    public function overrides(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CohortModuleOverride::class);
    }

    /** First day of the journey: the set start date, or the 1st of the intake month. */
    public function journeyStart(): \Illuminate\Support\Carbon
    {
        return ($this->starts_on ?? $this->intake_month)->copy()->startOfDay();
    }

    public function isFull(): bool
    {
        return $this->capacity !== null && $this->students()->count() >= $this->capacity;
    }

    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'cohort_teacher')->withPivot('role');
    }

    public static function defaultName(Centre $centre, string $intakeMonth, string $ageGroup): string
    {
        $tier = LearningModule::TIERS[$ageGroup] ?? null;

        return \Illuminate\Support\Carbon::parse($intakeMonth)->format('M Y').' · '.($tier ? "{$tier['name']} ({$tier['ages']})" : $ageGroup);
    }
}
