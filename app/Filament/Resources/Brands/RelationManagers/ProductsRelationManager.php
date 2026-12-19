<?php

namespace App\Filament\Resources\Brands\RelationManagers;

use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    protected static ?string $title = 'Systeme';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                ImageColumn::make('image')->label('')->getStateUsing(fn (Product $r) => $r->imageUrl())->square(),
                TextColumn::make('name')->searchable()->weight('bold'),
                TextColumn::make('category_label')->label('Kategorie'),
                TextColumn::make('price')->label('Preis')->money(fn (Product $r) => $r->currency ?: 'EUR'),
                TextColumn::make('replacement_filters_count')->label('Ersatzfilter')->counts('replacementFilters'),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'published' ? 'success' : 'warning'),
            ])
            ->recordActions([
                Action::make('view')->label('Ansehen')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Product $r) => $r->url())->openUrlInNewTab(),
                Action::make('edit')->label('Bearbeiten')->icon('heroicon-o-pencil-square')
                    ->url(fn (Product $r) => url('/admin/products/'.$r->id.'/edit')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publish')->label('Veröffentlichen')->requiresConfirmation()
                        ->action(fn (Collection $records) => $records->each->update(['status' => Product::STATUS_PUBLISHED])),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
