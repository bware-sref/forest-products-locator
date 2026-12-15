<?php

namespace App\Filament\Resources\Mills\Tables;

use App\Enums\MillAttention;
use App\Enums\PublicationStatus;
use App\Filament\Resources\Mills\Actions\LookUpLocationAction;
use App\Filament\Resources\Mills\MillResource;
use App\Models\State;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The mill list, with State, Status and Needs attention filters.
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
                // the dashboard widget and the By State statistics link here, one reason each
                SelectFilter::make('attention')
                    ->label('Needs attention')
                    ->options(MillAttention::options())
                    ->query(fn (Builder $query, array $data): Builder => ($reason = MillAttention::tryFrom($data['value'] ?? ''))
                        ? $query->needsAttention($reason)
                        : $query),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    LookUpLocationAction::bulk(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
