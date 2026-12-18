<?php

namespace App\Filament\Resources\CrawlJobs;

use App\Filament\Resources\CrawlJobs\Pages\ListCrawlJobs;
use App\Filament\Resources\CrawlJobs\Schemas\CrawlJobForm;
use App\Filament\Resources\CrawlJobs\Tables\CrawlJobsTable;
use App\Models\CrawlJob;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CrawlJobResource extends Resource
{
    protected static ?string $model = CrawlJob::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    public static function form(Schema $schema): Schema
    {
        return CrawlJobForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CrawlJobsTable::configure($table);
    }

    protected static string|\UnitEnum|null $navigationGroup = 'Agent & Preise';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationLabel(): string
    {
        return 'Agent-Jobs';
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
            'index' => ListCrawlJobs::route('/'),
        ];
    }
}
