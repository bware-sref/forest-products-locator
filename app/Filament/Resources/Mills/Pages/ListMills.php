<?php

namespace App\Filament\Resources\Mills\Pages;

use App\Filament\Resources\Mills\Actions\ImportMillFileAction;
use App\Filament\Resources\Mills\MillResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMills extends ListRecords
{
    protected static string $resource = MillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportMillFileAction::make(),
            CreateAction::make(),
        ];
    }
}
