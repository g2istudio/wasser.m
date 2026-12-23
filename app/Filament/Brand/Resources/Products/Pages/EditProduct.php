<?php

namespace App\Filament\Brand\Resources\Products\Pages;

use App\Filament\Brand\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\BrandCatalog;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        $note = $this->record->review_note ? __('Please correct').': '.$this->record->review_note : null;

        return $note ?? match ($this->record->status) {
            Product::STATUS_PUBLISHED => __('This product is public. Changes appear on the website as soon as you save.'),
            Product::STATUS_SUBMITTED => __('We are checking this product. You can still change it.'),
            default => __('This product is not public.'),
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            ProductResource::viewAction(),
            ProductResource::submitAction(),
            Action::make('withdraw')->label(__('Take offline'))->color('danger')->icon('heroicon-o-eye-slash')
                ->visible(fn (Product $record) => $record->status === Product::STATUS_PUBLISHED)
                ->requiresConfirmation()->modalDescription(__('The product disappears from the website. You can put it back online at any time.'))
                ->action(fn (Product $record) => app(BrandCatalog::class)->withdraw($record, auth()->user())),
            Action::make('restore')->label(__('Put back online'))->color('success')->icon('heroicon-o-eye')
                ->visible(fn (Product $record) => $record->status === Product::STATUS_WITHDRAWN)
                ->action(fn (Product $record) => app(BrandCatalog::class)->restore($record, auth()->user())),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return app(BrandCatalog::class)->toForm($this->record);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(BrandCatalog::class)->update($record, $data, auth()->user());
    }

    /** Load the page again: it shows the stored state and empties the upload field. */
    protected function getRedirectUrl(): ?string
    {
        return ProductResource::getUrl('edit', ['record' => $this->record]);
    }
}
