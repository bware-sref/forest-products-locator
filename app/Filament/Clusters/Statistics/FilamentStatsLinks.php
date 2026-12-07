<?php

namespace App\Filament\Clusters\Statistics;

use App\Filament\Clusters\Statistics\Pages\Activity;
use App\Filament\Clusters\Statistics\Pages\ByState;
use App\Filament\Clusters\Statistics\Pages\CompareStates;
use App\Filament\Clusters\Statistics\Pages\Overview;
use App\Filament\Clusters\Statistics\Pages\SimilarNames;
use App\Filament\Clusters\Statistics\Pages\Submissions;
use App\Filament\Resources\Mills\MillResource;
use App\Models\State;
use App\Statistics\StatsLinks;

/**
 * Statistics links inside the Filament panel. Anything the panel has no page for yet (mill types, wood species,
 * the activity log, the state page hub) still goes to Backpack.
 */
class FilamentStatsLinks extends StatsLinks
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

    public function millEdit(int $id): string
    {
        return MillResource::getUrl('edit', ['record' => $id]);
    }
}
