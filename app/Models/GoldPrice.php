<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoldPrice extends Model
{
    protected $guarded = [];

    protected $casts = ['price_date' => 'date', 'rm_per_gram' => 'float'];

    public static function latestPrice(): ?float
    {
        return static::orderByDesc('price_date')->value('rm_per_gram');
    }
}
