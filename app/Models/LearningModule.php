<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LearningModule extends Model
{
    protected $guarded = [];

    protected $casts = ['objectives' => 'array', 'game_config' => 'array', 'is_published' => 'boolean'];

    public const TIERS = [
        'little' => ['name' => 'Little Savers', 'ages' => '5–7', 'emoji' => '🐣'],
        'smart' => ['name' => 'Smart Spenders', 'ages' => '8–10', 'emoji' => '🛒'],
        'young' => ['name' => 'Young Investors', 'ages' => '11–13', 'emoji' => '📈'],
    ];

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('sort');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('sort');
    }
}
