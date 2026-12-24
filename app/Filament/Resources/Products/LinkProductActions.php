<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\LinkChecks\LinkCheckResource;
use App\Models\LinkCheck;
use App\Models\Product;
use App\Services\LinkCompare\LinkPublisher;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;

/** Decisions on products that came from a visitor's link and are public but not confirmed yet (yellow rows). */
class LinkProductActions
{
    /** @return list<Action> */
    public static function make(): array
    {
        $open = fn (Product $record) => $record->needs_check;

        return [
            Action::make('linkApprove')->label('Freigeben')->icon('heroicon-o-check')->color('success')->visible($open)
                ->action(fn (Product $record) => app(LinkPublisher::class)->approve($record)),
            Action::make('linkSource')->label('Quelle und Zitate')->icon('heroicon-o-magnifying-glass')->color('gray')->visible($open)
                ->modalHeading(fn (Product $record) => $record->fullName())->modalSubmitAction(false)->modalCancelActionLabel('Schließen')
                ->modalContent(fn (Product $record) => ($check = LinkCheck::where('product_id', $record->id)->first()) ? LinkCheckResource::details($check) : null),
            Action::make('linkDuplicate')->label('Dublette von …')->icon('heroicon-o-document-duplicate')->color('gray')->visible($open)
                ->schema([Select::make('original')->label('Dieses Produkt gibt es schon als')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search, Product $record) => Product::whereKeyNot($record->id)
                        ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('brand_name', 'like', "%{$search}%"))->limit(30)->get()
                        ->mapWithKeys(fn (Product $p) => [$p->id => $p->fullName()])->all())
                    ->getOptionLabelUsing(fn ($value) => Product::find($value)?->fullName())])
                ->action(fn (Product $record, array $data) => app(LinkPublisher::class)->reject($record, Product::findOrFail($data['original']))),
            Action::make('linkReject')->label('Ablehnen')->icon('heroicon-o-x-mark')->color('danger')->visible($open)->requiresConfirmation()
                ->modalDescription('Das Produkt verschwindet von der Website. Derselbe Link wird nicht wieder automatisch veröffentlicht.')
                ->action(fn (Product $record) => app(LinkPublisher::class)->reject($record)),
        ];
    }
}
