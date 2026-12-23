<?php

namespace App\Filament\Brand\Resources\Reviews\Pages;

use App\Filament\Brand\Resources\Reviews\ReviewResource;
use Filament\Resources\Pages\ListRecords;

class ListReviews extends ListRecords
{
    protected static string $resource = ReviewResource::class;
}
