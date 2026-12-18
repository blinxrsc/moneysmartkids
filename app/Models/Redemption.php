<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Redemption extends Model
{
    protected $guarded = [];

    protected $casts = [
        'cooling_ends_at' => 'datetime',
        'approved_at' => 'datetime',
        'fulfilled_at' => 'datetime',
        'payout_details' => 'encrypted',
        'rm_value' => 'float',
        'gold_grams' => 'float',
        'gold_rm_per_gram' => 'float',
    ];

    public const TYPES = [
        'cash' => ['label' => 'Cash', 'emoji' => '💵', 'desc' => 'Paid to your parent for your own savings account'],
        'gold' => ['label' => 'Gold', 'emoji' => '🪙', 'desc' => 'Real gold saved in your parent\'s gold account'],
        'voucher' => ['label' => 'Vouchers & perks', 'emoji' => '🎟️', 'desc' => 'Books, stationery, classes or merch'],
        'donate' => ['label' => 'Donate', 'emoji' => '💝', 'desc' => 'Help a charity you choose'],
    ];

    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }

    /** Moves a finished cooling-off period on to the parent's queue. */
    public function refreshStatus(): self
    {
        if ($this->status === 'cooling_off' && $this->cooling_ends_at->isPast()) {
            $this->update(['status' => 'awaiting_parent']);
        }

        return $this;
    }

    public function toArrayForUi(): array
    {
        return [
            'id' => $this->id,
            'reward_type' => $this->reward_type,
            'reward' => self::TYPES[$this->reward_type] ?? null,
            'points' => $this->points,
            'rm_value' => $this->rm_value,
            'gold_grams' => $this->gold_grams,
            'choice' => $this->choice,
            'status' => $this->status,
            'cooling_ends_at' => $this->cooling_ends_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'fulfilled_at' => $this->fulfilled_at?->toIso8601String(),
            'payout_reference' => $this->payout_reference,
            'created_at' => $this->created_at?->toIso8601String(),
            'child' => $this->relationLoaded('child') ? ['id' => $this->child->id, 'name' => $this->child->name, 'avatar' => $this->child->avatar] : null,
        ];
    }
}
