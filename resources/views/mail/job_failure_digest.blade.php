<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Failed jobs</title>
</head>
<body style="font-family: sans-serif; color: #222;">
    <h1 style="font-size: 20px;">{{ $total }} failed {{ str('job')->plural($total) }} since the last report</h1>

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

    <p><a href="{{ $url }}">View failed jobs</a> (Superadmins)</p>
</body>
</html>
