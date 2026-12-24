<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'is_admin'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements \Filament\Models\Contracts\FilamentUser, \Illuminate\Contracts\Auth\MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function canAccessPanel(\Filament\Panel $panel): bool
    {
        // the brand portal is open to every account; its content depends on the approved brands
        return $panel->getId() === 'brand' ? ! $this->is_admin : (bool) $this->is_admin;
    }

    public function brandMembers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BrandMember::class);
    }

    /** @return list<int> brands this account may manage */
    public function brandIds(): array
    {
        return $this->brandMembers()->approved()->pluck('brand_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
