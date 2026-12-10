@props(['label', 'value', 'detail' => null, 'link' => null, 'sparkline' => null])
{{-- A stat tile: label, value, optional detail, optional link, optional sparkline (decorative; its numbers are in a
     table elsewhere on the page). Filament twin of <x-stats.tile>. --}}
<div {{ $attributes->merge(['class' => 'fs-tile']) }}>
    <div class="fs-tile-label">{{ $label }}</div>
    <div class="fs-tile-value">
        @if ($link)
            <a href="{{ $link }}">{{ is_int($value) ? number_format($value) : $value }}</a>
        @else
            {{ is_int($value) ? number_format($value) : $value }}
        @endif
    </div>
    @if ($detail)
        <div class="fs-tile-detail">{{ $detail }}</div>
    @endif
    @if ($sparkline && ! $sparkline->isEmpty())
        <div class="stats-spark" aria-hidden="true" data-stats-chart="{{ json_encode($sparkline) }}"><canvas></canvas></div>
    @endif
    {{ $slot }}
</div>
