<?php

namespace App\Filament\Resources\Counties\Pages;

use App\Filament\Resources\Counties\CountyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCounty extends CreateRecord
{
    protected static string $resource = CountyResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return CountyResource::enforceAgentState($data);
    }
}
