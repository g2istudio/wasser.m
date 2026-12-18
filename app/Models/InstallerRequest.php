<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstallerRequest extends Model
{
    protected $guarded = ['id'];

    public function installer(): BelongsTo
    {
        return $this->belongsTo(Installer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
