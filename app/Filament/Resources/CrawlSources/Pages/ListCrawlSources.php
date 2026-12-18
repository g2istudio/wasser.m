<?php

namespace App\Filament\Resources\CrawlSources\Pages;

use App\Filament\Resources\CrawlSources\CrawlSourceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCrawlSources extends ListRecords
{
    protected static string $resource = CrawlSourceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
