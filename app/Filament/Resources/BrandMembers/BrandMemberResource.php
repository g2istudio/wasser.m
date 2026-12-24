<?php

namespace App\Filament\Resources\BrandMembers;

use App\Models\Brand;
use App\Models\BrandMember;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Password;

/** Who may manage which brand in /brand-portal. */
class BrandMemberResource extends Resource
{
    protected static ?string $model = BrandMember::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $modelLabel = 'Markenkonto';

    protected static ?string $pluralModelLabel = 'Markenkonten';

    public static function getNavigationBadge(): ?string
    {
        $n = BrandMember::where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }

    public static function canCreate(): bool
    {
        return false; // accounts are opened with the "Konto anlegen" action
    }

    /** Hints for the decision: does the address belong to the brand's website, and is it confirmed? */
    public static function check(BrandMember $m): string
    {
        $mail = mb_strtolower(substr(strrchr((string) $m->user?->email, '@') ?: '', 1));
        $site = preg_replace('/^www\./', '', mb_strtolower((string) parse_url((string) ($m->brand?->website ?: $m->website), PHP_URL_HOST)));
        $same = $mail !== '' && $site !== '' && ($mail === $site || str_ends_with($site, '.'.$mail) || str_ends_with($mail, '.'.$site));

        return ($m->user?->hasVerifiedEmail() ? 'E-Mail bestätigt' : 'E-Mail NICHT bestätigt').' · '
            .($same ? 'Domain passt zur Marke' : 'andere Domain als die Marke'.($site ? " ({$site})" : ''))
            .($m->brand_id ? '' : ' · neue Marke');
    }

    public static function resetUrl(User $user): string
    {
        return Filament::getPanel('brand')->getResetPasswordUrl(Password::broker()->createToken($user), $user);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('brand_name')->label('Marke')->searchable()->state(fn (BrandMember $r) => $r->brand?->name ?? $r->brand_name)
                    ->description(fn (BrandMember $r) => $r->brand?->website ?: $r->website),
                TextColumn::make('user.name')->label('Person')->searchable()->description(fn (BrandMember $r) => $r->role),
                TextColumn::make('user.email')->label('E-Mail')->searchable()->copyable(),
                TextColumn::make('check')->label('Prüfung')->state(fn (BrandMember $r) => self::check($r))->wrap(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => ['pending' => 'Neu', 'approved' => 'Aktiv', 'rejected' => 'Abgelehnt'][$state] ?? $state)
                    ->color(fn (string $state) => ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('created_at')->label('Angefragt')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['pending' => 'Neu', 'approved' => 'Aktiv', 'rejected' => 'Abgelehnt']),
            ])
            ->recordActions([
                Action::make('approve')->label('Freischalten')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (BrandMember $record) => $record->status !== 'approved')
                    ->requiresConfirmation()
                    ->modalDescription(fn (BrandMember $record) => self::check($record).'. Diese Person kann danach alle Produkte der Marke ändern und auf Bewertungen antworten.')
                    ->action(fn (BrandMember $record) => $record->approve(auth()->user())),
                Action::make('reject')->label(fn (BrandMember $record) => $record->status === 'approved' ? 'Zugang sperren' : 'Ablehnen')
                    ->icon('heroicon-o-x-mark')->color('danger')->requiresConfirmation()
                    ->visible(fn (BrandMember $record) => $record->status !== 'rejected')
                    ->action(fn (BrandMember $record) => $record->reject(auth()->user())),
                \Filament\Actions\ActionGroup::make([
                    Action::make('passwordLink')->label('Passwort-Link')->icon('heroicon-o-key')->color('gray')
                        ->visible(fn (BrandMember $record) => $record->status === 'approved' && ! $record->user->is_admin)
                        ->action(fn (BrandMember $record) => self::showLink($record->user)),
                    DeleteAction::make(),
                ]),
            ]);
    }

    public static function showLink(User $user): void
    {
        Notification::make()->title('Link zum Setzen des Passworts (60 Minuten gültig)')->body(e(self::resetUrl($user)))->success()->persistent()->send();
    }

    /** @return array<int, string> */
    public static function brandOptions(): array
    {
        return Brand::orderBy('name')->pluck('name', 'id')->all();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBrandMembers::route('/')];
    }
}
