<?php

namespace App\Filament\Resources\Reviews\Schemas;

use App\Models\Review;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\ImageEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ReviewForm
{
    public static function configure(Schema $schema): Schema
    {
        $external = fn (?Review $record): bool => (bool) $record?->isExternal();
        $own = fn (?Review $record): bool => ! $record?->isExternal();

        return $schema
            ->components([
                Section::make('Von einer anderen Seite')->columns(2)->columnSpanFull()->visible($external)
                    ->description('Gezeigt wird die englische Übersetzung, falls eingetragen, sonst der Originaltext, ohne ihn unsere Zusammenfassung. Sterne zählen nach der Freigabe zur Gesamtnote des Produkts.')->schema([
                        TextInput::make('source_name')->label('Quelle')->required(),
                        TextInput::make('source_url')->label('Original')->url()->required()->maxLength(700)
                            ->suffixAction(Action::make('open')->icon('heroicon-o-arrow-top-right-on-square')
                                ->url(fn (?Review $record) => $record?->source_url, true)),
                        TextInput::make('source_author')->label('Verfasser im Original')->helperText('Nur hier sichtbar, um nach der Erlaubnis zu fragen.'),
                        DatePicker::make('source_date')->label('Datum im Original'),
                        ImageEntry::make('source_photo_urls')->label('Fotos des Verfassers')->columnSpanFull()->imageHeight(220)
                            ->state(fn (?Review $record) => $record?->sourcePhotoUrls() ?? [])->checkFileExistence(false)
                            ->visible(fn (?Review $record) => (bool) $record?->sourcePhotoPaths()),
                        Toggle::make('photo_permission')->label('Erlaubnis für die Fotos liegt vor')
                            ->helperText('Erst dann erscheinen die Fotos zusammen mit der freigegebenen Bewertung. Ohne Erlaubnis erscheint nur der Text.')
                            ->visible(fn (?Review $record) => (bool) $record?->sourcePhotoPaths()),
                        TextInput::make('photo_credit')->label('Bildnachweis (öffentlich, falls gewünscht)')
                            ->visible(fn (?Review $record) => (bool) $record?->sourcePhotoPaths()),
                    ]),
                Section::make('Bewertung')->columns(2)->columnSpanFull()->schema([
                    Select::make('product_id')->label('Produkt')->relationship('product', 'name')->searchable()->required(),
                    Select::make('status')->required()->default('pending')
                        ->options(['pending' => 'Wartet auf Prüfung', 'approved' => 'Veröffentlicht', 'rejected' => 'Abgelehnt']),
                    TextInput::make('author')->label('Name')->required(),
                    TextInput::make('rating')->label('Sterne')->required($own)->numeric()->minValue(1)->maxValue(5),
                    TextInput::make('title')->label('Titel'),
                    TextInput::make('country')->label('Land'),
                    Textarea::make('original_body')->label('Originaltext')->rows(7)->columnSpanFull()->visible($external),
                    TextInput::make('translated_title')->label('Titel auf Englisch (übersetzt)')->maxLength(255)->columnSpanFull()->visible($external),
                    Textarea::make('translated_body')->label('Übersetzung ins Englische (vollständig)')->rows(7)->columnSpanFull()->visible($external)
                        ->helperText('Wenn hier etwas steht, zeigt die Seite diesen Text statt des Originals.'),
                    Textarea::make('body')->label(fn (?Review $record) => $record?->isExternal() ? 'Unsere Zusammenfassung' : 'Text')->rows(5)->columnSpanFull(),
                    Textarea::make('body_en')->label('Unsere Zusammenfassung (Englisch)')->rows(5)->columnSpanFull()->visible($external),
                    TagsInput::make('pros')->label('Vorteile'),
                    TagsInput::make('cons')->label('Nachteile'),
                    KeyValue::make('scores')->label('Einzelbewertungen (1–5)')->columnSpanFull(),
                    FileUpload::make('photos')->label('Fotos')->multiple()->maxFiles(3)->image()
                        ->disk('public')->directory('reviews')->columnSpanFull()->visible($own),
                ]),
                Section::make('Kauf & Hilfreich')->columns(2)->columnSpanFull()->visible($own)->schema([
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
