<?php

namespace App\Filament\Resources\Mills\Schemas;

use App\Enums\PublicationStatus;
use App\Filament\Resources\Mills\MillResource;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * Same fields and tabs as MillCrudController::setupCreateOperation().
 * Differences: mill_name is required (MillRequest has no rules), and coordinates must be in range.
 */
class MillForm
{
    public static function configure(Schema $schema): Schema
    {
        $agentStateId = MillResource::agentStateId();

        return $schema
            ->columns(1)
            ->components([
                TextInput::make('mill_name')
                    ->label('Mill Name')
                    ->required()
                    ->maxLength(255),

                Tabs::make('Mill')
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make('Basic Information')
                            ->columns(2)
                            ->schema([
                                TextInput::make('year')->label('Year Established'),
                                TextInput::make('size')->label('Mill Size'),
                                Select::make('status')
                                    ->options(PublicationStatus::class)
                                    ->default(PublicationStatus::Approved)
                                    ->required()
                                    ->helperText('Hide a mill without deleting it by setting its publication status to "Pending"'),
                            ]),

                        Tab::make('Physical Address')
                            ->columns(2)
                            ->schema([
                                TextInput::make('physical_address')->label('Street Address')->columnSpanFull(),
                                TextInput::make('physical_city')->label('City'),
                                Select::make('state_id')
                                    ->label('State')
                                    ->relationship(
                                        'state',
                                        'name',
                                        modifyQueryUsing: fn (Builder $query) => $agentStateId !== null
                                            ? $query->whereKey($agentStateId)
                                            : $query->orderBy('name'),
                                    )
                                    ->searchable()
                                    ->preload()
                                    ->default($agentStateId)
                                    ->disabled($agentStateId !== null),
                                TextInput::make('physical_zip')->label('Zip Code'),
                                TextInput::make('latitude')
                                    ->numeric()
                                    ->minValue(-90)
                                    ->maxValue(90),
                                TextInput::make('longitude')
                                    ->numeric()
                                    ->minValue(-180)
                                    ->maxValue(180),
                            ]),

                        Tab::make('Mailing Address')
                            ->columns(2)
                            ->schema([
                                TextInput::make('mailing_address')->label('Street Address')->columnSpanFull(),
                                TextInput::make('mailing_city')->label('City'),
                                Select::make('mailing_state_id')
                                    ->label('State')
                                    ->relationship('mailingState', 'name', modifyQueryUsing: fn (Builder $query) => $query->orderBy('name'))
                                    ->searchable()
                                    ->preload(),
                                TextInput::make('mailing_zip')->label('Zip Code'),
                            ]),

                        Tab::make('Contact Information')
                            ->columns(2)
                            ->schema([
                                TextInput::make('contact_name')->label('Contact Name'),
                                TextInput::make('contact_title')->label('Contact Title'),
                                TextInput::make('telephone')->tel(),
                                TextInput::make('telephone_2')->label('Telephone 2')->tel(),
                                TextInput::make('fax')->tel(),
                                TextInput::make('email')->email()->autocomplete(false),
                                TextInput::make('email_2')->label('Email 2')->email()->autocomplete(false),
                                // plain text, like Backpack: many stored values have no scheme, so url() would block saves
                                TextInput::make('web_site')->label('Website'),
                            ]),

                        Tab::make('Relationships')
                            ->schema([
                                Select::make('millTypes')
                                    ->label('Mill Type')
                                    ->relationship('millTypes', 'name')
                                    ->multiple()
                                    ->searchable()
                                    ->preload(),
                                Select::make('woodSpecies')
                                    ->label('Wood Species')
                                    ->relationship('woodSpecies', 'name')
                                    ->multiple()
                                    ->searchable()
                                    ->preload(),
                            ]),
                    ]),
            ]);
    }
}
