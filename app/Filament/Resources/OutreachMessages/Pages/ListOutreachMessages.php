<?php

namespace App\Filament\Resources\OutreachMessages\Pages;

use App\Filament\Resources\OutreachMessages\OutreachMessageResource;
use Filament\Resources\Pages\ListRecords;

class ListOutreachMessages extends ListRecords
{
    protected static string $resource = OutreachMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
