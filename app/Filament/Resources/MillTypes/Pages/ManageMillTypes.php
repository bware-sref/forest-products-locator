<?php

namespace App\Filament\Resources\MillTypes\Pages;

use App\Filament\Resources\MillTypes\MillTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMillTypes extends ManageRecords
{
    protected static string $resource = MillTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
