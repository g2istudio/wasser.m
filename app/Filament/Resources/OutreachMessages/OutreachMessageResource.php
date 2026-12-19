<?php

namespace App\Filament\Resources\OutreachMessages;

use App\Filament\Resources\OutreachMessages\Pages\EditOutreachMessage;
use App\Filament\Resources\OutreachMessages\Pages\ListOutreachMessages;
use App\Filament\Resources\OutreachMessages\Schemas\OutreachMessageForm;
use App\Filament\Resources\OutreachMessages\Tables\OutreachMessagesTable;
use App\Models\OutreachMessage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class OutreachMessageResource extends Resource
{
    protected static ?string $model = OutreachMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|\UnitEnum|null $navigationGroup = 'Agent & Preise';

    public static function getNavigationLabel(): string
    {
        return 'Herstelleranfragen';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = \App\Models\OutreachMessage::where('status', 'draft')->count();

        return $n ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        return OutreachMessageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OutreachMessagesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOutreachMessages::route('/'),
            'edit' => EditOutreachMessage::route('/{record}/edit'),
        ];
    }
}
