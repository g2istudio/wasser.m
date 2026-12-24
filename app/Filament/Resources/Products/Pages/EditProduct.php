<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...\App\Filament\Resources\Products\LinkProductActions::make(),
            DeleteAction::make(),
        ];
    }

    /** The form edits only some keys of `extra` and `care`; keep the rest (compare card, agent data, …). */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (array_key_exists('extra', $data)) {
            $data['extra'] = array_merge($this->record->extra ?? [], (array) $data['extra']);
        }

        if (array_key_exists('care', $data)) {
            $care = array_merge($this->record->care ?? [], (array) $data['care']);
            $care['removes'] = array_filter((array) ($care['removes'] ?? []), 'filled');
            $data['care'] = array_filter($care, 'filled') ?: null;
        }

        return $data;
    }
}
