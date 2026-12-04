<?php

namespace App\Filament\Resources\Faqs\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class FaqForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('question')
                    ->required()
                    ->maxLength(255),

                // Replaces the CKEditor field; slug is still set by Faq::saving().
                RichEditor::make('answer')
                    ->required(),

                TextInput::make('order')
                    ->label('Sort Weight')
                    ->numeric()
                    ->integer(),

                DateTimePicker::make('published_at')
                    ->label('Publish At')
                    ->helperText('Specify a date to publish in the future; leave blank to publish immediately.')
                    ->live(),

                // Replaces public/assets/js/admin/forms/faqs.js
                DateTimePicker::make('unpublished_at')
                    ->label('Unpublish At')
                    ->helperText('Specify a date to unpublish in the future; leave blank to remain published indefinitely.')
                    ->after('published_at')
                    ->visible(fn (Get $get): bool => filled($get('published_at'))),
            ]);
    }
}
