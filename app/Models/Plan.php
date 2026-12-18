<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $guarded = [];

    protected $casts = ['features' => 'array', 'is_active' => 'boolean'];

    public function priceLabel(): string
    {
        return $this->price_cents === 0 ? 'Free' : 'RM'.number_format($this->price_cents / 100, 2);
    }
}
