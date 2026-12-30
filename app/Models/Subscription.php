<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One child's plan (URS FR-005, FR-008). Older family-wide subscriptions have child_id = null
 * and still cover all of that parent's children until they end.
 */
class Subscription extends Model
{
    protected $guarded = [];

    protected $casts = [
        'trial_ends_at' => 'datetime',
        'current_period_start' => 'datetime',
        'current_period_end' => 'datetime',
        'cancelled_at' => 'datetime',
        'last_renewal_attempt_at' => 'datetime',
        'reminded_at' => 'datetime',
        'auto_renew' => 'boolean',
    ];

    public const MAX_RENEWAL_ATTEMPTS = 3;

    public const LABELS = [
        'trialing' => 'Free trial', 'active' => 'Active', 'cancelled' => 'Ends soon', 'grace' => 'Payment overdue', 'expired' => 'Expired',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public static function graceDays(): int
    {
        return Setting::get('grace_days');
    }

    /** End of the grace period: access continues this long after an unpaid period ends. */
    public function graceEndsAt()
    {
        return $this->current_period_end?->copy()->addDays(self::graceDays());
    }

    /**
     * Status worked out from the dates, so an old trial or period can never show as active.
     * trialing | active | cancelled (paid to the end, not renewing) | grace (ended, within grace days) | expired
     */
    public function effectiveStatus(): string
    {
        if ($this->status === 'trialing') {
            return $this->trial_ends_at && $this->trial_ends_at->isFuture() ? 'trialing' : 'expired';
        }
        if (! in_array($this->status, ['active', 'cancelled', 'past_due'])) {
            return $this->status;
        }
        if ($this->current_period_end && $this->current_period_end->isFuture()) {
            return $this->status === 'cancelled' ? 'cancelled' : 'active';
        }
        // A cancelled plan was ended on purpose, so no grace period.
        if ($this->status !== 'cancelled' && $this->graceEndsAt()?->isFuture()) {
            return 'grace';
        }

        return 'expired';
    }

    public function grantsAccess(): bool
    {
        return in_array($this->effectiveStatus(), ['trialing', 'active', 'cancelled', 'grace']);
    }

    public function endsAt()
    {
        return $this->effectiveStatus() === 'trialing' ? $this->trial_ends_at : $this->current_period_end;
    }

    /** When the renewal will be charged, if it will be. */
    public function renewsAt()
    {
        return $this->auto_renew && $this->payment_method_id && in_array($this->effectiveStatus(), ['active', 'grace']) ? $this->current_period_end : null;
    }

    public function toUi(): array
    {
        $status = $this->effectiveStatus();

        return [
            'id' => $this->id, 'plan_id' => $this->plan_id, 'plan' => $this->plan?->name, 'interval' => $this->plan?->interval,
            'status' => $status, 'status_label' => self::LABELS[$status] ?? ucfirst($status),
            'ends_at' => $this->endsAt()?->toIso8601String(),
            'grace_ends_at' => $status === 'grace' ? $this->graceEndsAt()?->toIso8601String() : null,
            'auto_renew' => (bool) $this->auto_renew, 'renews_at' => $this->renewsAt()?->toIso8601String(),
            'retries_left' => $this->status === 'past_due' ? max(0, self::MAX_RENEWAL_ATTEMPTS - $this->renewal_attempts) : null,
            'payment_method' => $this->paymentMethod?->toUi(),
            'family' => $this->child_id === null,
        ];
    }
}
