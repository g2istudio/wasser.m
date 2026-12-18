<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Page extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stylesheets' => 'array', 'in_sitemap' => 'boolean', 'lastmod' => 'date'];
    }

    public function pageable(): MorphTo
    {
        return $this->morphTo();
    }

    public function url(): string
    {
        return $this->path === '' ? url('/') : url($this->path);
    }
}
