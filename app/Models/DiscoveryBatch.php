<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiscoveryBatch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ready_at' => 'datetime', 'notified_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function companies(): HasMany
    {
        return $this->hasMany(CompanyCandidate::class);
    }

    public function label(): string
    {
        return 'Partie '.$this->number;
    }
}
