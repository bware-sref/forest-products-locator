<?php

namespace App\Filament\Clusters\Statistics\Pages;

use App\Statistics\StatisticsPages;
use App\Statistics\StatsAccess;
use Livewire\Attributes\Url;

class Activity extends StatisticsPage
{
    protected static ?string $slug = 'activity';

    protected static ?string $title = 'Activity';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.statistics.activity';

    #[Url(as: 'state')]
    public ?string $stateKey = null;

    protected function statistics(StatisticsPages $pages, StatsAccess $access): array
    {
        return $pages->activity($this->filterState());
    }
}
