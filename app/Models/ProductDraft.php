<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductDraft extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'proposed' => 'array', 'decided_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function apply(): void
    {
        $this->product->fill($this->product->withoutBrandFields($this->proposed))->save();
        $this->update(['status' => 'applied', 'decided_at' => now()]);
    }

    public function reject(): void
    {
        $this->update(['status' => 'rejected', 'decided_at' => now()]);
    }
}
