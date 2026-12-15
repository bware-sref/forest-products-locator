<?php

namespace App\Filament\Widgets;

use App\Enums\MillAttention;
use App\Filament\Resources\Mills\MillResource;
use App\Statistics\StatsLinks;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Dashboard counts of mills with problems an admin can fix (MillAttention), each linking to the Mills list filtered
 * to that problem. For whoever can see the Mills list; State Agents count their own state only, like the list.
 */
class MillsNeedingAttention extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Mills needing attention';

    protected int|array|null $columns = ['md' => 3, 'xl' => 5];

    public static function canView(): bool
    {
        return MillResource::canViewAny();
    }

    protected function getDescription(): ?string
    {
        return MillResource::agentStateId() !== null
            ? 'Problems with your state’s mills that an admin can fix.'
            : 'Problems with mills that an admin can fix.';
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        // the Mills list's own query: no ApprovedScope, and only their state for a State Agent
        $counts = MillAttention::counts(MillResource::getEloquentQuery());
        $links = new StatsLinks;

        return array_map(function (MillAttention $reason) use ($counts, $links): Stat {
            $count = $counts[$reason->value];

            return Stat::make($reason->label(), number_format($count))
                ->description($reason->description())
                // colored by filament-panel.css; ->color() would tint the explanation text as well
                ->icon($count > 0 ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle)
                ->extraAttributes($count > 0 ? ['class' => 'fpn-attention-alert'] : [])
                // nothing to open when there's nothing to fix
                ->url($count > 0 ? $links->millsNeedingAttention($reason) : null);
        }, MillAttention::cases());
    }
}
