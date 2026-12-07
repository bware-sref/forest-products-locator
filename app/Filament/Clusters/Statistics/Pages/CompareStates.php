<?php

namespace App\Filament\Clusters\Statistics\Pages;

use App\Statistics\StatisticsPages;
use App\Statistics\StatsAccess;

/**
 * States side by side on completeness, data age, review times and page content: statistics.compare_states only.
 */
class CompareStates extends StatisticsPage
{
    protected static ?string $slug = 'compare';

    protected static ?string $title = 'Compare States';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.statistics.compare';

    public static function canAccess(): bool
    {
        return parent::canAccess() && (bool) auth()->user()?->can(StatsAccess::COMPARE_PERMISSION);
    }

    protected function statistics(StatisticsPages $pages, StatsAccess $access): array
    {
        return $pages->compare();
    }
}
