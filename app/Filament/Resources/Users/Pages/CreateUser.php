<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Pages\Concerns\SavesUserAccess;
use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    use SavesUserAccess;

    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->pullRole($data);
    }

    protected function afterCreate(): void
    {
        // a new user had no roles or permissions, so any given here are logged as changes
        $this->snapshotRelations(null);
        $this->saveRole($this->record);
        $this->logRelationChanges($this->record);
    }
}
