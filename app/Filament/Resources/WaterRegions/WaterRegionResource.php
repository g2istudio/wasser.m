<?php

namespace App\Filament\Resources\WaterRegions;

use App\Filament\Resources\WaterRegions\Pages\CreateWaterRegion;
use App\Filament\Resources\WaterRegions\Pages\EditWaterRegion;
use App\Filament\Resources\WaterRegions\Pages\ListWaterRegions;
use App\Filament\Resources\WaterRegions\Schemas\WaterRegionForm;
use App\Filament\Resources\WaterRegions\Tables\WaterRegionsTable;
use App\Models\WaterRegion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class WaterRegionResource extends Resource
{
    protected static ?string $model = WaterRegion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    public static function getNavigationLabel(): string
    {
        return 'Wasserqualität (PLZ)';
    }

    public static function form(Schema $schema): Schema
    {
        return WaterRegionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WaterRegionsTable::configure($table);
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
            'index' => ListWaterRegions::route('/'),
            'create' => CreateWaterRegion::route('/create'),
            'edit' => EditWaterRegion::route('/{record}/edit'),
        ];
    }
}
