@props(['states', 'selected' => null, 'action', 'allLabel' => null])
{{--
  State picker: a plain GET form with a button, sending ?state=. It doesn't submit on change: that would move keyboard
  users off the page while they arrow through the options (WCAG 3.2.2). With allLabel, the first option is all states.
--}}
@php $id = 'stats-state-'.\Illuminate\Support\Str::random(6); @endphp
<form method="GET" action="{{ $action }}" class="fs-filter">
    <label for="{{ $id }}">State</label>
    <x-filament::input.wrapper>
        <x-filament::input.select id="{{ $id }}" name="state">
            @if ($allLabel)
                <option value="">{{ $allLabel }}</option>
            @endif
            @foreach ($states as $state)
                <option value="{{ $state->abbreviation }}" @selected($selected?->id === $state->id)>{{ $state->name }}</option>
            @endforeach
        </x-filament::input.select>
    </x-filament::input.wrapper>
    <x-filament::button type="submit" color="gray" size="sm">Show</x-filament::button>
</form>
