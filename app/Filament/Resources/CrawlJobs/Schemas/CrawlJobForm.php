<?php

namespace App\Filament\Resources\CrawlJobs\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class CrawlJobForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('crawl_source_id')
                    ->numeric(),
                TextInput::make('status')
                    ->required()
                    ->default('queued'),
                Textarea::make('command')
                    ->required()
                    ->columnSpanFull(),
                DateTimePicker::make('started_at'),
                DateTimePicker::make('finished_at'),
                Textarea::make('stats')
                    ->columnSpanFull(),
                Textarea::make('log')
                    ->columnSpanFull(),
            ]);
    }
}
