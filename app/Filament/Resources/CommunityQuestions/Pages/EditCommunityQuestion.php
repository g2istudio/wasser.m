<?php

namespace App\Filament\Resources\CommunityQuestions\Pages;

use App\Filament\Resources\CommunityQuestions\CommunityQuestionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCommunityQuestion extends EditRecord
{
    protected static string $resource = CommunityQuestionResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
