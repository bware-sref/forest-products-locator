<x-filament-stats.page>
    <x-filament-stats.state-filter :states="$states" :selected="$selected" :action="$links->page('activity')" all-label="All states" />

    <p class="fs-muted">
        Changes recorded in the activity log, by where they came from.
        @if ($firstEntry)
            The log started {{ $firstEntry->format('M j, Y') }}, so earlier changes aren’t counted.
        @else
            Nothing has been logged yet.
        @endif
        {{ $selected ? 'Showing changes to '.$selected->name.'’s mills and imports.' : 'Showing everything.' }}
    </p>

    <x-filament-stats.kpis :kpis="$kpis" />

    <div class="fs-grid fs-grid-2">
        <x-filament-stats.chart :chart="$bySource" />
        <x-filament-stats.chart :chart="$byKind ?? $imports" />
    </div>

    <div class="fs-grid fs-grid-2">
        <x-filament-stats.chart :chart="$fields" />
        <div class="fs-stack">
            @if ($byKind)
                <x-filament-stats.chart :chart="$imports" />
            @endif
            <x-filament::section heading="Recent imports">
                <div class="fs-scroll">
                    <table class="fs-table">
                        <caption class="sr-only-stats">Recent imports</caption>
                        <thead>
                            <tr>
                                <th scope="col">Started</th>
                                @unless ($selected)<th scope="col">State</th>@endunless
                                <th scope="col">Status</th>
                                <th scope="col" class="num">Rows</th>
                                <th scope="col">By</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentImports as $import)
                                <tr>
                                    <td class="nowrap">{{ $import->created_at?->format('M j, Y') }}</td>
                                    @unless ($selected)<td>{{ $import->state?->name ?? '–' }}</td>@endunless
                                    <td>{{ ucfirst($import->status?->value ?? (string) $import->status) }}</td>
                                    <td class="num">{{ number_format($import->total_rows) }}</td>
                                    <td>{{ $import->user?->name ?? '–' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="fs-muted">No imports yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        </div>
    </div>

    <x-filament::section heading="Latest changes">
        @if ($canSeeLog)
            <x-slot name="description"><a class="fs-link" href="{{ $links->activityLog() }}">Open the full activity log</a> (in the Backpack admin)</x-slot>
        @endif
        <div class="fs-scroll">
            <table class="fs-table">
                <caption class="sr-only-stats">Latest logged changes</caption>
                <thead>
                    <tr>
                        <th scope="col">When</th>
                        <th scope="col">Record</th>
                        <th scope="col">Change</th>
                        <th scope="col">Source</th>
                        <th scope="col">By</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $entry)
                        <tr>
                            <td class="nowrap">{{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('M j, Y g:i a') }}</td>
                            <td>{{ $entry->kind }} #{{ $entry->subject_id }}</td>
                            <td>
                                @if ($canSeeLog)
                                    <a href="{{ $links->activityEntry($entry->id) }}">{{ $entry->description ?: $entry->event }}</a>
                                @else
                                    {{ $entry->description ?: $entry->event }}
                                @endif
                            </td>
                            <td>{{ $entry->source }}</td>
                            <td>{{ $entry->causer ?? '–' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="fs-muted">Nothing has been logged yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-stats.page>
