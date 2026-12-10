<x-filament-stats.page>
    <x-filament::callout icon="heroicon-o-information-circle" color="info">
        <x-slot name="description">
            This page puts states side by side on data completeness, data age, review times and page content. Each state
            works with its own budget and staff, so differences here say little about effort. It's visible only to users
            with the <code>statistics.compare_states</code> permission.
        </x-slot>
    </x-filament::callout>

    <x-filament::section heading="Data completeness by state" description="Share of each state’s mills with each field filled in. Darker cells are more complete.">
        @php
            $columns = array_merge(['Every key field'], array_map(fn ($f) => $f[0], array_values($fields)));
            $rows = [];
            $rowLinks = [];
            foreach ($states as $state) {
                $c = $completeness[$state->id] ?? null;
                $rows[$state->name] = array_merge(
                    [\App\Statistics\MillStats::percent($c['complete'] ?? 0, $c['total'] ?? 0)],
                    array_map(fn ($key) => $c['fields'][$key]['percent'] ?? 0, array_keys($fields)),
                );
                $rowLinks[$state->name] = $stateLink($state);
            }
        @endphp
        <x-filament-stats.heat-table :columns="$columns" :rows="$rows" :max="100" unit="%" :links="$rowLinks"
            row-heading="State" caption="Share of mills with each field, by state" />
    </x-filament::section>

    <div class="fs-grid fs-grid-2">
        <x-filament-stats.chart :chart="$complete" />
        <x-filament-stats.chart :chart="$age" />
    </div>

    <x-filament::section heading="Completeness over the last 90 days" description="Share of each state’s mills with every key field, daily.">
        <div class="fs-tiles fs-tiles-flat">
            @foreach ($trends as $trend)
                <x-filament-stats.tile :label="$trend['state']->name" :value="null === $trend['now'] ? '–' : \App\Statistics\Chart::format($trend['now']).'%'"
                    :detail="null === $trend['first'] ? null : 'from '.\App\Statistics\Chart::format($trend['first']).'%'"
                    :sparkline="$trend['sparkline']" />
            @endforeach
        </div>
    </x-filament::section>

    <div class="fs-grid fs-grid-7-5">
        <x-filament::section heading="Public submissions by state" description="Review times are medians over the last year.">
            <div class="fs-scroll">
                <table class="fs-table fs-table-striped">
                    <caption class="sr-only-stats">Public submissions by state</caption>
                    <thead>
                        <tr>
                            <th scope="col">State</th>
                            <th scope="col" class="num">Pending</th>
                            <th scope="col" class="num">Oldest waiting</th>
                            <th scope="col" class="num">Typical review</th>
                            <th scope="col" class="num">Approved</th>
                            <th scope="col" class="num">Rejected</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($states as $state)
                            @php $s = $submissions[$state->id] ?? null; @endphp
                            <tr>
                                <th scope="row">{{ $state->name }}</th>
                                <td class="num">{{ number_format($s['pending'] ?? 0) }}</td>
                                <td class="num">{{ isset($s['oldest_days']) ? number_format($s['oldest_days']).' days' : '–' }}</td>
                                <td class="num">{{ isset($s['median']) ? \App\Statistics\Chart::format($s['median']).' days' : '–' }}</td>
                                <td class="num">{{ number_format($s['approved'] ?? 0) }}</td>
                                <td class="num">{{ number_format($s['rejected'] ?? 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section heading="State page content" description="Sections with content (of {{ $sectionCount }}) and the last change to any of them.">
            <div class="fs-scroll">
                <table class="fs-table fs-table-striped">
                    <caption class="sr-only-stats">State page content by state</caption>
                    <thead><tr><th scope="col">State</th><th scope="col" class="num">Sections</th><th scope="col" class="num">Last changed</th></tr></thead>
                    <tbody>
                        @foreach ($states as $state)
                            <tr>
                                <th scope="row">{{ $state->name }}</th>
                                <td class="num">{{ $content[$state->id]['filled'] }}</td>
                                <td class="num">{{ $content[$state->id]['updated']?->format('M j, Y') ?? '–' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-stats.page>
