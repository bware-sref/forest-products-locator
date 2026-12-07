<?php

namespace App\Filament\Resources\Mills\Pages;

use App\Filament\Resources\Mills\MillResource;
use App\Filament\Resources\Mills\Pages\Concerns\SavesMills;
use App\Support\RelationChanges;
use Filament\Resources\Pages\CreateRecord;

class CreateMill extends CreateRecord
{
    use SavesMills;

    protected static string $resource = MillResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return MillResource::enforceAgentState($data);
    }

    protected function afterCreate(): void
    {
        // a new mill had no types or species, so any chosen here are logged as changes
        $this->relationsBefore = RelationChanges::snapshot(null, static::$loggedRelations);
        $this->afterMillSaved($this->record);
    }
}
