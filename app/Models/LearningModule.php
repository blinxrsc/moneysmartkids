<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LearningModule extends Model
{
    protected $guarded = [];

    protected $casts = ['objectives' => 'array', 'game_config' => 'array', 'week_notes' => 'array', 'home_actions' => 'array', 'is_published' => 'boolean'];

    public const TIERS = [
        'little' => ['name' => 'Little Savers', 'ages' => '5–7', 'emoji' => '🐣'],
        'smart' => ['name' => 'Smart Spenders', 'ages' => '8–10', 'emoji' => '🛒'],
        'young' => ['name' => 'Young Investors', 'ages' => '11–13', 'emoji' => '📈'],
    ];

    public const JOURNEY_LENGTH = 12;

    /** URS FR-010: the same four-week pattern every month. */
    public const WEEKS = [
        1 => ['title' => 'Meet & Experience', 'mode' => 'Physical class', 'where' => 'At your centre', 'duration' => '1.5–2 hours', 'emoji' => '🏫',
            'description' => 'Meet friends and the teacher: hands-on activities, games and the topic introduction.'],
        2 => ['title' => 'Story Time & Mission', 'mode' => 'Pre-recorded', 'where' => 'In the app', 'duration' => '30 min', 'emoji' => '📖',
            'description' => 'A story episode with Mubin, a money lesson and a home mission based on the story.'],
        3 => ['title' => 'Interact & Learn', 'mode' => 'Online live class', 'where' => 'Live online', 'duration' => '45–60 min', 'emoji' => '💬',
            'description' => 'Talk with the trainer and friends: discussion, quiz, simulation and tutorial.'],
        4 => ['title' => 'Play, Apply & Achieve', 'mode' => 'Pre-recorded', 'where' => 'In the app', 'duration' => '20–30 min', 'emoji' => '🏆',
            'description' => 'Money Lab game, mini challenge and end-of-module quiz.'],
    ];

    /** Which week each built-in part of a module belongs to. */
    public const MISSION_WEEK = 2;

    public const GAME_WEEK = 4;

    public const STATUSES = ['draft' => 'Draft (never published)', 'published' => 'Published', 'archived' => 'Archived'];

    public function progress(): HasMany
    {
        return $this->hasMany(ModuleProgress::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ModuleVersion::class);
    }

    public function publishedVersion(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ModuleVersion::class, 'published_version_id');
    }

    public function thumbnailUrl(): ?string
    {
        return $this->thumbnail_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->thumbnail_path) : null;
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('sort');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('sort');
    }
}
