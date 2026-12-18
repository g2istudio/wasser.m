<?php

namespace App\Filament\Resources\ProductDrafts;

use App\Filament\Resources\ProductDrafts\Pages\ListProductDrafts;
use App\Filament\Resources\ProductDrafts\Schemas\ProductDraftForm;
use App\Filament\Resources\ProductDrafts\Tables\ProductDraftsTable;
use App\Models\ProductDraft;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ProductDraftResource extends Resource
{
    protected static ?string $model = ProductDraft::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    protected static string|\UnitEnum|null $navigationGroup = 'Agent & Preise';

    public static function form(Schema $schema): Schema
    {
        return ProductDraftForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductDraftsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductDrafts::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationLabel(): string
    {
        return 'Agent-Änderungen';
    }

    public static function getNavigationBadge(): ?string
    {
        $n = \App\Models\ProductDraft::where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }
}
