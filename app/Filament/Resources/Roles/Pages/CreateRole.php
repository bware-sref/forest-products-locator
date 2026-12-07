<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Concerns\LogsRelationChanges;
use App\Filament\Resources\Roles\RoleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRole extends CreateRecord
{
    use LogsRelationChanges;

    protected static string $resource = RoleResource::class;

    protected static function loggedRelations(): array
    {
        return ['permissions'];
    }

    protected function afterCreate(): void
    {
        $this->snapshotRelations(null);
        $this->logRelationChanges($this->record);
    }
}
