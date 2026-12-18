<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Urgent: the job queue is stalled</title>
</head>
<body style="font-family: sans-serif; color: #222;">
    <h1 style="font-size: 20px;">The job queue is stalled</h1>

    <p>{{ $waiting }} {{ str('job')->plural($waiting) }} waiting and nothing is being processed. The oldest is {{ $jobName }}, ready since {{ $since->format('M j, H:i T') }}.</p>

    <p>Emails to reviewers, geocoding and imports are on hold until the queue worker runs again. On the server, check it with <code>sudo supervisorctl status laravel-worker</code> and look at <code>storage/logs/worker.log</code>.</p>

    <p><a href="{{ $url }}">View pending jobs</a></p>
</body>
</html>
