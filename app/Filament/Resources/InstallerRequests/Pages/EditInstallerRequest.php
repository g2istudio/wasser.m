<?php

namespace App\Filament\Resources\InstallerRequests\Pages;

use App\Filament\Resources\InstallerRequests\InstallerRequestResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditInstallerRequest extends EditRecord
{
    protected static string $resource = InstallerRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
