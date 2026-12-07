<?php

namespace App\Filament\Concerns;

use App\Support\RelationChanges;
use Illuminate\Database\Eloquent\Model;

/**
 * For Filament create/edit pages: many-to-many changes (a user's roles, a mill's wood species) are saved with sync(),
 * which fires no model events, so they never reach the activity log on their own.
 * Filament counterpart of App\Http\Controllers\Admin\Concerns\LogsRelationChanges.
 *
 * Edit pages: snapshotRelations($this->record) in beforeSave(), logRelationChanges($this->record) in afterSave().
 * Create pages: snapshotRelations(null), then logRelationChanges($this->record), both in afterCreate().
 */
trait LogsRelationChanges
{
    /** @var array<string, string> */
    protected array $relationsBefore = [];

    /**
     * @return list<string>
     */
    abstract protected static function loggedRelations(): array;

    protected function snapshotRelations(?Model $record): void
    {
        $this->relationsBefore = RelationChanges::snapshot($record, static::loggedRelations());
    }

    protected function logRelationChanges(Model $record): void
    {
        RelationChanges::log($record, $this->relationsBefore);
    }
}
