<?php

namespace App\Filament\Resources\WaterRegions\Pages;

use App\Filament\Resources\WaterRegions\WaterRegionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWaterRegions extends ListRecords
{
    protected static string $resource = WaterRegionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
