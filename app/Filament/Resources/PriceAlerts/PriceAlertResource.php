<?php

namespace App\Filament\Resources\PriceAlerts;

use App\Filament\Resources\PriceAlerts\Pages\ListPriceAlerts;
use App\Filament\Resources\PriceAlerts\Schemas\PriceAlertForm;
use App\Filament\Resources\PriceAlerts\Tables\PriceAlertsTable;
use App\Models\PriceAlert;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PriceAlertResource extends Resource
{
    protected static ?string $model = PriceAlert::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    public static function form(Schema $schema): Schema
    {
        return PriceAlertForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PriceAlertsTable::configure($table);
    }

    protected static string|\UnitEnum|null $navigationGroup = 'Agent & Preise';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationLabel(): string
    {
        return 'Preisalarme';
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPriceAlerts::route('/'),
        ];
    }
}
