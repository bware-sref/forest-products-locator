@props(['map' => null])
{{--
  Frame for every Filament Statistics page: the .stats-root wrapper that statistics.js and the palette look for,
  plus the chart (and, with a map, Leaflet) scripts. The Filament twin of resources/views/admin/statistics/layout.
  Chart.js and Leaflet come through Basset, as in Backpack.
--}}
<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('assets/css/admin/statistics-palette.css') }}?v={{ @filemtime(public_path('assets/css/admin/statistics-palette.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin/filament-statistics.css') }}?v={{ @filemtime(public_path('assets/css/admin/filament-statistics.css')) }}">
    @if ($map)
        @basset('https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css')
    @endif

    <div class="stats-root">
        {{ $slot }}
    </div>

    @basset('https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js')
    @if ($map)
        @basset('https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js')
        @basset('https://cdn.jsdelivr.net/npm/topojson-client@3.1.0/dist/topojson-client.min.js')
        @basset('https://cdn.jsdelivr.net/npm/us-atlas@3.0.1/counties-10m.json', false)
    @endif
    <script src="{{ asset('assets/js/admin/statistics.js') }}?v={{ @filemtime(public_path('assets/js/admin/statistics.js')) }}"></script>
</x-filament-panels::page>
