<?php

namespace App\Filament\Clusters\Statistics\Pages;

use App\Models\State;
use App\Statistics\StatisticsPages;
use App\Statistics\StatsAccess;
use Livewire\Attributes\Url;

/**
 * One state's statistics. With no ?state=, the user's own state or the first alphabetically.
 * State Agents can open only their own state: any other is a 403, as in Backpack.
 */
class ByState extends StatisticsPage
{
    protected static ?string $slug = 'state';

    protected static ?string $title = 'By State';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.statistics.state';

    #[Url(as: 'state')]
    public ?string $stateKey = null;

    public function mount(): void
    {
        // Filament checks canAccess() after mount(); without this, a user without statistics.see would get a 404
        abort_unless(static::canAccess(), 403);
        abort_unless($this->selected(), $this->stateKey === null ? 404 : 403);
    }

    public function getTitle(): string
    {
        return $this->selected()?->name ?? static::$title;
    }

    private function selected(): ?State
    {
        return $this->access()->resolveState($this->stateKey);
    }

    protected function statistics(StatisticsPages $pages, StatsAccess $access): array
    {
        return $pages->state($this->selected());
    }
}
