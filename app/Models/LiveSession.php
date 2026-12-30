<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A live online class (URS FR-019): usually the Week 3 "Interact & Learn" class of a module. */
class LiveSession extends Model
{
    protected $guarded = [];

    protected $casts = ['starts_at' => 'datetime', 'reminded_at' => 'datetime'];

    protected $attributes = ['status' => 'scheduled', 'provider' => 'google_meet', 'duration_minutes' => 60, 'capacity' => 30];

    public const PROVIDERS = ['google_meet' => 'Google Meet', 'zoom' => 'Zoom', 'teams' => 'Microsoft Teams', 'other' => 'Other link'];

    public const ATTENDANCE = ['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused'];

    /** Children can join from this many minutes before the start. */
    public const JOIN_EARLY_MINUTES = 15;

    public function centres(): BelongsToMany
    {
        return $this->belongsToMany(Centre::class, 'live_session_centre');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(LiveSessionAttendee::class);
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(LearningModule::class, 'learning_module_id');
    }

    public function endsAt()
    {
        return $this->starts_at->copy()->addMinutes($this->duration_minutes);
    }

    public function isJoinable(): bool
    {
        return $this->status === 'scheduled' && $this->meeting_url
            && now()->between($this->starts_at->copy()->subMinutes(self::JOIN_EARLY_MINUTES), $this->endsAt());
    }

    /** Works out the provider from the link. */
    public static function providerFor(?string $url): string
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));

        return match (true) {
            $host === 'meet.google.com' => 'google_meet',
            str_ends_with($host, 'zoom.us') => 'zoom',
            str_ends_with($host, 'teams.microsoft.com') || str_ends_with($host, 'teams.live.com') => 'teams',
            default => 'other',
        };
    }

    /** @param  bool  $withLink  only for people taking part */
    public function toUi(bool $withLink = false): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'age_group' => $this->age_group, 'status' => $this->status, 'cancel_reason' => $this->cancel_reason,
            'starts_at' => $this->starts_at->toIso8601String(), 'ends_at' => $this->endsAt()->toIso8601String(), 'duration_minutes' => $this->duration_minutes,
            'capacity' => $this->capacity, 'provider' => $this->provider, 'provider_label' => self::PROVIDERS[$this->provider] ?? 'Link',
            'meeting_url' => $withLink ? $this->meeting_url : null, 'has_link' => (bool) $this->meeting_url,
            'joinable' => $withLink && $this->isJoinable(), 'notes' => $this->notes,
            'module' => $this->module?->only(['id', 'title', 'emoji', 'sequence']),
            'trainer' => $this->trainer?->only(['id', 'name']),
            'centres' => $this->relationLoaded('centres') ? $this->centres->map->only(['id', 'code', 'name'])->values() : [],
        ];
    }
}
