<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'phone', 'centre_id', 'is_active', 'must_change_password', 'last_login_at'];

    // Roles from the URS. Trainer, Finance Admin and Content Manager get their screens in later modules.
    public const ADMIN = 'admin';            // Super Admin (HQ)
    public const LICENSEE = 'licensee';      // Licensee Owner
    public const TEACHER = 'teacher';
    public const PARENT = 'parent';
    public const TRAINER = 'trainer';
    public const FINANCE = 'finance';
    public const CONTENT = 'content';

    public const ROLE_LABELS = [
        self::ADMIN => 'Super Admin (HQ)',
        self::LICENSEE => 'Licensee Owner',
        self::TEACHER => 'Teacher',
        self::PARENT => 'Parent',
        self::TRAINER => 'Trainer',
        self::FINANCE => 'Finance Admin',
        self::CONTENT => 'Content Manager',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** Match the database defaults so new, unsaved-reloaded models behave the same. */
    protected $attributes = ['is_active' => true, 'must_change_password' => false];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'consented_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** FR-003: a parent must verify their email or phone before adding children or paying. */
    public function hasVerifiedContact(): bool
    {
        return $this->email_verified_at !== null || $this->phone_verified_at !== null;
    }

    /** Route name of this user's home page after login. */
    public function homeRoute(): string
    {
        return match ($this->role) {
            self::ADMIN => 'admin.dashboard',
            self::LICENSEE => 'centre.dashboard',
            self::TEACHER, self::TRAINER => 'teacher.dashboard',
            self::CONTENT => 'admin.modules',
            default => 'parent.dashboard',
        };
    }

    /** Centre a teacher belongs to (null for HQ staff). */
    public function centre(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }

    /** Centres a licensee owns. */
    public function ownedCentres(): HasMany
    {
        return $this->hasMany(Centre::class, 'owner_id');
    }

    public function cohorts(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Cohort::class, 'cohort_teacher')->withPivot('role');
    }

    public function teachingModules(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(LearningModule::class, 'learning_module_teacher');
    }

    /**
     * Centres this user may manage: null means every centre (HQ), otherwise a list of ids.
     *
     * @return array<int>|null
     */
    public function manageableCentreIds(): ?array
    {
        return match ($this->role) {
            self::ADMIN => null,
            self::LICENSEE => $this->ownedCentres()->pluck('id')->all(),
            default => [],
        };
    }

    public function canManageCentre(?int $centreId): bool
    {
        $ids = $this->manageableCentreIds();

        return $ids === null || ($centreId !== null && in_array($centreId, $ids, true));
    }

    public function children(): HasMany
    {
        return $this->hasMany(Child::class, 'parent_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** The older family-wide subscription (before plans were per child), if any. */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->whereNull('child_id')->latestOfMany();
    }

    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** The family-wide subscription that still grants access, or null. Per-child plans: see Child::hasAccess(). */
    public function activeSubscription(): ?Subscription
    {
        $sub = $this->subscription;

        return $sub && $sub->grantsAccess() ? $sub : null;
    }

    public function childLimit(): int
    {
        return $this->activeSubscription()?->plan->max_children ?? 0;
    }
}
