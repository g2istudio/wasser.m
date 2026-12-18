<?php

namespace App\Filament\Resources\PriceAlerts\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class PriceAlertForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('product_id')
                    ->relationship('product', 'name')
                    ->required(),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required(),
                TextInput::make('target_price')
                    ->numeric()
                    ->prefix('$'),
                TextInput::make('price_at_signup')
                    ->numeric(),
                TextInput::make('locale')
                    ->required()
                    ->default('de'),
                TextInput::make('token')
                    ->required(),
                DateTimePicker::make('confirmed_at'),
                DateTimePicker::make('notified_at'),
            ]);
    }
}
