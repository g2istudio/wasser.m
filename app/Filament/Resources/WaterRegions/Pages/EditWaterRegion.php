<?php

namespace App\Filament\Resources\WaterRegions\Pages;

use App\Filament\Resources\WaterRegions\WaterRegionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditWaterRegion extends EditRecord
{
    protected static string $resource = WaterRegionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
