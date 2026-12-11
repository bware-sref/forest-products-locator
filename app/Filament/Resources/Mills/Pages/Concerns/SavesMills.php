<?php

namespace App\Filament\Resources\Mills\Pages\Concerns;

use App\Filament\Concerns\LogsRelationChanges;
use App\Models\Mill;

/**
 * What MillCrudController::store()/update() do around a save, for the Filament create and edit pages:
 * log mill type / wood species changes (sync() fires no model events) and geocode when needed.
 */
trait SavesMills
{
    use LogsRelationChanges;

    protected static function loggedRelations(): array
    {
        return ['millTypes', 'woodSpecies'];
    }

    protected function afterMillSaved(Mill $mill): void
    {
        $this->logRelationChanges($mill);
        $mill->geocodeIfNeeded();
    }
}
