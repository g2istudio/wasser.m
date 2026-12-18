<?php

namespace App\Filament\Resources\Reviews\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ReviewForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Bewertung')->columns(2)->columnSpanFull()->schema([
                    Select::make('product_id')->label('Produkt')->relationship('product', 'name')->searchable()->required(),
                    Select::make('status')->required()->default('pending')
                        ->options(['pending' => 'Wartet auf Prüfung', 'approved' => 'Veröffentlicht', 'rejected' => 'Abgelehnt']),
                    TextInput::make('author')->label('Name')->required(),
                    TextInput::make('rating')->label('Sterne')->required()->numeric()->minValue(1)->maxValue(5),
                    TextInput::make('title')->label('Titel'),
                    TextInput::make('country')->label('Land'),
                    Textarea::make('body')->label('Text')->rows(5)->columnSpanFull(),
                    TagsInput::make('pros')->label('Vorteile'),
                    TagsInput::make('cons')->label('Nachteile'),
                    KeyValue::make('scores')->label('Einzelbewertungen (1–5)')->columnSpanFull(),
                    FileUpload::make('photos')->label('Fotos')->multiple()->maxFiles(3)->image()
                        ->disk('public')->directory('reviews')->columnSpanFull(),
                ]),
                Section::make('Kauf & Hilfreich')->columns(2)->columnSpanFull()->schema([
                    Toggle::make('verified')->label('Verifizierter Kauf')
                        ->helperText('Nur setzen, wenn ein Kaufbeleg geprüft wurde.'),
                    TextInput::make('purchase_note')->label('Angaben zum Kauf (vom Autor)'),
                    TextInput::make('helpful')->label('Hilfreich-Stimmen')->numeric()->default(0),
                    TextInput::make('locale')->label('Sprache'),
                ]),
                Section::make('Antwort des Herstellers')->columns(2)->columnSpanFull()->schema([
                    Textarea::make('brand_reply')->label('Antwort')->rows(4)->columnSpanFull(),
                    TextInput::make('brand_reply_author')->label('Antwort von (z. B. „BWT Kundenservice“)'),
                    DateTimePicker::make('brand_reply_at')->label('Datum')->default(now()),
                ]),
            ]);
    }
}
