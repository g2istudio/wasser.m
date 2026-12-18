<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Models\Product;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Produkt')->columns(2)->schema([
                    TextInput::make('name')->required(),
                    TextInput::make('slug')->required()->unique(ignoreRecord: true)
                        ->helperText('URL: /products/{slug}. Nach Veröffentlichung nicht mehr ändern.'),
                    Select::make('brand_id')->relationship('brand', 'name')->searchable()->preload()
                        ->live()->afterStateUpdated(fn ($state, $set) => $set('brand_name', \App\Models\Brand::find($state)?->name)),
                    TextInput::make('brand_name')->required(),
                    Select::make('category_id')->relationship('category', 'name_de'),
                    TextInput::make('category_label')->helperText('Kategorie-Bezeichnung wie auf der Website'),
                    Select::make('status')->required()->default(Product::STATUS_PUBLISHED)->options([
                        Product::STATUS_PUBLISHED => 'Veröffentlicht',
                        Product::STATUS_REVIEW => 'In Prüfung',
                    ]),
                    Toggle::make('featured'),
                    Textarea::make('summary')->rows(3)->columnSpanFull(),
                ]),
                Section::make('Preis & Quelle')->columns(3)->schema([
                    TextInput::make('price')->numeric()->prefix('€'),
                    TextInput::make('currency')->required()->default('EUR')->maxLength(3),
                    TextInput::make('rating')->numeric()->minValue(0)->maxValue(5),
                    TextInput::make('image')->helperText('assets/... oder https://...')->columnSpan(2),
                    TextInput::make('reviews_count')->numeric()->default(0),
                    TextInput::make('source_url')->url()->columnSpanFull(),
                ]),
                Section::make('Technische Daten')->schema([
                    KeyValue::make('specs')->keyLabel('Merkmal')->valueLabel('Wert')->reorderable(),
                ]),
            ]);
    }
}
