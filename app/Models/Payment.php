<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Payment extends Model
{
    protected $guarded = [];

    protected $casts = ['paid_at' => 'datetime', 'is_renewal' => 'boolean'];

    public const METHODS = ['fpx' => 'FPX online banking', 'card' => 'Card', 'manual' => 'Recorded by HQ'];

    protected static function booted(): void
    {
        // FR-006: every payment gets its own reference, e.g. MSK-2612-000123.
        static::created(function (Payment $p) {
            if (! $p->reference) {
                $p->forceFill(['reference' => sprintf('MSK-%s-%06d', now()->format('ym'), $p->id)])->saveQuietly();
            }
        });
    }

    /** What this payment is for: a LicenceFee, or null for parent subscriptions (see items). */
    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PaymentItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isLicenceFee(): bool
    {
        return $this->payable_type === (new LicenceFee)->getMorphClass();
    }

    public function toUi(): array
    {
        return [
            'id' => $this->id, 'reference' => $this->reference, 'description' => $this->description,
            'amount_cents' => $this->amount_cents, 'status' => $this->status, 'method' => $this->method,
            'method_label' => self::METHODS[$this->method] ?? ucfirst((string) $this->gateway),
            'is_renewal' => $this->is_renewal, 'failure_reason' => $this->failure_reason,
            'gateway_reference' => $this->gateway_reference,
            'paid_at' => $this->paid_at?->toIso8601String(), 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
