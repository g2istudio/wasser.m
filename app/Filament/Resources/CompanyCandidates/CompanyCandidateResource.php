<?php

namespace App\Filament\Resources\CompanyCandidates;

use App\Filament\Resources\CompanyCandidates\Pages\ListCompanyCandidates;
use App\Models\CompanyCandidate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class CompanyCandidateResource extends Resource
{
    protected static ?string $model = CompanyCandidate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|\UnitEnum|null $navigationGroup = 'Agent & Preise';

    protected static ?int $navigationSort = -9;

    public const STATUSES = ['candidate' => 'Wartet', 'unvetted' => 'Ungeprüft', 'rejected' => 'Kein Hersteller',
        'existing' => 'Schon auf der Seite', 'crawling' => 'In Partie', 'ready' => 'Bereit', 'empty' => 'Keine Systeme',
        'approved' => 'Freigegeben', 'declined' => 'Ausgeschlossen'];

    public static function getNavigationLabel(): string
    {
        return 'Firmen-Kandidaten';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label('Firma')->searchable()->weight('bold')->description(fn (CompanyCandidate $r) => $r->domain),
                TextColumn::make('country')->label('Land')->sortable(),
                TextColumn::make('kind')->label('Typ')->badge(),
                TextColumn::make('confidence')->label('Sicherheit')->numeric(2)->sortable(),
                TextColumn::make('hits')->label('Treffer')->sortable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state),
                TextColumn::make('batch.number')->label('Partie'),
                TextColumn::make('reason')->label('Begründung')->limit(60)->toggleable(),
                TextColumn::make('source_query')->label('Suche')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(self::STATUSES),
                SelectFilter::make('country')->label('Land')->options(fn () => CompanyCandidate::whereNotNull('country')->distinct()->orderBy('country')->pluck('country', 'country')->all()),
            ])
            ->recordActions([
                Action::make('site')->label('Website')->icon('heroicon-o-globe-alt')->url(fn (CompanyCandidate $r) => $r->url())->openUrlInNewTab(),
                Action::make('prioritize')->label('Als Nächstes')->icon('heroicon-o-arrow-up')
                    ->visible(fn (CompanyCandidate $r) => in_array($r->status, ['candidate', 'unvetted', 'rejected'], true))
                    ->action(fn (CompanyCandidate $r) => $r->update(['status' => 'candidate', 'score' => 1000])),
                Action::make('reject')->label('Ablehnen')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (CompanyCandidate $r) => in_array($r->status, ['candidate', 'unvetted'], true))
                    ->action(fn (CompanyCandidate $r) => $r->update(['status' => 'rejected', 'reason' => 'Manuell abgelehnt'])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('rejectAll')->label('Ablehnen')->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->whereIn('status', ['candidate', 'unvetted'])->each->update(['status' => 'rejected', 'reason' => 'Manuell abgelehnt'])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCompanyCandidates::route('/')];
    }
}
