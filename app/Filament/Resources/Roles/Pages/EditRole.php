<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Concerns\LogsRelationChanges;
use App\Filament\Resources\Roles\RoleResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Logs permission changes: syncing them fires no model events.
 */
class EditRole extends EditRecord
{
    use LogsRelationChanges;

    protected static string $resource = RoleResource::class;

    protected static function loggedRelations(): array
    {
        return ['permissions'];
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function beforeSave(): void
    {
        $this->snapshotRelations($this->record);
    }

    protected function afterSave(): void
    {
        $this->logRelationChanges($this->record);
    }
}
