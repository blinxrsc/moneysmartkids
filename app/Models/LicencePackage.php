<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LicencePackage extends Model
{
    protected $guarded = [];

    protected $casts = ['features' => 'array', 'is_active' => 'boolean'];

    public function centres(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Centre::class);
    }

    public function feeLabel(): string
    {
        return 'RM'.number_format($this->fee_cents / 100, 2);
    }
}
