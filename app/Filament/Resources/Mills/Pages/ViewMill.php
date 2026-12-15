<?php

namespace App\Filament\Resources\Mills\Pages;

use App\Filament\Resources\Mills\Actions\LookUpLocationAction;
use App\Filament\Resources\Mills\MillResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewMill extends ViewRecord
{
    protected static string $resource = MillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LookUpLocationAction::make(),
            EditAction::make(),
        ];
    }
}
