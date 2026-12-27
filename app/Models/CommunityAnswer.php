<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityAnswer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['editorial' => 'boolean'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(CommunityQuestion::class, 'community_question_id');
    }

    public function authorName(): string
    {
        return $this->editorial ? 'WASSER.MARKET' : ($this->author ?: (app()->getLocale() === 'en' ? 'Anonymous' : 'Anonym'));
    }
}
