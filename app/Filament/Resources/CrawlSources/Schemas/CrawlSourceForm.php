<?php

namespace App\Filament\Resources\CrawlSources\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class CrawlSourceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('Name')->required(),
                Select::make('brand_id')->label('Marke')
                    ->relationship('brand', 'name')->searchable()->preload(),
                Select::make('kind')->label('Typ')->required()->default('domain')
                    ->options([
                        'domain' => 'Hersteller-Domain (Agent sucht Produkte)',
                        'sitemap' => 'Sitemap',
                        'feed' => 'Produkt-Feed',
                        'product_url' => 'Einzelne Produktseite',
                        'search' => 'Websuche (Suchbegriff)',
                    ]),
                TextInput::make('url')->label('URL / Suchbegriff')->maxLength(2048),
                TextInput::make('frequency_hours')->label('Intervall (Stunden)')
                    ->required()->numeric()->minValue(1)->default(168),
                TextInput::make('priority')->label('Priorität (1 = hoch)')
                    ->required()->numeric()->minValue(1)->maxValue(10)->default(5),
                Toggle::make('active')->label('Aktiv')->default(true),
                Textarea::make('last_message')->label('Letzte Meldung')->disabled()->columnSpanFull(),
                Textarea::make('notes')->label('Notizen')->columnSpanFull(),
            ]);
    }
}
