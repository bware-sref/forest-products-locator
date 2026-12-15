<?php

namespace App\Statistics;

use App\Enums\MillAttention;
use App\Filament\Clusters\Statistics\Pages\Activity;
use App\Filament\Clusters\Statistics\Pages\ByState;
use App\Filament\Clusters\Statistics\Pages\CompareStates;
use App\Filament\Clusters\Statistics\Pages\Overview;
use App\Filament\Clusters\Statistics\Pages\SimilarNames;
use App\Filament\Clusters\Statistics\Pages\Submissions;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\Mills\MillResource;
use App\Filament\Resources\MillTypes\MillTypeResource;
use App\Filament\Resources\States\StateResource;
use App\Filament\Resources\WoodSpecies\WoodSpeciesResource;
use App\Models\State;

/**
 * Where the Statistics pages link to: the admin panel's pages for each thing.
 */
class StatsLinks
{
    private const array PAGES = [
        'index' => Overview::class,
        'state' => ByState::class,
        'submissions' => Submissions::class,
        'activity' => Activity::class,
        'similar' => SimilarNames::class,
        'compare' => CompareStates::class,
    ];

    public function page(string $page, ?State $state = null): string
    {
        return self::PAGES[$page]::getUrl($state ? ['state' => $state->abbreviation] : []);
    }

    public function millList(State $state): string
    {
        return MillResource::getUrl('index', ['filters' => ['state_id' => ['value' => $state->id]]]);
    }

    /**
     * The Mills list, filtered to one MillAttention problem (and one state, when given).
     */
    public function millsNeedingAttention(MillAttention $reason, ?State $state = null): string
    {
        return MillResource::getUrl('index', ['filters' => array_filter([
            'attention' => ['value' => $reason->value],
            'state_id' => $state ? ['value' => $state->id] : null,
        ])]);
    }

    /**
     * Mill types are edited in a modal on their list, which has no per-record URL: search the list for the name.
     */
    public function millTypeEdit(int $id, string $name): string
    {
        return MillTypeResource::getUrl('index', ['search' => $name]);
    }

    public function woodSpeciesEdit(int $id, string $name): string
    {
        return WoodSpeciesResource::getUrl('index', ['search' => $name]);
    }

    public function activityLog(): string
    {
        return ActivityLogResource::getUrl('index');
    }

    public function activityEntry(int $id): string
    {
        return ActivityLogResource::getUrl('view', ['record' => $id]);
    }

    public function millEdit(int $id): string
    {
        return MillResource::getUrl('edit', ['record' => $id]);
    }

    /**
     * The state's edit screen, Only for someone who may open it: a State
     * Agent, say, for their own state only.
     */
    public function stateHub(State $state): ?string
    {
        return StateResource::canEdit($state) ? StateResource::getUrl('edit', ['record' => $state]) : null;
    }
}
