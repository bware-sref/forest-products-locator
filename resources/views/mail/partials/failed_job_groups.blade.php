    @foreach ($shown as $group)
        <p style="margin-bottom: 4px;"><strong>{{ $group['count'] }} &times; {{ class_basename($group['job']) }}</strong></p>
        <p style="margin: 0 0 4px; font-family: monospace; word-break: break-word;">{{ $group['error'] }}</p>
        <p style="margin: 0 0 16px; color: #555;">
            @if ($group['count'] > 1)
                First {{ $group['first']->format('M j, H:i T') }}, last {{ $group['last']->format('M j, H:i T') }}
            @else
                {{ $group['first']->format('M j, H:i T') }}
            @endif
        </p>
    @endforeach

    @if ($omitted)
        <p>Not shown: {{ count($omitted) }} more kinds of failure, {{ array_sum(array_column($omitted, 'count')) }} jobs in all.</p>
    @endif

