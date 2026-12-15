<?php

namespace App\Filament\Resources\Mills\Pages;

use App\Filament\Resources\Mills\Actions\LookUpLocationAction;
use App\Filament\Resources\Mills\MillResource;
use App\Filament\Resources\Mills\Pages\Concerns\SavesMills;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditMill extends EditRecord
{
    use SavesMills;

    protected static string $resource = MillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LookUpLocationAction::make(),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function beforeSave(): void
    {
        $this->snapshotRelations($this->record);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return MillResource::enforceAgentState($data);
    }

    protected function afterSave(): void
    {
        $this->afterMillSaved($this->record);
    }
}
