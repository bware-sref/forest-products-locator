<?php

namespace App\Filament\Clusters\Statistics;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Statistics: six pages, as tabs across the top. The numbers come from App\Statistics\StatisticsPages.
 */
class StatisticsCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Statistics';

    protected static ?string $clusterBreadcrumb = 'Statistics';

    protected static ?string $slug = 'statistics';

    protected static ?int $navigationSort = 50;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
