@props(['kpis'])
{{-- A row of stat tiles from [label, value, detail?, link?] arrays. --}}
<div class="fs-tiles">
    @foreach ($kpis as $kpi)
        <x-filament-stats.tile :label="$kpi['label']" :value="$kpi['value']" :detail="$kpi['detail'] ?? null" :link="$kpi['link'] ?? null" />
    @endforeach
</div>
