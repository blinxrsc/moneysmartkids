<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    protected $guarded = [];

    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }
}
