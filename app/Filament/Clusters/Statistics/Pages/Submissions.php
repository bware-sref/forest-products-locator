<?php

namespace App\Filament\Clusters\Statistics\Pages;

use App\Statistics\StatisticsPages;
use App\Statistics\StatsAccess;
use Livewire\Attributes\Url;

class Submissions extends StatisticsPage
{
    protected static ?string $slug = 'submissions';

    protected static ?string $title = 'Public Submissions';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.statistics.submissions';

    #[Url(as: 'state')]
    public ?string $stateKey = null;

    protected function statistics(StatisticsPages $pages, StatsAccess $access): array
    {
        return $pages->submissions($this->filterState());
    }
}
