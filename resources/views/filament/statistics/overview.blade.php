<x-filament-stats.page>
    <x-filament-stats.kpis :kpis="$kpis" />

    <div class="fs-grid fs-grid-5-7">
        <x-filament-stats.chart :chart="$millsByState">
            @if (! $access->isLockedToState())
                <p class="fs-muted fs-small fs-mt">Select a bar to open that state’s statistics.</p>
            @endif
        </x-filament-stats.chart>
        <div class="fs-stack">
            <x-filament-stats.chart :chart="$totalOverTime" />
            <x-filament-stats.chart :chart="$added" />
        </div>
    </div>

    {{-- Mills by state over time: one small chart per state, since a line per state on one chart couldn't be told apart --}}
    <x-filament::section heading="Mills by state over time">
        <x-slot name="description">
            Each state’s published mills over the last 90 days, with the change since 30 days ago.
            @if ($historyStarts && $historyStarts->gt(now()->subDays(30)))
                History started {{ $historyStarts->format('M j, Y') }}, so changes show once there’s 30 days of it.
            @endif
        </x-slot>
        <div class="fs-tiles fs-tiles-flat">
            @foreach ($stateTrends as $trend)
                <x-filament-stats.tile :label="$trend['state']->name" :value="$trend['mills']" :link="$trend['link']"
                    :detail="null === $trend['change'] ? null : (($trend['change'] > 0 ? '+' : ($trend['change'] < 0 ? '−' : '±')).number_format(abs($trend['change'])).' in 30 days')"
                    :sparkline="$trend['sparkline']" />
            @endforeach
        </div>
        <details class="stats-table">
            <summary>Show the numbers</summary>
            <div class="fs-scroll fs-mt">
                <table class="fs-table fs-table-striped">
                    <caption class="sr-only-stats">Mills by state, now and 30 days ago</caption>
                    <thead><tr><th scope="col">State</th><th scope="col" class="num">Mills now</th><th scope="col" class="num">30 days ago</th><th scope="col" class="num">Change</th></tr></thead>
                    <tbody>
                        @foreach ($stateTrends as $trend)
                            <tr>
                                <th scope="row">{{ $trend['state']->name }}</th>
                                <td class="num">{{ number_format($trend['mills']) }}</td>
                                <td class="num">{{ null === $trend['then'] ? '–' : number_format($trend['then']) }}</td>
                                <td class="num">{{ null === $trend['change'] ? '–' : number_format($trend['change']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </x-filament::section>

    {{-- the numbers stakeholders originally asked for --}}
    <x-filament::section heading="Mills added and updated recently">
        <x-slot name="description">
            Mills first added, and mills last updated, within each period. A mill counts once, by its most recent update.
            Imports count as updates, so a state that re-imported recently shows most of its mills as updated.
        </x-slot>
        <div class="fs-scroll">
            <table class="fs-table fs-table-striped">
                <caption class="sr-only-stats">Mills added and updated in the last 30, 90, 180 and 365 days, by state</caption>
                <thead>
                    <tr>
                        <th scope="col" rowspan="2">State</th>
                        <th scope="col" rowspan="2" class="num">Mills</th>
                        <th scope="colgroup" colspan="{{ count($windows) }}" class="center">Added in the last</th>
                        <th scope="colgroup" colspan="{{ count($windows) }}" class="center">Updated in the last</th>
                    </tr>
                    <tr>
                        @foreach (['added', 'updated'] as $kind)
                            @foreach ($windows as $days)
                                <th scope="col" class="num">{{ $days }} days</th>
                            @endforeach
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recent as $name => $row)
                        <tr>
                            <th scope="row">
                                @if ($link = $stateLink($name))
                                    <a href="{{ $link }}">{{ $name }}</a>
                                @else
                                    {{ $name }}
                                @endif
                            </th>
                            <td class="num">{{ number_format($row['mills']) }}</td>
                            @foreach (['added', 'updated'] as $kind)
                                @foreach ($windows as $days)
                                    <td class="num">{{ number_format($row[$kind][$days]) }}</td>
                                @endforeach
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row">All states</th>
                        <td class="num">{{ number_format(array_sum(array_column($recent, 'mills'))) }}</td>
                        @foreach (['added', 'updated'] as $kind)
                            @foreach ($windows as $days)
                                <td class="num">{{ number_format(array_sum(array_map(fn ($r) => $r[$kind][$days], $recent))) }}</td>
                            @endforeach
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-filament::section>

    <x-filament-stats.chart :chart="$typesAcrossStates" />

    <x-filament::section heading="Mill types by state" description="Mills of the region’s ten most common types in each state. Darker cells have more mills.">
        <x-filament-stats.heat-table :columns="$typesHeat['columns']" :rows="$typesHeat['rows']" :max="$typesHeat['max']"
            row-heading="State" caption="Mills of each type, by state" />
    </x-filament::section>

    <div class="fs-grid fs-grid-2">
        <x-filament-stats.chart :chart="$types" />
        <div class="fs-stack">
            <x-filament-stats.chart :chart="$species" />
            <x-filament-stats.chart :chart="$dataAge" />
        </div>
    </div>

    <x-filament-stats.chart :chart="$completeness">
        <p class="fs-muted fs-small fs-mt">All states together. Each state’s own numbers are on its By State page.</p>
    </x-filament-stats.chart>
</x-filament-stats.page>
