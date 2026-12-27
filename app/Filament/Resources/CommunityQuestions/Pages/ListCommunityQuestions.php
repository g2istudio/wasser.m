<?php

namespace App\Filament\Resources\CommunityQuestions\Pages;

use App\Filament\Resources\CommunityQuestions\CommunityQuestionResource;
use Filament\Resources\Pages\ListRecords;

class ListCommunityQuestions extends ListRecords
{
    protected static string $resource = CommunityQuestionResource::class;
}
