<?php

namespace App\Filament\Resources\Brands\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class BrandForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('slug')
                    ->required(),
                TextInput::make('name')
                    ->required(),
                TextInput::make('country'),
                TextInput::make('founded')
                    ->numeric(),
                TextInput::make('website')
                    ->url(),
                TextInput::make('group'),
                TextInput::make('contact_email')->label('E-Mail für Datenanfragen')->email(),
                TextInput::make('contact_source')->label('Quelle der Adresse')->url(),
                \Filament\Forms\Components\Toggle::make('outreach_opt_out')->label('Keine Datenanfragen senden'),
                Textarea::make('description_de')
                    ->columnSpanFull(),
                Textarea::make('description_en')
                    ->columnSpanFull(),
                TextInput::make('rating')
                    ->numeric(),
                TextInput::make('logo'),
                Textarea::make('extra')
                    ->columnSpanFull(),
            ]);
    }
}
