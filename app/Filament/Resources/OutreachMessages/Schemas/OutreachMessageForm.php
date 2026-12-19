<?php

namespace App\Filament\Resources\OutreachMessages\Schemas;

use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class OutreachMessageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Placeholder::make('brand')->label('Marke')->content(fn ($record) => $record?->brand?->name),
            Placeholder::make('status')->content(fn ($record) => $record?->status),
            TextInput::make('to_email')->label('An')->email()->required(),
            TextInput::make('subject')->label('Betreff')->required()->columnSpanFull(),
            Textarea::make('body')->label('Text')->rows(22)->required()->columnSpanFull(),
            Textarea::make('reply_excerpt')->label('Antwort (Auszug)')->rows(6)->disabled()->columnSpanFull()
                ->visible(fn ($record) => (bool) $record?->reply_excerpt),
            Textarea::make('error')->label('Fehler')->disabled()->columnSpanFull()->visible(fn ($record) => (bool) $record?->error),
        ]);
    }
}
