<?php

namespace App\Filament\Resources\FilterOffers;

use App\Filament\Resources\FilterOffers\Pages\ListFilterOffers;
use App\Models\FilterOffer;
use App\Models\Product;
use App\Services\FilterMatcher;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class FilterOfferResource extends Resource
{
    protected static ?string $model = FilterOffer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFunnel;

    protected static string|\UnitEnum|null $navigationGroup = 'Agent & Preise';

    public static function getNavigationLabel(): string
    {
        return 'Ersatzfilter-Angebote';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = FilterOffer::whereNotNull('pending_product_ids')->count();

        return $n ? (string) $n : null;
    }

    public static function pendingNames(FilterOffer $r): string
    {
        $ids = (array) ($r->pending_product_ids ?? []);

        return $ids ? Product::whereIn('id', $ids)->pluck('name')->implode(', ') : '';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('brand.name')->label('Marke')->searchable(),
                TextColumn::make('name')->label('Filter')->searchable()->limit(50)->url(fn (FilterOffer $r) => $r->url)->openUrlInNewTab(),
                TextColumn::make('model_number')->label('Artikel-Nr.'),
                TextColumn::make('price')->label('Preis')->money(fn (FilterOffer $r) => $r->currency ?: 'EUR'),
                TextColumn::make('lifetime_months')->label('Monate'),
                TextColumn::make('matched_products')->label('Verknüpft'),
                TextColumn::make('pending')->label('Wartet auf Bestätigung (veröffentlichte Systeme)')
                    ->state(fn (FilterOffer $r) => self::pendingNames($r))->placeholder('–')->wrap(),
            ])
            ->filters([
                Filter::make('pending')->label('Wartet auf Bestätigung')->query(fn (Builder $q) => $q->whereNotNull('pending_product_ids')),
            ])
            ->recordActions([
                Action::make('confirm')->label('Verknüpfen')->icon('heroicon-o-link')->color('success')
                    ->visible(fn (FilterOffer $r) => ! empty($r->pending_product_ids))
                    ->requiresConfirmation()
                    ->modalDescription(fn (FilterOffer $r) => 'Filter wird bei diesen veröffentlichten Systemen angezeigt: '.self::pendingNames($r))
                    ->action(function (FilterOffer $r) {
                        $n = app(FilterMatcher::class)->confirmPending($r);
                        Notification::make()->title("Mit {$n} Systemen verknüpft")->success()->send();
                    }),
                Action::make('dismiss')->label('Verwerfen')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (FilterOffer $r) => ! empty($r->pending_product_ids))
                    ->action(fn (FilterOffer $r) => $r->update(['pending_product_ids' => null])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('confirmAll')->label('Verknüpfen')->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->each(fn ($r) => app(FilterMatcher::class)->confirmPending($r))),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListFilterOffers::route('/')];
    }
}
