<?php

namespace App\Filament\Clusters\Statistics;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Statistics: the same six pages as Backpack's /admin/statistics, as tabs across the top.
 * The numbers come from App\Statistics\StatisticsPages, shared with Backpack.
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
