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
                    Select::make('status')->required()->default(Product::STATUS_PUBLISHED)->options(Product::STATUS_LABELS),
                    Toggle::make('featured'),
                    Textarea::make('summary')->rows(3)->columnSpanFull(),
                ]),
                Section::make('Preis & Quelle')->columns(3)->schema([
                    TextInput::make('price')->numeric()->prefix('€'),
                    TextInput::make('currency')->required()->default('EUR')->maxLength(3),
                    TextInput::make('rating')->disabled()->helperText('Wird aus den veröffentlichten Bewertungen berechnet.'),
                    TextInput::make('image')->helperText('assets/... oder https://...')->columnSpan(2),
                    TextInput::make('reviews_count')->disabled(),
                    TextInput::make('source_url')->url()->columnSpanFull(),
                ]),
                Section::make('Technische Daten')->schema([
                    KeyValue::make('specs')->keyLabel('Merkmal')->valueLabel('Wert')->reorderable(),
                ]),
                Section::make('Garantie, Eignung und Reinigungsleistung')->collapsible()->collapsed()->hiddenOn('create')
                    ->description('Nur Angaben des Herstellers. Leere Felder erscheinen als „keine Herstellerangabe“ und kommen in die Anfrage.')->schema([
                        \Filament\Schemas\Components\Grid::make(3)->schema([
                            TextInput::make('care.persons')->label('Haushaltsgröße (Personen)')->placeholder('1–4'),
                            TextInput::make('care.warranty')->label('Garantie')->placeholder('2 Jahre'),
                            TextInput::make('care.spare_parts')->label('Ersatzteile lieferbar')->placeholder('10 Jahre'),
                        ]),
                        \Filament\Schemas\Components\Grid::make(4)->schema(array_map(
                            fn (string $key) => TextInput::make('care.removes.'.$key)->label('Reduktion: '.\App\Support\Removal::SUBSTANCES[$key][0])->placeholder('bis zu 99 %'),
                            array_keys(\App\Support\Removal::SUBSTANCES))),
                        \Filament\Forms\Components\Repeater::make('care.videos')->label('Videos')->columns(3)->defaultItems(0)->schema([
                            TextInput::make('url')->label('Link')->url()->required(),
                            TextInput::make('title')->label('Titel'),
                            Select::make('type')->label('Thema')->options(array_map(fn ($t) => $t[0], \App\Support\Care::VIDEO_TYPES)),
                        ]),
                    ]),
                Section::make('Beim Hersteller anfragen')->collapsible()
                    ->description('Diese Angaben fehlen auf der Karte. Sie kommen in die Herstelleranfrage, sobald die Quellen geprüft sind.')
                    ->schema([
                        \Filament\Forms\Components\Placeholder::make('missing_list')->label('Fehlende Angaben')
                            ->content(fn (?Product $record) => $record && $record->missing_fields
                                ? implode(' · ', array_map(fn ($f) => \App\Support\MissingData::label($f), $record->missing_fields)) : 'Keine'),
                        \Filament\Forms\Components\DateTimePicker::make('sources_checked_at')->label('Herstellerseite und PDFs geprüft am'),
                        Select::make('missing_na')->label('Trifft auf dieses Gerät nicht zu')->multiple()->options(\App\Support\MissingData::options()),
                        Textarea::make('missing_note')->label('Zusätzliche Frage an den Hersteller')->rows(2)
                            ->helperText('Wird wörtlich in die Anfrage übernommen.'),
                    ]),
                Section::make('Zertifikate & Laborwerte')->description('Nur mit Quelle (Zertifikatsdatenbank, Prüfbericht).')->collapsible()->schema([
                    \Filament\Forms\Components\Repeater::make('extra.certificates')->label('Zertifikate')->columns(3)->defaultItems(0)
                        ->schema([
                            TextInput::make('name')->label('Norm / Zertifikat')->required()->placeholder('NSF/ANSI 58'),
                            TextInput::make('issuer')->label('Prüfstelle')->placeholder('NSF, IAPMO, TÜV …'),
                            TextInput::make('url')->label('Quelle')->url(),
                        ]),
                    \Filament\Forms\Components\Repeater::make('extra.lab_results')->label('Laborwerte')->columns(5)->defaultItems(0)
                        ->schema([
                            TextInput::make('parameter')->label('Parameter')->required()->placeholder('Blei'),
                            TextInput::make('result')->label('Ergebnis')->required()->placeholder('99,1 % Reduktion'),
                            TextInput::make('lab')->label('Labor'),
                            TextInput::make('date')->label('Datum'),
                            TextInput::make('url')->label('Quelle')->url(),
                        ]),
                ]),
            ]);
    }
}
