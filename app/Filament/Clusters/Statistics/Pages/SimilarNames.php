<?php

namespace App\Filament\Clusters\Statistics\Pages;

use App\Statistics\StatisticsPages;
use App\Statistics\StatsAccess;

/**
 * Mill type and wood species names that may be the same thing written differently: candidates for stakeholders
 * to discuss merging. Read-only; merging also needs the import mappers updated.
 */
class SimilarNames extends StatisticsPage
{
    protected static ?string $slug = 'similar';

    protected static ?string $title = 'Similar Names';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.statistics.similar';

    protected function statistics(StatisticsPages $pages, StatsAccess $access): array
    {
        return $pages->similar();
    }
}
