<?php

namespace App\Filament\Resources\States\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * A state page section with many records per state (contacts, forest types, ...), on the state's edit page.
 *
 * Access is the section's table permission: "{table}.edit" for everything, "{table}.see" to look. State Agents
 * only ever reach their own state (StateResource scopes the owner record), so no per-record state check here.
 *
 * Rows are ordered by sort_weight, ascending, as on the front end; dragging them rewrites sort_weight.
 */
abstract class StateSectionRelationManager extends RelationManager
{
    /**
     * The section's table, for its permissions.
     */
    abstract public static function permissionTable(): string;

    protected static function userCan(string $level): bool
    {
        return (bool) auth()->user()?->can(static::permissionTable().".{$level}");
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return static::userCan('see') || static::userCan('edit');
    }

    public function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        $allowed = \in_array($action, ['viewAny', 'view'], true)
            ? static::userCan('see') || static::userCan('edit')
            : static::userCan('edit');

        return $allowed ? Response::allow() : Response::deny();
    }

    /**
     * The table every section shares: sorting, reordering and the row actions. Sections add their columns.
     */
    protected function sectionTable(Table $table): Table
    {
        return $table
            ->defaultSort('sort_weight')
            ->reorderable('sort_weight')
            ->paginated(false)
            ->headerActions([
                CreateAction::make()
                    // new rows go to the end of the list
                    ->mutateDataUsing(fn (array $data): array => [
                        ...$data,
                        'sort_weight' => (int) $this->getRelationship()->max('sort_weight') + 1,
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
