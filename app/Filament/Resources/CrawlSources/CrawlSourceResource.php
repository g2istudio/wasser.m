<?php

namespace App\Filament\Resources\CrawlSources;

use App\Filament\Resources\CrawlSources\Pages\CreateCrawlSource;
use App\Filament\Resources\CrawlSources\Pages\EditCrawlSource;
use App\Filament\Resources\CrawlSources\Pages\ListCrawlSources;
use App\Filament\Resources\CrawlSources\Schemas\CrawlSourceForm;
use App\Filament\Resources\CrawlSources\Tables\CrawlSourcesTable;
use App\Models\CrawlSource;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CrawlSourceResource extends Resource
{
    protected static ?string $model = CrawlSource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|\UnitEnum|null $navigationGroup = 'Agent & Preise';

    public static function getNavigationLabel(): string
    {
        return 'Quellen';
    }

    public static function form(Schema $schema): Schema
    {
        return CrawlSourceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CrawlSourcesTable::configure($table);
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
            'index' => ListCrawlSources::route('/'),
            'create' => CreateCrawlSource::route('/create'),
            'edit' => EditCrawlSource::route('/{record}/edit'),
        ];
    }
}
