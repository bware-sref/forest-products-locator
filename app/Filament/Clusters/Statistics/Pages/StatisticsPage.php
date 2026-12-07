<?php

namespace App\Filament\Clusters\Statistics\Pages;

use App\Filament\Clusters\Statistics\FilamentStatsLinks;
use App\Filament\Clusters\Statistics\StatisticsCluster;
use App\Models\State;
use App\Statistics\StatisticsPages;
use App\Statistics\StatsAccess;
use Filament\Pages\Page;

/**
 * A Statistics page: statistics.see to open it, data from StatisticsPages, links from FilamentStatsLinks.
 *
 * The views draw charts with public/assets/js/admin/statistics.js, the same script as Backpack. There's no Livewire
 * interaction on these pages: the state picker is a plain GET form, so changing state is a full page load.
 */
abstract class StatisticsPage extends Page
{
    protected static ?string $cluster = StatisticsCluster::class;

    /**
     * ?state= on pages with a state picker (each declares it with #[Url(as: 'state')]). Not $state: Livewire hands
     * public properties to the view, where it would hide the State the view gets as $state.
     */
    public ?string $stateKey = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('statistics.see');
    }

    /**
     * The page's data, from StatisticsPages.
     */
    abstract protected function statistics(StatisticsPages $pages, StatsAccess $access): array;

    protected function access(): StatsAccess
    {
        return new StatsAccess(auth()->user());
    }

    /**
     * The state picked on a region-wide page, or null for all states. A state this user can't see counts as none.
     */
    protected function filterState(): ?State
    {
        return $this->access()->filterState($this->stateKey);
    }

    protected function getViewData(): array
    {
        $access = $this->access();
        $links = new FilamentStatsLinks;

        return [
            ...$this->statistics(new StatisticsPages($access, $links), $access),
            'access' => $access,
            'links' => $links,
        ];
    }
}
