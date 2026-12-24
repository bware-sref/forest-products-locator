<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Deployment had to fix file ownership</title>
</head>
<body style="font-family: sans-serif; color: #222;">
    <h1 style="font-size: 20px;">Deployment to {{ config('app.name') }} had to fix file ownership</h1>

    <p>The deployment succeeded and the site is running the new release. Afterwards, {{ $pathCount }} {{ Str::plural('path', $pathCount) }} in the site directory weren't owned by the site user, so the deployment changed their owner to <code>{{ $owner }}</code>.</p>

    <p>Those files were created by a command in <code>deploy/bin/deploy-from-github.sh</code> that isn't run through <code>as_site_user</code>. Please fix the script, or the same thing will happen on the next deployment.</p>

    <table style="border-collapse: collapse;">
        <tr><td style="padding-right: 12px;">Server</td><td>{{ $host }}</td></tr>
        <tr><td style="padding-right: 12px;">Branch</td><td>{{ $branch }}</td></tr>
        <tr><td style="padding-right: 12px;">Commit</td><td><code>{{ $commit }}</code></td></tr>
        <tr><td style="padding-right: 12px;">Release</td><td>{{ $release }}</td></tr>
    </table>

    @if ($paths !== [])
        <p>{{ $pathCount > count($paths) ? 'The first '.count($paths).':' : 'The paths:' }}</p>
        <pre style="background: #f4f4f4; padding: 12px; font-size: 12px; white-space: pre-wrap;">{{ implode("\n", $paths) }}</pre>
    @endif
</body>
</html>
