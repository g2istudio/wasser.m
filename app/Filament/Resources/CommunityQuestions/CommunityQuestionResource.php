<?php

namespace App\Filament\Resources\CommunityQuestions;

use App\Filament\Resources\CommunityQuestions\Pages\EditCommunityQuestion;
use App\Filament\Resources\CommunityQuestions\Pages\ListCommunityQuestions;
use App\Models\CommunityAnswer;
use App\Models\CommunityQuestion;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Questions and answers of /community: approve, answer, reject. */
class CommunityQuestionResource extends Resource
{
    protected static ?string $model = CommunityQuestion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $modelLabel = 'Frage';

    protected static ?string $pluralModelLabel = 'Fragen & Antworten';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = CommunityQuestion::where('status', 'pending')->count() + CommunityAnswer::where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Frage')->required()->maxLength(160)->columnSpanFull(),
            Textarea::make('body')->label('Einzelheiten')->rows(4)->columnSpanFull(),
            Select::make('status')->options(CommunityQuestion::STATUS_LABELS)->required(),
            Select::make('product_id')->label('Gerät')->relationship('product', 'name')->searchable(),
            TextInput::make('author')->label('Name')->maxLength(60)->placeholder('Anonym'),
            Select::make('locale')->label('Sprache')->options(['de' => 'Deutsch', 'en' => 'Englisch'])->required(),
            Repeater::make('answers')->label('Antworten')->relationship()->columnSpanFull()->columns(3)->defaultItems(0)->addActionLabel('Antwort schreiben')->schema([
                Textarea::make('body')->label('Antwort')->required()->rows(4)->columnSpanFull(),
                Select::make('status')->options(CommunityQuestion::STATUS_LABELS)->default('approved')->required(),
                TextInput::make('author')->label('Name')->maxLength(60)->placeholder('Anonym'),
                Toggle::make('editorial')->label('Antwort von WASSER.MARKET')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Eingang')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('title')->label('Frage')->searchable()->wrap()->description(fn (CommunityQuestion $r) => \Illuminate\Support\Str::limit((string) $r->body, 140)),
                TextColumn::make('author')->label('Name')->placeholder('Anonym'),
                TextColumn::make('product.name')->label('Gerät')->toggleable(),
                TextColumn::make('public_answers_count')->label('Antworten')->counts('publicAnswers'),
                TextColumn::make('open_answers')->label('Neue Antworten')->badge()->color('warning')
                    ->state(fn (CommunityQuestion $r) => $r->answers()->where('status', 'pending')->count() ?: null),
                TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => CommunityQuestion::STATUS_LABELS[$state] ?? $state)
                    ->colors(['warning' => 'pending', 'success' => 'approved', 'danger' => 'rejected']),
            ])
            ->filters([
                SelectFilter::make('status')->options(CommunityQuestion::STATUS_LABELS),
                Filter::make('open')->label('Mit neuen Antworten')->query(fn ($query) => $query->whereHas('answers', fn ($q) => $q->where('status', 'pending'))),
            ])
            ->recordActions([
                Action::make('approve')->label('Veröffentlichen')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (CommunityQuestion $r) => $r->status !== 'approved')->action(fn (CommunityQuestion $r) => $r->update(['status' => 'approved'])),
                Action::make('reject')->label('Ablehnen')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (CommunityQuestion $r) => $r->status !== 'rejected')->action(fn (CommunityQuestion $r) => $r->update(['status' => 'rejected'])),
                EditAction::make()->label('Antworten'),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCommunityQuestions::route('/'), 'edit' => EditCommunityQuestion::route('/{record}/edit')];
    }
}
