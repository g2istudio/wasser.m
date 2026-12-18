<?php

namespace App\Filament\Resources\Installers\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class InstallerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Betrieb')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->required(),
                TextInput::make('slug')->required()->unique(ignoreRecord: true),
                TextInput::make('type')->label('Art des Betriebs'),
                Select::make('status')->required()->default('pending')
                    ->options(['pending' => 'Wartet auf Prüfung', 'published' => 'Veröffentlicht', 'rejected' => 'Abgelehnt']),
                Toggle::make('verified')->label('Geprüft (Anfragen werden direkt weitergeleitet)'),
                Toggle::make('sample')->label('Musterprofil'),
                Textarea::make('about')->label('Beschreibung')->rows(4)->columnSpanFull(),
                FileUpload::make('image')->label('Bild')->image()->disk('public')->directory('installers')->columnSpanFull(),
            ]),
            Section::make('Einsatzgebiet')->columns(2)->columnSpanFull()->schema([
                TextInput::make('city')->label('Stadt'),
                TextInput::make('region')->label('Region'),
                TagsInput::make('plz_prefixes')->label('PLZ-Gebiete (Präfixe)')->placeholder('z. B. 60'),
                TextInput::make('radius_km')->label('Umkreis km')->numeric(),
                TextInput::make('area')->label('Orte (Text)')->columnSpanFull(),
                TagsInput::make('specialties')->label('Spezialisierungen')->columnSpanFull(),
            ]),
            Section::make('Leistungen & Kontakt')->columns(2)->columnSpanFull()->schema([
                Repeater::make('services')->label('Leistungen')->columnSpanFull()->columns(2)
                    ->schema([TextInput::make('name')->required(), TextInput::make('price')->label('Preis (z. B. ab 149 €)')]),
                TextInput::make('price_note')->label('Hinweis zu Preisen')->columnSpanFull(),
                TextInput::make('email')->email(),
                TextInput::make('phone'),
                TextInput::make('website')->url(),
                TextInput::make('hours')->label('Öffnungszeiten'),
                TextInput::make('rating')->numeric()->minValue(0)->maxValue(5),
                TextInput::make('reviews_count')->numeric()->default(0),
            ]),
        ]);
    }
}
