<?php

namespace App\Filament\Brand\Resources\Brands\Pages;

use App\Filament\Brand\Resources\Brands\BrandResource;
use App\Models\Brand;
use App\Services\BrandCatalog;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditBrand extends EditRecord
{
    protected static string $resource = BrandResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label(__('View'))->color('gray')->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (Brand $record) => url('brands/'.$record->slug))->openUrlInNewTab()
                ->visible(fn (Brand $record) => $record->products()->published()->exists()),
        ];
    }

    /** Only the editable fields leave the server; the brand row also holds admin-only contact data. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return array_intersect_key($data, array_flip(['description_de', 'description_en', 'website', 'country', 'founded']));
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        app(BrandCatalog::class)->updateBrand($record, $data, auth()->user());

        return $record;
    }

    /** Load the page again: it shows the stored state and empties the upload field. */
    protected function getRedirectUrl(): ?string
    {
        return BrandResource::getUrl('edit', ['record' => $this->record]);
    }
}
