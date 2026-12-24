<?php

namespace App\Filament\Brand\Resources\Products\Pages;

use App\Filament\Brand\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\BrandCatalog;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected static bool $canCreateAnother = false;

    protected bool $asDraft = false;

    public function saveDraft(): void
    {
        $this->asDraft = true;
        $this->create();
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction()->label(__('Submit for approval')),
            Action::make('saveDraft')->label(__('Save as draft'))->color('gray')->action('saveDraft'),
            $this->getCancelFormAction(),
        ];
    }

    protected function handleRecordCreation(array $data): Model
    {
        $data['brand_id'] ??= auth()->user()->brandIds()[0] ?? 0;

        return app(BrandCatalog::class)->create($data, auth()->user(), ! $this->asDraft);
    }

    protected function getRedirectUrl(): string
    {
        return ProductResource::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->record->status === Product::STATUS_DRAFT ? __('Draft saved.') : __('Submitted. We will check the product.');
    }
}
