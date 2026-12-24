<?php

namespace App\Filament\Brand\Resources\Products\Pages;

use App\Filament\Brand\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('Add a product'))];
    }

    /** Cards the import found but nobody published are often parts or duplicates: a tab of their own. */
    public function getTabs(): array
    {
        $found = ProductResource::getEloquentQuery()->where('status', Product::STATUS_REVIEW)->count();
        if (! $found) {
            return [];
        }

        return [
            'mine' => Tab::make(__('My products'))->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', Product::STATUS_REVIEW)),
            'found' => Tab::make(__('Found automatically'))->badge($found)->modifyQueryUsing(fn (Builder $query) => $query->where('status', Product::STATUS_REVIEW)),
        ];
    }
}
