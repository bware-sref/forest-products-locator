<?php

namespace App\Filament\Resources\Mills\Pages\Concerns;

use App\Filament\Concerns\LogsRelationChanges;
use App\Jobs\GeocodeMill;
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
        $this->geocodeIfNeeded($mill);
    }

    /**
     * Copy of MillCrudController::geocodeIfNeeded(); move it onto Mill if Filament replaces Backpack.
     * Not for mills with neither address nor coordinates: GeocodeMill would mark those Invalid, which hides them.
     */
    protected function geocodeIfNeeded(Mill $mill): void
    {
        if (! ($mill->hasAddress() || $mill->hasLatLng())) {
            return;
        }

        if ($mill->needs_geocode || ! $mill->hasLatLng()) {
            GeocodeMill::dispatch($mill, allowFailures: true);
        }
    }
}
