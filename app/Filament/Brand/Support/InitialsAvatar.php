<?php

namespace App\Filament\Brand\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/** Initials drawn here: Filament's default sends the person's name to ui-avatars.com. */
class InitialsAvatar implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $initials = collect(explode(' ', Filament::getNameForDefaultAvatar($record)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');

        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#1d4ed8"/>'
            .'<text x="32" y="41" font-family="sans-serif" font-size="26" fill="#fff" text-anchor="middle">'.e($initials).'</text></svg>');
    }
}
