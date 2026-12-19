<?php

namespace App\Filament\Resources\DiscoveryBatches\Pages;

use App\Filament\Resources\DiscoveryBatches\DiscoveryBatchResource;
use Filament\Resources\Pages\EditRecord;

class EditDiscoveryBatch extends EditRecord
{
    protected static string $resource = DiscoveryBatchResource::class;

    public function getTitle(): string
    {
        return 'Partie '.$this->record->number.' – '.DiscoveryBatchResource::statusLabel($this->record->status);
    }

    protected function getHeaderActions(): array
    {
        return [DiscoveryBatchResource::approveAction()->after(fn () => $this->refreshFormData(['status', 'approved_at']))];
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
