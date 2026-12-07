<?php

namespace App\Filament\Resources\Mills\Pages\Concerns;

use App\Jobs\GeocodeMill;
use App\Models\Mill;
use App\Support\RelationChanges;

/**
 * What MillCrudController::store()/update() do around a save, for the Filament create and edit pages:
 * log mill type / wood species changes (sync() fires no model events) and geocode when needed.
 */
trait SavesMills
{
    /** @var list<string> */
    protected static array $loggedRelations = ['millTypes', 'woodSpecies'];

    /** @var array<string, string> */
    protected array $relationsBefore = [];

    protected function afterMillSaved(Mill $mill): void
    {
        RelationChanges::log($mill, $this->relationsBefore);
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
