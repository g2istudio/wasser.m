<?php

namespace App\Filament\Resources\InstallerRequests\Pages;

use App\Filament\Resources\InstallerRequests\InstallerRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListInstallerRequests extends ListRecords
{
    protected static string $resource = InstallerRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
