@php
    $reasonText = [
        'Same words' => 'Same words, written with different punctuation, order or plurals',
        'Abbreviation' => 'One is an abbreviation of the other',
    ];
    $nameCell = function (array $item, callable $editLink) {
        $link = $editLink($item['id']);

        return $link ? '<a href="'.e($link).'">'.e($item['name']).'</a>' : e($item['name']);
    };
    $mapperText = fn (array $item) => $item['mappers'] ? implode(', ', $item['mappers']) : 'None (from source data)';
@endphp
<x-filament-stats.page>
    <x-filament::callout icon="heroicon-o-information-circle" color="info">
        <x-slot name="description">
            Names that may mean the same thing, as candidates to discuss merging. Nothing here changes any data.
            The import mappers set some names in code, and pass every other value through as it appears in a state’s
            source data. A merged name that no mapper mentions would need a new mapper entry, or the next import
            would bring it back. Name links open the Backpack admin, which still has the mill type and species pages.
        </x-slot>
    </x-filament::callout>

    <nav class="fs-jump" aria-label="Lists on this page">
        @foreach ($lists as $key => $list)
            <x-filament::button tag="a" href="#{{ $key }}-groups" color="gray" size="sm" outlined>{{ $list['label'] }}</x-filament::button>
        @endforeach
    </nav>

    @foreach ($lists as $key => $list)
        <x-filament::section :heading="$list['label'].': likely the same'" id="{{ $key }}-groups">
            <x-slot name="description">
                {{ count($list['groups']) }} {{ Str::plural('group', count($list['groups'])) }} among
                {{ number_format($list['count']) }} {{ Str::lower($list['label']) }}. Mills counts every mill
                (published or not) that has the name; a mill can have several.
            </x-slot>

            <div class="fs-stack">
                @forelse ($list['groups'] as $group)
                    <div class="fs-scroll">
                        <table class="fs-table fs-table-striped">
                            <caption class="fs-caption">
                                <strong>{{ implode(', ', array_column($group['names'], 'name')) }}</strong>
                                <span class="fs-muted fs-small">· {{ implode('; ', array_map(fn ($r) => $reasonText[$r] ?? $r, $group['reasons'])) }}</span>
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">Name</th>
                                    <th scope="col" class="num">Mills</th>
                                    <th scope="col" class="num">States</th>
                                    <th scope="col">Named in mappers</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($group['names'] as $item)
                                    <tr>
                                        <th scope="row">{!! $nameCell($item, $list['editLink']) !!}</th>
                                        <td class="num">{{ number_format($item['mills']) }}</td>
                                        <td class="num">{{ number_format($item['states']) }}</td>
                                        <td @class(['fs-muted' => ! $item['mappers']])>{{ $mapperText($item) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @empty
                    <p>No {{ Str::lower($list['label']) }} look like the same name written differently.</p>
                @endforelse
            </div>
        </x-filament::section>

        <x-filament::section :heading="$list['label'].': possibly related'">
            <x-slot name="description">
                Names where every word of one appears in the other, or that differ by a letter or two. Some are the
                same thing; others are a narrower kind (Portable Sawmill is a kind of Sawmill) or a different word
                (Pallet and Pellet). These need a person to judge.
            </x-slot>

            @if ($list['related'])
                <div class="fs-scroll">
                    <table class="fs-table fs-table-striped">
                        <caption class="sr-only-stats">{{ $list['label'] }} that are possibly related</caption>
                        <thead>
                            <tr>
                                <th scope="col">Name</th>
                                <th scope="col">Similar to</th>
                                <th scope="col">Why</th>
                                <th scope="col" class="num">Mills</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($list['related'] as $pair)
                                <tr>
                                    <th scope="row">
                                        @foreach ($pair['first'] as $item)
                                            {!! $nameCell($item, $list['editLink']) !!} <span class="fs-muted">({{ number_format($item['mills']) }})</span>@if (! $loop->last)<br>@endif
                                        @endforeach
                                    </th>
                                    <td>
                                        @foreach ($pair['second'] as $item)
                                            {!! $nameCell($item, $list['editLink']) !!} <span class="fs-muted">({{ number_format($item['mills']) }})</span>@if (! $loop->last)<br>@endif
                                        @endforeach
                                    </td>
                                    <td>{{ 'Spelling' === $pair['reason'] ? 'Differ by a letter or two' : 'One name is within the other' }}</td>
                                    <td class="num">{{ number_format($pair['mills']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p>None found.</p>
            @endif
        </x-filament::section>
    @endforeach
</x-filament-stats.page>
