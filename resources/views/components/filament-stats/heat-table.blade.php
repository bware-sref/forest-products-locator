@props(['columns', 'rows', 'max', 'rowHeading' => '', 'unit' => '', 'caption' => '', 'links' => []])
{{--
  A table whose number cells are shaded by value (one blue ramp, darker = more), for grids like states × mill types.
  The numbers are always printed, so the shading only helps scanning. Filament twin of <x-stats.heat-table>.
--}}
@php
    $step = function ($value) use ($max) {
        if (! $value || $max <= 0) {
            return 0;
        }

        return max(1, min(5, (int) ceil($value / $max * 5)));
    };
@endphp
<div class="fs-scroll">
    <table class="fs-table fs-heat">
        @if ($caption)
            <caption class="sr-only-stats">{{ $caption }}</caption>
        @endif
        <thead>
            <tr>
                <th scope="col">{{ $rowHeading }}</th>
                @foreach ($columns as $column)
                    <th scope="col" class="num">{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $label => $values)
                <tr>
                    <th scope="row" class="nowrap">
                        @if (! empty($links[$label]))
                            <a href="{{ $links[$label] }}">{{ $label }}</a>
                        @else
                            {{ $label }}
                        @endif
                    </th>
                    @foreach ($values as $value)
                        <td class="num heat-{{ $step($value) }}">{{ null === $value ? '–' : \App\Statistics\Chart::format($value).$unit }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
