<?php

namespace App\Filament\Brand\Resources\Brands\Pages;

use App\Filament\Brand\Resources\Brands\BrandResource;
use Filament\Resources\Pages\ListRecords;

class ListBrands extends ListRecords
{
    protected static string $resource = BrandResource::class;

    /** Most accounts have one brand: go straight to its form. */
    public function mount(): void
    {
        parent::mount();
        $ids = auth()->user()->brandIds();
        if (count($ids) === 1) {
            $this->redirect(BrandResource::getUrl('edit', ['record' => $ids[0]]));
        }
    }
}
