<x-filament-stats.page>
    <x-filament-stats.state-filter :states="$states" :selected="$selected" :action="$links->page('submissions')" all-label="All states" />

    <p class="fs-muted">
        Suggestions from the public website: new mills, and corrections to listed mills.
        {{ $selected ? 'Showing '.$selected->name.'.' : 'Showing all states together.' }}
    </p>

    <x-filament-stats.kpis :kpis="$kpis" />

    <div class="fs-grid fs-grid-2">
        <x-filament-stats.chart :chart="$received" />
        <x-filament-stats.chart :chart="$reviewed" />
    </div>

    <div class="fs-grid fs-grid-2">
        <div class="fs-stack">
            <x-filament-stats.chart :chart="$pendingAges" />
            <x-filament::section heading="Waiting longest" description="Pending submissions, oldest first. Each opens the same review page as the notification email.">
                <div class="fs-scroll">
                    <table class="fs-table">
                        <caption class="sr-only-stats">Pending submissions, oldest first</caption>
                        <thead>
                            <tr>
                                <th scope="col">Mill</th>
                                <th scope="col">Kind</th>
                                @unless ($selected)<th scope="col">State</th>@endunless
                                <th scope="col" class="num">Received</th>
                                <th scope="col" class="num">Waiting</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($oldestPending as $row)
                                <tr>
                                    <th scope="row">
                                        @if ($row->review_hash)
                                            <a href="{{ route('mill-edits.show', $row->review_hash) }}">{{ $row->mill_name ?: 'Unnamed mill' }}</a>
                                        @else
                                            {{ $row->mill_name ?: 'Unnamed mill' }}
                                        @endif
                                    </th>
                                    <td>{{ $row->is_new ? 'New mill' : 'Correction' }}</td>
                                    @unless ($selected)<td>{{ $stateNames[$row->state_id] ?? '–' }}</td>@endunless
                                    <td class="num">{{ $row->created_at?->format('M j, Y') }}</td>
                                    <td class="num">{{ $row->created_at ? number_format((int) $row->created_at->diffInDays(now())).' days' : '–' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="fs-muted">Nothing is waiting for review.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        </div>
        <x-filament-stats.chart :chart="$fields" />
    </div>
</x-filament-stats.page>
