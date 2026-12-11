{{--
  Frame for every Statistics page: the .stats-root wrapper that statistics.js and the palette look for, plus
  statistics.js itself, a Vite entry that bundles Chart.js, Leaflet and the county boundaries.
--}}
<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('assets/css/admin/statistics-palette.css') }}?v={{ @filemtime(public_path('assets/css/admin/statistics-palette.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin/filament-statistics.css') }}?v={{ @filemtime(public_path('assets/css/admin/filament-statistics.css')) }}">

    <div class="stats-root">
        {{ $slot }}
    </div>

    @vite('resources/js/admin/statistics.js')
</x-filament-panels::page>
