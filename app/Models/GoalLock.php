<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoalLock extends Model
{
    protected $guarded = [];

    protected $casts = ['unlocks_at' => 'datetime'];

    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }
}
