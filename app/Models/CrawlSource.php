<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrawlSource extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'last_run_at' => 'datetime', 'next_run_at' => 'datetime'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(CrawlJob::class);
    }

    /** Agent command line (scripts/agent-runtime/wasser_agent.py) for this source. */
    public function command(): array
    {
        $brand = $this->brand?->name ?? $this->name;
        $host = $this->url ? parse_url($this->url, PHP_URL_HOST) : null;

        return match ($this->kind) {
            'product_url' => ['process-url', '--url', $this->url, '--brand', $brand],
            'search' => ['discover-brands', '--query', $this->url ?: $this->name],
            default => array_values(array_filter(['discover', '--brand', $brand, $host ? '--domain' : null, $host ? 'https://'.$host : null])),
        };
    }
}
