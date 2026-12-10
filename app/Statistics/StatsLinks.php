<?php

namespace App\Statistics;

use App\Models\State;

/**
 * Where the Statistics pages link to. These defaults are the Backpack admin's URLs.
 * The Filament panel extends this class and points the links it has its own pages for at those pages.
 */
class StatsLinks
{
    /**
     * A Statistics page: index, state, submissions, activity, similar or compare. With a state, for that state.
     */
    public function page(string $page, ?State $state = null): string
    {
        if ($page === 'state' && $state) {
            return backpack_url('statistics/state/'.$state->abbreviation);
        }

        $url = backpack_url($page === 'index' ? 'statistics' : "statistics/{$page}");

        return $state ? $url.'?state='.$state->abbreviation : $url;
    }

    public function millList(State $state): string
    {
        return backpack_url('mill').'?'.http_build_query(['state_id' => $state->id]);
    }

    public function millEdit(int $id): string
    {
        return backpack_url("mill/{$id}/edit");
    }

    /**
     * Where to edit a mill type. $name is for panels that can only find one by searching for it.
     */
    public function millTypeEdit(int $id, string $name): string
    {
        return backpack_url("mill-type/{$id}/edit");
    }

    public function woodSpeciesEdit(int $id, string $name): string
    {
        return backpack_url("wood-species/{$id}/edit");
    }

    public function activityLog(): string
    {
        return backpack_url('activity-log');
    }

    public function activityEntry(int $id): string
    {
        return backpack_url("activity-log/{$id}/show");
    }

    /**
     * Where to edit a state's page, or null when the user can't. Backpack's view decides that itself ($canSeeStateHub).
     */
    public function stateHub(State $state): ?string
    {
        return route('admin.page.state-hub.show', ['state' => $state]);
    }
}
