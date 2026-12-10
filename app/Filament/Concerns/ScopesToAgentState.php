<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Filament counterpart of App\Traits\SetsUpForStateAgents for resources whose model has a state_id:
 * a State Agent only ever sees, opens or saves records in their own state.
 *
 * getEloquentQuery() also resolves {record} on view/edit pages, so another state's record 404s,
 * the same as in Backpack. Pages call enforceAgentState() on their form data before saving.
 */
trait ScopesToAgentState
{
    /**
     * The State Agent's state, or null when the user isn't limited to one.
     */
    public static function agentStateId(): ?int
    {
        $user = auth()->user();

        return $user?->isStateAgent() ? (int) $user->state_id : null;
    }

    protected static function scopeToAgentState(Builder $query): Builder
    {
        $stateId = static::agentStateId();

        if ($stateId !== null) {
            $query->where($query->getModel()->qualifyColumn('state_id'), $stateId);
        }

        return $query;
    }

    /**
     * Server-side guarantee: the disabled state select isn't submitted, and Livewire state can be tampered with.
     */
    public static function enforceAgentState(array $data): array
    {
        $stateId = static::agentStateId();

        if ($stateId !== null) {
            $data['state_id'] = $stateId;
        }

        return $data;
    }
}
