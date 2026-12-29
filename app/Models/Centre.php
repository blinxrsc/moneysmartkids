<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Centre extends Model
{
    protected $guarded = [];

    protected $casts = [
        'licence_start' => 'date',
        'licence_end' => 'date',
        'bank_account_number' => 'encrypted',
    ];

    public const STATUSES = ['pending', 'active', 'suspended', 'terminated'];

    /** Days before licence end when owners and HQ see a renewal warning. */
    public const EXPIRY_WARNING_DAYS = 60;

    public static function nextCode(): string
    {
        $last = static::max('id') ?? 0;
        do {
            $code = 'MSK-'.str_pad((string) ++$last, 4, '0', STR_PAD_LEFT);
        } while (static::where('code', $code)->exists());

        return $code;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(LicencePackage::class, 'licence_package_id');
    }

    public function teachers(): HasMany
    {
        return $this->hasMany(User::class)->where('role', User::TEACHER);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Child::class);
    }

    /** Centres parents can choose when registering. */
    public static function openForRegistration()
    {
        return static::where('status', 'active')->where(fn ($q) => $q->whereNull('licence_end')->orWhereDate('licence_end', '>=', today()));
    }

    public function cohorts(): HasMany
    {
        return $this->hasMany(Cohort::class);
    }

    public function licenceFees(): HasMany
    {
        return $this->hasMany(LicenceFee::class);
    }

    /** Stored status, except an active centre past its licence end date is "expired". */
    public function effectiveStatus(): string
    {
        if ($this->status === 'active' && $this->licence_end && $this->licence_end->endOfDay()->isPast()) {
            return 'expired';
        }

        return $this->status;
    }

    public function daysToExpiry(): ?int
    {
        return $this->licence_end ? (int) now()->startOfDay()->diffInDays($this->licence_end, false) : null;
    }

    public function expiryWarning(): bool
    {
        $days = $this->daysToExpiry();

        return $this->effectiveStatus() === 'active' && $days !== null && $days <= self::EXPIRY_WARNING_DAYS;
    }

    public function outstandingCents(): int
    {
        return (int) $this->licenceFees()->where('status', 'unpaid')->sum('amount_cents');
    }

    public function summary(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'city' => $this->city,
            'state' => $this->state,
            'status' => $this->effectiveStatus(),
            'licence_start' => $this->licence_start?->toDateString(),
            'licence_end' => $this->licence_end?->toDateString(),
            'days_to_expiry' => $this->daysToExpiry(),
            'expiry_warning' => $this->expiryWarning(),
            'royalty_hq_percent' => $this->royalty_hq_percent,
            'royalty_centre_percent' => 100 - $this->royalty_hq_percent,
            'package' => $this->package ? ['id' => $this->package->id, 'name' => $this->package->name, 'fee' => $this->package->fee_cents / 100] : null,
            'owner' => $this->owner ? ['id' => $this->owner->id, 'name' => $this->owner->name, 'email' => $this->owner->email, 'phone' => $this->owner->phone] : null,
            'outstanding' => $this->outstandingCents() / 100,
            'teachers_count' => $this->teachers()->count(),
            'cohorts_count' => $this->cohorts()->count(),
            'students_count' => $this->students()->count(),
        ];
    }
}
