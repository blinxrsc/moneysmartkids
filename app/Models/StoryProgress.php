<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A child's place and score in one interactive story (URS FR-014). Keyed by the lesson uid, which survives new module versions. */
class StoryProgress extends Model
{
    protected $table = 'story_progress';

    protected $guarded = [];

    protected $casts = ['path' => 'array', 'answers' => 'array', 'choices' => 'array', 'completed_at' => 'datetime'];
}
