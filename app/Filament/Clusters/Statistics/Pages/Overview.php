<?php

namespace App\Filament\Clusters\Statistics\Pages;

use App\Statistics\StatisticsPages;
use App\Statistics\StatsAccess;

class Overview extends StatisticsPage
{
    protected static ?string $slug = 'overview';

    protected static ?string $title = 'Overview';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.statistics.overview';

    protected function statistics(StatisticsPages $pages, StatsAccess $access): array
    {
        return $pages->overview();
    }
}
