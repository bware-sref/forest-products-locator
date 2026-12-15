<x-filament-stats.page>
    @if ($states->count() > 1)
        <x-filament-stats.state-filter :states="$states" :selected="$state" :action="$links->page('state')" />
    @endif

    <x-filament-stats.kpis :kpis="$kpis" />

    <div class="fs-grid fs-grid-2">
        <x-filament-stats.chart :chart="$completeness">
            <p class="fs-small fs-mt"><a class="fs-link" href="{{ $millListUrl }}">Open {{ $state->name }}’s mills</a></p>
        </x-filament-stats.chart>
        <x-filament-stats.chart :chart="$completenessOverTime" />
    </div>

    <div class="fs-grid fs-grid-2">
        <x-filament-stats.chart :chart="$dataAge" />
        <x-filament-stats.chart :chart="$millsOverTime" />
    </div>

    {{-- county map --}}
    <x-filament::section heading="Mills by county" description="Counties shaded by how many published mills they have. Dots are mills with a map location.">
        @if ($map)
            <div class="fs-legend">
                <span><span class="stats-swatch" style="background: var(--map-zero)"></span>No mills</span>
                @foreach ($map['bins'] as $i => [$low, $high])
                    <span><span class="stats-swatch" style="background: var(--ord-{{ $i + 2 }})"></span>{{ $low === $high ? number_format($low) : number_format($low).'–'.number_format($high) }} mills</span>
                @endforeach
                <label class="fs-push">
                    <x-filament::input.checkbox checked data-stats-map-dots />
                    <span>Show mills</span>
                </label>
            </div>
            <div class="stats-map" role="region" aria-label="Map of {{ $state->name }} counties shaded by number of mills. The numbers are in the table below the map."
                data-stats-map="{{ json_encode($map) }}"></div>
            <p class="fs-muted fs-small fs-mt">County boundaries: U.S. Census Bureau, via us-atlas.</p>
        @else
            <p class="fs-muted">This state’s counties have no FIPS codes, so they can’t be mapped.</p>
        @endif
        <details class="stats-table">
            <summary>Show the numbers</summary>
            <div class="fs-scroll fs-scroll-tall fs-mt">
                <table class="fs-table fs-table-striped">
                    <caption class="sr-only-stats">Mills per county in {{ $state->name }}</caption>
                    <thead><tr><th scope="col">County</th><th scope="col" class="num">Mills</th></tr></thead>
                    <tbody>
                        @foreach ($counties as $county)
                            <tr><th scope="row">{{ $county['name'] }}</th><td class="num">{{ number_format($county['mills']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </x-filament::section>

    <div class="fs-grid fs-grid-2">
        <x-filament-stats.chart :chart="$types" />
        <div class="fs-stack">
            <x-filament-stats.chart :chart="$typesOverTime" />
            <x-filament-stats.chart :chart="$species" />
        </div>
    </div>

    <div class="fs-grid fs-grid-2">
        <x-filament-stats.chart :chart="$sizes" />
        <x-filament-stats.chart :chart="$added" />
    </div>

    <div class="fs-grid fs-grid-2">
        <x-filament-stats.chart :chart="$pendingAges">
            <p class="fs-small fs-mt"><a class="fs-link" href="{{ $links->page('submissions', $state) }}">More about {{ $state->name }}’s public submissions</a></p>
        </x-filament-stats.chart>
        <x-filament-stats.chart :chart="$activityBySource">
            <p class="fs-small fs-mt"><a class="fs-link" href="{{ $links->page('activity', $state) }}">More about changes to {{ $state->name }}’s mills</a></p>
        </x-filament-stats.chart>
    </div>

    <div class="fs-grid fs-grid-3">
        <x-filament::section heading="Mills needing attention" description="Problems an admin can fix. Hidden mills (Invalid, Pending) are included.">
            <table class="fs-table">
                <caption class="sr-only-stats">Mills needing attention</caption>
                <tbody>
                    @foreach (\App\Enums\MillAttention::cases() as $reason)
                        <tr>
                            <th scope="row">
                                @if ($canSeeMills && $attention[$reason->value] > 0)
                                    <a href="{{ $links->millsNeedingAttention($reason, $state) }}">{{ $reason->label() }}</a>
                                @else
                                    {{ $reason->label() }}
                                @endif
                                <span class="fs-muted fs-small fs-note">{{ $reason->description() }}</span>
                            </th>
                            <td class="num">{{ number_format($attention[$reason->value]) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>

        <x-filament::section heading="Longest since an update" description="The ten mills that have gone longest without any change.">
            <table class="fs-table">
                <caption class="sr-only-stats">Mills that have gone longest without an update</caption>
                <thead><tr><th scope="col">Mill</th><th scope="col" class="num">Last updated</th></tr></thead>
                <tbody>
                    @forelse ($leastRecent as $mill)
                        <tr>
                            <th scope="row">
                                @if ($canEditMills)
                                    <a href="{{ $links->millEdit($mill->id) }}">{{ $mill->mill_name }}</a>
                                @else
                                    {{ $mill->mill_name }}
                                @endif
                                @if ($mill->physical_city)<span class="fs-muted">, {{ $mill->physical_city }}</span>@endif
                            </th>
                            <td class="num">{{ $mill->updated_at?->format('M j, Y') ?? '–' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="fs-muted">No mills yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-filament::section>

        <x-filament::section heading="State page sections">
            <x-slot name="description">
                Each section of {{ $state->name }}’s public page and when it last changed.
                @if ($stateHubUrl = $links->stateHub($state))
                    <a class="fs-link" href="{{ $stateHubUrl }}">Edit the state page</a>
                @endif
            </x-slot>
            <table class="fs-table">
                <caption class="sr-only-stats">State page sections and when they last changed</caption>
                <thead><tr><th scope="col">Section</th><th scope="col" class="num">Entries</th><th scope="col" class="num">Last changed</th></tr></thead>
                <tbody>
                    @foreach ($sections as $section)
                        <tr>
                            <th scope="row">{{ $section['title'] }}</th>
                            <td class="num">{{ $section['records'] ?: 'None yet' }}</td>
                            <td class="num">{{ $section['updated']?->format('M j, Y') ?? '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    </div>
</x-filament-stats.page>
