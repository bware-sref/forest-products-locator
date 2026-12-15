<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Actions\ResetTwoFactorAction;
use App\Filament\Resources\Users\Pages\Concerns\SavesUserAccess;
use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    use SavesUserAccess;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            ResetTwoFactorAction::make(),
            // hidden for the last Superadmin, and for other users unless a Superadmin (UserResource::recordAllows())
            DeleteAction::make(),
        ];
    }

    protected function beforeSave(): void
    {
        $this->snapshotRelations($this->record);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->pullRole($data);
    }

    protected function afterSave(): void
    {
        $this->saveRole($this->record);
        $this->logRelationChanges($this->record);
    }
}
