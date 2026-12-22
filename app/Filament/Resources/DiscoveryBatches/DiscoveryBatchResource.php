<?php

namespace App\Filament\Resources\DiscoveryBatches;

use App\Filament\Resources\DiscoveryBatches\Pages\EditDiscoveryBatch;
use App\Filament\Resources\DiscoveryBatches\Pages\ListDiscoveryBatches;
use App\Filament\Resources\DiscoveryBatches\RelationManagers\CompaniesRelationManager;
use App\Models\DiscoveryBatch;
use App\Services\CompanyDiscovery;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DiscoveryBatchResource extends Resource
{
    protected static ?string $model = DiscoveryBatch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeEuropeAfrica;

    protected static string|\UnitEnum|null $navigationGroup = 'Agent & Preise';

    protected static ?int $navigationSort = -10;

    public static function getNavigationLabel(): string
    {
        return 'Partien (neue Firmen)';
    }

    public static function getModelLabel(): string
    {
        return 'Partie';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Partien';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = DiscoveryBatch::where('status', 'ready')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function statusLabel(?string $s): string
    {
        return match ($s) {
            'crawling' => 'Wird gesammelt', 'ready' => 'Bereit zur Freigabe', 'approved' => 'Freigegeben', default => (string) $s,
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('number')->label('Partie'),
            TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => self::statusLabel($state)),
            TextEntry::make('ready_at')->label('Bereit seit')->dateTime('d.m.Y H:i')->placeholder('–'),
            TextEntry::make('approved_at')->label('Freigegeben')->dateTime('d.m.Y H:i')->placeholder('–'),
        ])->columns(4);
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')->label('Partie freigeben')->icon('heroicon-o-check-badge')->color('success')
            ->visible(fn (DiscoveryBatch $r) => $r->status === 'ready')
            ->requiresConfirmation()
            ->modalDescription('Alle Firmen mit Status „Bereit“ werden öffentlich, ihre geprüften Systeme werden veröffentlicht. Karten ohne Foto, Ersatzteile, Seitenbereiche und Dubletten bleiben in Prüfung. Ausgeschlossene Firmen und einzeln gelöschte Produkte bleiben verborgen. Danach startet die nächste Partie.')
            ->action(function (DiscoveryBatch $r) {
                $n = app(CompanyDiscovery::class)->approve($r, auth()->user());
                Notification::make()->title("Partie {$r->number} freigegeben: {$n} Systeme veröffentlicht")->success()->send();
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('number', 'desc')
            ->columns([
                TextColumn::make('number')->label('Partie')->sortable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => self::statusLabel($state))
                    ->color(fn ($state) => match ($state) { 'ready' => 'warning', 'approved' => 'success', default => 'gray' }),
                TextColumn::make('companies_count')->label('Firmen')->counts(['companies' => fn ($q) => $q->whereIn('status', ['ready', 'approved'])]),
                TextColumn::make('crawling_count')->label('In Arbeit')->counts(['companies as crawling_count' => fn ($q) => $q->where('status', 'crawling')]),
                TextColumn::make('products')->label('Systeme')->state(fn (DiscoveryBatch $r) => (int) $r->companies()->whereIn('status', ['ready', 'approved'])->sum('products_count')),
                TextColumn::make('ready_at')->label('Bereit seit')->dateTime('d.m.Y H:i'),
                TextColumn::make('approved_at')->label('Freigegeben')->dateTime('d.m.Y H:i'),
            ])
            ->recordActions([
                EditAction::make()->label('Öffnen'),
                self::approveAction(),
            ]);
    }

    public static function getRelations(): array
    {
        return [CompaniesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscoveryBatches::route('/'),
            'edit' => EditDiscoveryBatch::route('/{record}/edit'),
        ];
    }
}
