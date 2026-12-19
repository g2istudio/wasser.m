<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyCandidate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['confidence' => 'float'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(DiscoveryBatch::class, 'discovery_batch_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(CrawlSource::class, 'crawl_source_id');
    }

    public function url(): string
    {
        return 'https://'.$this->domain;
    }
}
