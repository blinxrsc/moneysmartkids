<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenceFee extends Model
{
    protected $guarded = [];

    protected $casts = ['due_date' => 'date', 'paid_at' => 'datetime'];

    public static function nextReference(): string
    {
        $prefix = 'LF-'.now()->format('Ym').'-';
        $n = static::where('reference', 'like', $prefix.'%')->count() + 1;
        do {
            $ref = $prefix.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while (static::where('reference', $ref)->exists());

        return $ref;
    }

    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(LicencePackage::class, 'licence_package_id');
    }

    public function isOverdue(): bool
    {
        return $this->status === 'unpaid' && $this->due_date->endOfDay()->isPast();
    }

    public function toUi(): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'description' => $this->description,
            'amount' => $this->amount_cents / 100,
            'due_date' => $this->due_date->toDateString(),
            'status' => $this->isOverdue() ? 'overdue' : $this->status,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'paid_via' => $this->paid_via,
            'payment_reference' => $this->payment_reference,
        ];
    }
}
