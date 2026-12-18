<?php

namespace App\Filament\Resources\Reviews\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ReviewForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('legacy_id'),
                Select::make('product_id')
                    ->relationship('product', 'name')
                    ->required(),
                TextInput::make('author')
                    ->required(),
                TextInput::make('country'),
                TextInput::make('rating')
                    ->required()
                    ->numeric(),
                TextInput::make('title'),
                Textarea::make('body')
                    ->columnSpanFull(),
                TextInput::make('helpful')
                    ->required()
                    ->numeric()
                    ->default(0),
                Toggle::make('verified')
                    ->required(),
                TextInput::make('status')
                    ->required()
                    ->default('pending'),
                TextInput::make('ip_hash'),
                Textarea::make('scores')
                    ->columnSpanFull(),
                Textarea::make('pros')
                    ->columnSpanFull(),
                Textarea::make('cons')
                    ->columnSpanFull(),
                TextInput::make('locale'),
            ]);
    }
}
