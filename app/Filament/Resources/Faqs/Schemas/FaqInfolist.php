<?php

namespace App\Filament\Resources\Faqs\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class FaqInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextEntry::make('question'),
                TextEntry::make('answer')->html(),
                TextEntry::make('slug'),
                TextEntry::make('order')->label('Sort Weight'),
                TextEntry::make('published_at')->label('Publish At')->dateTime(),
                TextEntry::make('unpublished_at')->label('Unpublish At')->dateTime()->placeholder('—'),
            ]);
    }
}
