<?php

namespace App\Filament\Resources\Mills\Tables;

use App\Enums\PublicationStatus;
use App\Filament\Resources\Mills\MillResource;
use App\Models\State;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Same columns as MillCrudController::setupListOperation(), plus status.
 * The State and Status filters replace the DIY "charcoal" widget (Backpack filters are a Pro feature).
 */
class MillsTable
{
    public static function configure(Table $table): Table
    {
        $isAgent = MillResource::agentStateId() !== null;

        return $table
            ->defaultSort('mill_name')
            ->columns([
                TextColumn::make('mill_name')
                    ->label('Mill Name')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('physical_address')
                    ->label('Address')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('physical_city')
                    ->label('City')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('state.name')
                    ->label('State')
                    ->sortable()
                    ->hidden($isAgent),
                TextColumn::make('physical_zip')
                    ->label('Zip')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('telephone')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('email')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('web_site')
                    ->label('Website')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->badge()
                    ->sortable()
                    ->color(fn (PublicationStatus $state): string => match ($state) {
                        PublicationStatus::Approved => 'success',
                        PublicationStatus::Pending => 'warning',
                        PublicationStatus::Rejected, PublicationStatus::Invalid, PublicationStatus::Error => 'danger',
                    }),
            ])
            ->filters([
                SelectFilter::make('state_id')
                    ->label('State')
                    // only states that have mills, like FiltersByState / State::getMillStates()
                    ->options(fn () => State::has('mills')->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->hidden($isAgent),
                SelectFilter::make('status')
                    ->options(PublicationStatus::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
