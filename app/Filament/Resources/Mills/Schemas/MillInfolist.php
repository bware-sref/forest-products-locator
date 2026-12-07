<?php

namespace App\Filament\Resources\Mills\Schemas;

use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Covers what MillCrudController::setupShowOperation() shows, grouped like the edit form's tabs.
 */
class MillInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Basic Information')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('mill_name')->label('Mill Name')->columnSpanFull(),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('year')->label('Year Established')->placeholder('—'),
                        TextEntry::make('size')->label('Mill Size')->placeholder('—'),
                        TextEntry::make('match_id')->label('Match ID'),
                    ]),

                Section::make('Contact Information')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('contact_name')->label('Contact Name')->placeholder('—'),
                        TextEntry::make('contact_title')->label('Contact Title')->placeholder('—'),
                        TextEntry::make('telephone')->placeholder('—'),
                        TextEntry::make('telephone_2')->label('Telephone 2')->placeholder('—'),
                        TextEntry::make('fax')->placeholder('—'),
                        TextEntry::make('email')->placeholder('—'),
                        TextEntry::make('email_2')->label('Email 2')->placeholder('—'),
                        TextEntry::make('web_site')->label('Website')->placeholder('—'),
                    ]),

                Section::make('Physical Address')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('physical_address')->label('Street Address')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('physical_city')->label('City')->placeholder('—'),
                        TextEntry::make('county.name')->label('County')->placeholder('—'),
                        TextEntry::make('state.name')->label('State')->placeholder('—'),
                        TextEntry::make('physical_zip')->label('Zip Code')->placeholder('—'),
                        TextEntry::make('latitude')->placeholder('—'),
                        TextEntry::make('longitude')->placeholder('—'),
                    ]),

                Section::make('Mailing Address')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('mailing_address')->label('Street Address')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('mailing_city')->label('City')->placeholder('—'),
                        TextEntry::make('mailingState.name')->label('State')->placeholder('—'),
                        TextEntry::make('mailing_zip')->label('Zip Code')->placeholder('—'),
                    ]),

                Section::make('Relationships')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('millTypes.name')->label('Mill Types')->badge()->placeholder('—'),
                        TextEntry::make('woodSpecies.name')->label('Wood Species')->badge()->placeholder('—'),
                    ]),

                Section::make('Extra')
                    ->collapsed()
                    ->schema([
                        KeyValueEntry::make('extended_attributes')->hiddenLabel()->placeholder('—'),
                    ]),
            ]);
    }
}
