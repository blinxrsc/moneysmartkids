<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Lesson extends Model
{
    protected $guarded = [];

    protected $appends = ['media'];

    public const AUDIENCES = ['kid' => 'Child', 'parent' => 'Parent', 'teacher' => 'Teacher / trainer'];

    public function getMediaAttribute(): ?string
    {
        if ($this->media_path) {
            return Storage::disk('public')->url($this->media_path);
        }

        return $this->media_url;
    }
}
