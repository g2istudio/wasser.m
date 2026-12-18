<?php

namespace App\Filament\Resources\InstallerRequests\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class InstallerRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('status')->required()->options(['new' => 'Neu', 'forwarded' => 'Weitergeleitet', 'done' => 'Erledigt', 'spam' => 'Spam']),
            Select::make('installer_id')->label('Fachbetrieb')->relationship('installer', 'name')->searchable(),
            TextInput::make('name')->required(),
            TextInput::make('email')->email()->required(),
            TextInput::make('phone'),
            TextInput::make('plz')->required(),
            TextInput::make('need')->label('Anliegen'),
            Select::make('product_id')->label('Gerät')->relationship('product', 'name')->searchable(),
            Textarea::make('message')->rows(5)->columnSpanFull(),
        ]);
    }
}
