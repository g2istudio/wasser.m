<?php

namespace App\Filament\Resources\OutreachMessages\Pages;

use App\Filament\Resources\OutreachMessages\OutreachMessageResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditOutreachMessage extends EditRecord
{
    protected static string $resource = OutreachMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
