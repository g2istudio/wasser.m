<?php

namespace App\Filament\Resources\WaterRegions\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class WaterRegionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('plz_prefix')->label('PLZ oder PLZ-Präfix')->required()->maxLength(5)->regex('/^\d{1,5}$/')
                ->helperText('Spezifischster Eintrag gewinnt: 10115 vor 101 vor 10.'),
            TextInput::make('city')->label('Ort / Gebiet'),
            TextInput::make('supplier')->label('Wasserversorger'),
            TextInput::make('source_url')->label('Quelle (Trinkwasseranalyse)')->url()->required(),
            TextInput::make('hardness_min_dh')->label('Härte min °dH')->numeric(),
            TextInput::make('hardness_max_dh')->label('Härte max °dH')->numeric(),
            TextInput::make('nitrate_mg_l')->label('Nitrat mg/l')->numeric(),
            TextInput::make('sodium_mg_l')->label('Natrium mg/l')->numeric(),
            TextInput::make('chloride_mg_l')->label('Chlorid mg/l')->numeric(),
            DatePicker::make('measured_on')->label('Stand der Analyse'),
            Toggle::make('verified')->label('Geprüft (öffentlich anzeigen)'),
            Textarea::make('notes')->label('Notizen')->columnSpanFull(),
        ]);
    }
}
