<?php

namespace App\Filament\Resources\Users\Tables;

use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * permissionmanager's user list (name, email, roles, extra permissions), plus State.
 * Its role and permission filters are Backpack Pro only; here they're free.
 * No bulk actions: deleting is a per-user decision (UserResource::recordAllows()).
 */
class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('roles.name')
                    ->label('Role')
                    ->badge()
                    ->placeholder('No role'),
                TextColumn::make('state.name')
                    ->label('State')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('permissions.name')
                    ->label('Extra permissions')
                    ->badge()
                    ->color('gray')
                    ->limitList(3)
                    ->expandableLimitedList()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->relationship('roles', 'name'),
                SelectFilter::make('permission')
                    ->label('Extra permission')
                    ->relationship('permissions', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                // shown only where UserResource::recordAllows() allows: Superadmins, or the user's own row
                EditAction::make(),
            ]);
    }
}
