<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A product page of another shop that a visitor wants to compare (/compare). */
class LinkCheck extends Model
{
    use Prunable;

    public const MODE_LINK = 'link';
    public const MODE_TEXT = 'text';

    public const OPEN = ['queued', 'reading', 'extracting'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'hold_reasons' => 'array', 'expires_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'match_product_id');
    }

    /** Read, not published and not decided yet. */
    public function scopeWaiting(Builder $q): Builder
    {
        return $q->where('status', 'done')->where('mode', self::MODE_LINK)->whereNull('decision')->whereNull('product_id')->whereNull('match_product_id');
    }

    /** Old checks without a product and without a decision; rejected links are remembered. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(90))->whereNull('product_id')->whereNull('decision');
    }

    public function fail(string $error): void
    {
        // a page that could not be read may be tried again soon, a refused one not before the usual expiry
        $final = in_array($error, ['unsafe', 'off_topic', 'no_product'], true);
        $this->update(['status' => 'failed', 'error' => $error,
            'expires_at' => $final ? now()->addDays((int) config('wasser.links.cache_days')) : now()->addMinutes(10)]);
    }
}
