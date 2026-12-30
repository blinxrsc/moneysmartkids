<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** HQ override of one module's release for one cohort (URS FR-009). */
class CohortModuleOverride extends Model
{
    protected $guarded = [];

    protected $casts = ['starts_on' => 'date', 'shift_following' => 'boolean', 'held' => 'boolean', 'open_all' => 'boolean'];

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(LearningModule::class, 'learning_module_id');
    }

    public function setter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by');
    }
}
