@props(['chart'])
{{--
  A Statistics chart in a Filament section: title, description, the chart (drawn by public/assets/js/admin/statistics.js),
  any note, and the same numbers in a table, so nothing depends on seeing the chart. Extra content goes in the slot.
  Filament twin of <x-stats.chart>.
--}}
@php
    $config = $chart->toArray();
    $table = $chart->table();
    $describedBy = 'chart-'.$config['id'].'-desc';
@endphp
<x-filament::section :heading="$config['title']" id="chart-{{ $config['id'] }}" {{ $attributes }}>
    @if ($config['description'])
        <x-slot name="description"><span id="{{ $describedBy }}">{{ $config['description'] }}</span></x-slot>
    @endif

    @if ($config['isEmpty'])
        <p class="fs-muted">{{ $config['empty'] ?? 'No data yet.' }}</p>
    @else
        <div class="stats-canvas" style="height: {{ $config['height'] }}px" data-stats-chart="{{ json_encode($config) }}">
            <canvas role="img" aria-label="{{ $config['title'] }}. The numbers are in the table below the chart."
                @if ($config['description']) aria-describedby="{{ $describedBy }}" @endif></canvas>
        </div>
    @endif

    @if ($config['note'])
        <p class="fs-muted fs-small fs-mt">{{ $config['note'] }}</p>
    @endif

    @if ($config['showTable'] && ! $config['isEmpty'])
        <details class="stats-table">
            <summary>Show the numbers</summary>
            <div class="fs-scroll fs-mt">
                <table class="fs-table fs-table-striped">
                    <caption class="sr-only-stats">{{ $config['title'] }}</caption>
                    <thead>
                        <tr>
                            @foreach ($table['columns'] as $i => $column)
                                <th scope="col" @class(['num' => $i > 0])>{{ $column }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($table['rows'] as $row)
                            <tr>
                                @foreach ($row as $i => $cell)
                                    @if ($i === 0)
                                        <th scope="row">{{ $cell }}</th>
                                    @else
                                        <td class="num">{{ $cell }}</td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    {{ $slot }}
</x-filament::section>
