<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A card saved at the gateway for auto-renewal. Only the gateway's token is kept, never the card number. */
class PaymentMethod extends Model
{
    protected $guarded = [];

    protected $hidden = ['token'];

    protected $casts = ['token' => 'encrypted'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return trim(($this->brand ?: 'Card').' •••• '.$this->last4);
    }

    public function isExpired(): bool
    {
        if (! $this->exp_year || ! $this->exp_month) {
            return false;
        }

        return now()->startOfMonth()->gt(now()->setDate($this->exp_year, $this->exp_month, 1)->startOfMonth());
    }

    public function toUi(): array
    {
        return ['id' => $this->id, 'label' => $this->label(), 'expires' => $this->exp_month ? sprintf('%02d/%d', $this->exp_month, $this->exp_year) : null, 'expired' => $this->isExpired()];
    }
}
