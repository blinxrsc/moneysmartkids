<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Lesson extends Model
{
    protected $guarded = [];

    protected $appends = ['media'];

    protected $casts = ['story' => 'array'];

    protected static function booted(): void
    {
        static::creating(fn (Lesson $l) => $l->uid ??= (string) \Illuminate\Support\Str::uuid());
    }

    public const AUDIENCES = ['kid' => 'Child', 'parent' => 'Parent', 'teacher' => 'Teacher / trainer'];

    public function getMediaAttribute(): ?string
    {
        if ($this->media_path) {
            return Storage::disk('public')->url($this->media_path);
        }

        return $this->media_url;
    }
}
