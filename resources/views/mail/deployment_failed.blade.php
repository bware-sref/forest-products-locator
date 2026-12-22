<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Deployment failed</title>
</head>
<body style="font-family: sans-serif; color: #222;">
    <h1 style="font-size: 20px;">Deployment to {{ config('app.name') }} failed</h1>

    @if ($siteDown)
        <p><strong>The rollback also failed, so the site is still in maintenance mode.</strong> The failed release directory was kept so its migrations can be rolled back by hand. The deployment log below shows the commands.</p>
    @else
        <p>The deployment was rolled back and the site is running the previous release.</p>
    @endif

    <table style="border-collapse: collapse;">
        <tr><td style="padding-right: 12px;">Server</td><td>{{ $host }}</td></tr>
        <tr><td style="padding-right: 12px;">Branch</td><td>{{ $branch }}</td></tr>
        <tr><td style="padding-right: 12px;">Commit</td><td><code>{{ $commit }}</code></td></tr>
        <tr><td style="padding-right: 12px;">Release</td><td>{{ $release }}</td></tr>
    </table>

    @if ($logTail !== '')
        <p>The end of the deployment log:</p>
        <pre style="background: #f4f4f4; padding: 12px; font-size: 12px; white-space: pre-wrap;">{{ $logTail }}</pre>
    @endif

    <p>A new commit on the branch will trigger the next attempt. The same failing commit won't be emailed again.</p>
</body>
</html>
