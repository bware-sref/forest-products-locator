<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Failed jobs</title>
</head>
<body style="font-family: sans-serif; color: #222;">
    <h1 style="font-size: 20px;">{{ $total }} failed {{ str('job')->plural($total) }} since the last report</h1>

    @include('mail.partials.failed_job_groups')

    <p><a href="{{ $url }}">View failed jobs</a> (Superadmins)</p>
</body>
</html>
