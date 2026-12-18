<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Urgent: jobs are failing</title>
</head>
<body style="font-family: sans-serif; color: #222;">
    <h1 style="font-size: 20px;">{{ $peak }} jobs failed within {{ $window }}</h1>

    <p>Here are the {{ $total }} recent failures. The hourly digest will list them too, along with any that follow.</p>

    @include('mail.partials.failed_job_groups')

    <p><a href="{{ $url }}">View failed jobs</a></p>
</body>
</html>
