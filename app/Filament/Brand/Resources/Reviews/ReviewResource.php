<?php

namespace App\Filament\Brand\Resources\Reviews;

use App\Models\Review;
use App\Support\BrandText;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Published reviews of the account's own products; the brand can only add, change or remove its reply. */
class ReviewResource extends Resource
{
    protected static ?string $model = Review::class;

    protected static ?string $slug = 'reviews';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 2;

    protected static bool $isGloballySearchable = false;

    public static function getModelLabel(): string
    {
        return __('Review');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Reviews');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->approved()->with('product')
            ->whereHas('product', fn ($q) => $q->whereIn('brand_id', auth()->user()?->brandIds() ?? []));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->whereNull('brand_reply')->count();

        return $n ? (string) $n : null;
    }

    public static function canViewAny(): bool
    {
        return (auth()->user()?->brandIds() ?? []) !== [];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading(__('No reviews yet'))
            ->columns([
                TextColumn::make('product.name')->label(__('Product'))->searchable()->wrap()->url(fn (Review $r) => $r->product->url())->openUrlInNewTab(),
                TextColumn::make('rating')->label(__('Stars'))->formatStateUsing(fn ($state) => str_repeat('★', (int) $state))->placeholder('–')->sortable(),
                TextColumn::make('body')->formatStateUsing(fn ($state, Review $r) => $r->translated_body ?: $r->original_body ?: $state)->label(__('Review'))->wrap()->searchable()->description(fn (Review $r) => $r->author.' · '.($r->source_date ?? $r->created_at)?->format('d.m.Y')),
                TextColumn::make('brand_reply')->label(__('Your reply'))->wrap()->placeholder(__('No reply yet')),
            ])
            ->filters([
                TernaryFilter::make('replied')->label(__('Your reply'))->attribute('brand_reply')->nullable()
                    ->trueLabel(__('Answered'))->falseLabel(__('Without a reply')),
            ])
            ->recordActions([
                Action::make('reply')->label(fn (Review $record) => $record->brand_reply ? __('Change reply') : __('Reply'))
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->modalDescription(fn (Review $record) => '„'.($record->translated_body ?: $record->original_body ?: $record->body).'“')
                    ->fillForm(fn (Review $record) => ['text' => $record->brand_reply])
                    ->schema([
                        Textarea::make('text')->label(__('Your public reply'))->required()->minLength(3)->maxLength(2000)->rows(6)
                            ->helperText(__('It appears below the review, signed with your brand name.')),
                    ])
                    ->action(function (Review $record, array $data) {
                        $record->update(['brand_reply' => BrandText::clean($data['text']), 'brand_reply_author' => $record->product->brand_name, 'brand_reply_at' => now()]);
                        Notification::make()->title(__('Your reply is online.'))->success()->send();
                    }),
                Action::make('deleteReply')->label(__('Delete reply'))->color('danger')->icon('heroicon-o-trash')->requiresConfirmation()
                    ->visible(fn (Review $record) => (bool) $record->brand_reply)
                    ->action(fn (Review $record) => $record->update(['brand_reply' => null, 'brand_reply_author' => null, 'brand_reply_at' => null])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListReviews::route('/')];
    }
}
