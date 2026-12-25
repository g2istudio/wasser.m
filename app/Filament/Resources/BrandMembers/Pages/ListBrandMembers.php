<?php

namespace App\Filament\Resources\BrandMembers\Pages;

use App\Filament\Resources\BrandMembers\BrandMemberResource;
use App\Models\Brand;
use App\Models\BrandMember;
use App\Models\User;
use App\Support\EmailCode;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ListBrandMembers extends ListRecords
{
    protected static string $resource = BrandMemberResource::class;

    /** Requests without the code from the mail are kept apart; without a mailer there is no code and one list. */
    public function getTabs(): array
    {
        if (! EmailCode::enabled()) {
            return [];
        }
        $waiting = fn (Builder $q) => $q->where('status', 'pending')->whereHas('user', fn ($u) => $u->whereNull('email_verified_at'));

        return [
            'all' => Tab::make('Anfragen und Konten')->modifyQueryUsing(fn (Builder $query) => $query->whereNot(fn (Builder $q) => $waiting($q))),
            'waiting' => Tab::make('Warten auf Code')->modifyQueryUsing(fn (Builder $query) => $waiting($query)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')->label('Konto anlegen')
                ->modalDescription('Danach erscheint ein Link, mit dem die Person ihr Passwort setzt. Er funktioniert auch ohne E-Mail-Versand.')
                ->schema([
                    Select::make('brand_id')->label('Marke')->options(fn () => BrandMemberResource::brandOptions())->searchable()->required(),
                    TextInput::make('name')->label('Name')->required()->maxLength(120),
                    TextInput::make('email')->label('E-Mail')->email()->required()->maxLength(191),
                    TextInput::make('role')->label('Funktion')->maxLength(120),
                    TextInput::make('phone')->label('Telefon')->tel()->maxLength(40),
                ])
                ->action(function (array $data) {
                    $user = User::firstOrCreate(['email' => mb_strtolower($data['email'])], ['name' => $data['name'], 'password' => Str::password(32), 'is_admin' => false]);
                    if ($user->is_admin) {
                        Notification::make()->title('Diese Adresse gehört einem Admin-Konto.')->danger()->send();

                        return;
                    }
                    $brand = Brand::findOrFail($data['brand_id']);
                    BrandMember::updateOrCreate(['user_id' => $user->id, 'brand_id' => $brand->id], ['brand_name' => $brand->name, 'role' => $data['role'] ?? null, 'phone' => $data['phone'] ?? null])
                        ->approve(auth()->user());
                    $user->wasRecentlyCreated ? BrandMemberResource::showLink($user)
                        : Notification::make()->title('Das vorhandene Konto verwaltet jetzt auch '.$brand->name.'.')->success()->send();
                }),
        ];
    }
}
