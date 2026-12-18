<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Installer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'plz_prefixes' => 'array', 'specialties' => 'array', 'services' => 'array',
            'rating' => 'float', 'verified' => 'boolean', 'sample' => 'boolean',
        ];
    }

    public function requests(): HasMany
    {
        return $this->hasMany(InstallerRequest::class);
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published');
    }

    public function servesPlz(string $plz): bool
    {
        $plz = preg_replace('/\D/', '', $plz);
        foreach ($this->plz_prefixes ?? [] as $prefix) {
            if ($prefix !== '' && str_starts_with($plz, (string) $prefix)) {
                return true;
            }
        }

        return false;
    }

    public function imageUrl(): ?string
    {
        if (! $this->image) {
            return null;
        }

        return str_starts_with($this->image, 'http') || str_starts_with($this->image, '/') ? $this->image : '/storage/'.$this->image;
    }
}
