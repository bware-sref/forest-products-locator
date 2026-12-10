<?php

namespace App\Filament\Resources\WoodSpecies\Pages;

use App\Filament\Resources\WoodSpecies\WoodSpeciesResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWoodSpecies extends ManageRecords
{
    protected static string $resource = WoodSpeciesResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
