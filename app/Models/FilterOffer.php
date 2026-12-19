<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FilterOffer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'float', 'lifetime_months' => 'float', 'pending_product_ids' => 'array'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
