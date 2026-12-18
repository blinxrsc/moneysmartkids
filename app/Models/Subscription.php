<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    protected $guarded = [];

    protected $casts = [
        'trial_ends_at' => 'datetime',
        'current_period_end' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Status worked out from the dates, so an old trial can never show as active. */
    public function effectiveStatus(): string
    {
        if ($this->status === 'trialing') {
            return $this->trial_ends_at && $this->trial_ends_at->isFuture() ? 'trialing' : 'expired';
        }
        if (in_array($this->status, ['active', 'cancelled'])) {
            return $this->current_period_end && $this->current_period_end->isFuture() ? $this->status : 'expired';
        }

        return $this->status;
    }

    public function grantsAccess(): bool
    {
        return in_array($this->effectiveStatus(), ['trialing', 'active', 'cancelled']);
    }

    public function endsAt()
    {
        return $this->effectiveStatus() === 'trialing' ? $this->trial_ends_at : $this->current_period_end;
    }
}
