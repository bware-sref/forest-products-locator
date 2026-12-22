# Deployment!

## What we got here...
- deploy/
    - __deploy.conf__ - configs for the deployment script
    - __readme.md__ - that's us!
    - __bin/__
        - __deploy-from-github.sh__ - script to checkout from github, build the release, then (in maintenance mode) run migrations, switch the webroot to the new release, and restart the job queue worker and SSR node server; rolls everything back if any step fails
        - __github-update-check.sh__ - checks github for updates to the specified branch
    - __supervisor/__
        - __inertia-ssr.conf__ - config file for a supervisor task that manages the InertiaJS SSR server
        - __laravel-worker.conf__ - config file for a supervisor task that manages the Laravel job queue worker
    - __systemd/__
        - __github-update-check.service__ / __github-update-check.timer__ - a systemd timer that runs `github-update-check.sh` 5 minutes after boot and every 15 minutes after that; the script triggers a deployment when the branch has new commits
        - __laravel-schedule.service__ / __laravel-schedule.timer__ - a systemd timer that runs `php artisan schedule:run` every minute; Laravel decides what's due, so new scheduled tasks need no change here

## How a deployment goes
1. Build the new release in `releases/<timestamp>` while the live site keeps serving the current release: clone, symlink the shared `.env` and `storage`, composer, `storage:link`, npm install and `build:ssr`, `optimize`.
2. Put the site in maintenance mode (`artisan down`). `storage` is shared, so this takes down the live release too. Wait `REQUEST_DRAIN_SECONDS` for in-progress requests to finish, then stop the queue worker (Supervisor lets it finish its current job first).
3. Run migrations and point the `current` symlink at the new release.
4. Start the queue worker and restart SSR on the new release, wait for SSR to come back, then `artisan up`.
5. Clean up failed releases and old releases beyond `RELEASES_TO_KEEP`.

The site returns 503s for the few seconds covered by steps 2–4, so no code ever runs against a database that doesn't match it. If the site was already in maintenance mode before deploying, it's left that way.

## If a deployment fails
The script undoes whatever it had done so far:
- points `current` back at the previous release
- gets the queue worker and SSR running on the previous release again
- rolls back any migrations the deployment applied (`migrate:rollback --batch=<n>`, using the failed release's `down()` methods)
- takes the site out of maintenance mode and deletes the failed release

If the migration rollback itself fails, the script stops there: the site is __left in maintenance mode__ and the failed release directory is kept, so you can fix the database by hand from that directory and then run `php artisan up`. The script prints the commands.

## Failure email
After a failed deployment has been rolled back, the script emails the addresses in `DEPLOY_FAILURE_NOTIFY_EMAILS` (comma separated, in the site's shared `.env`) with the branch, commit and the end of the deployment log. The server needs no mail tools: the script runs `php artisan deploy:notify-failure` from the previous release, which sends through the app's own mail settings. If the rollback itself fails and the site is left in maintenance mode, the subject says so.
- The update check retries every 15 minutes, so a commit that failed once isn't emailed again (`.deploy-failure-notified` in the site directory remembers it). A successful deployment clears that, and a rollback that leaves the site down is always emailed.
- The previous release's cached config is what the command reads, so set the variable in `.env` and let one deployment finish (it runs `artisan optimize`) before relying on it.
- Nothing is sent if there's no previous release with its dependencies installed, such as on a first deployment. The failed release is tried as a fallback, but only if it got as far as `composer install`. Otherwise read the deployment output in `journalctl -u github-update-check`.

## Optional configs
These have defaults and can be added to `deploy.conf`:
- `FILE_USER` / `FILE_GROUP` - owner and group of the web-writable directories (default `ec2-user` / `nginx`)
- `RELEASES_TO_KEEP` - successful releases to keep (default `3`)
- `REQUEST_DRAIN_SECONDS` - how long to wait after `artisan down` before migrating (default `5`)

## Supervisor notes
`laravel-worker.conf` sets `stopwaitsecs=70` so a stopped worker can finish its current job (default job timeout is 60 seconds) before Supervisor kills it. Keep it larger than any `--timeout` you give `queue:work`. After changing either Supervisor config on a server:

```
sudo cp <file>.conf /etc/supervisor/conf.d/
sudo supervisorctl reread
sudo supervisorctl update
```

## Scheduler (systemd timer)
One timer drives every scheduled task (see `routes/console.php`). Fill in the placeholders in `laravel-schedule.service` (`<APP_PATH>`, `<PHP_BIN>`, `<WWW_USER>`), then:

```
sudo cp deploy/systemd/laravel-schedule.{service,timer} /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now laravel-schedule.timer
```

Check it with `systemctl list-timers laravel-schedule`, `systemctl status laravel-schedule` and `journalctl -u laravel-schedule`. The service runs from `<APP_PATH>/current`, so deploys need no restart. It runs fresh each minute, and Laravel skips scheduled tasks while the site is in maintenance mode, so the deploy script doesn't need to touch it. Missed ticks aren't replayed after downtime (`Persistent=false`).

## Update check (systemd timer)
`github-update-check.timer` starts `github-update-check.service` 5 minutes after boot, then 15 minutes after each run finishes. The service runs `github-update-check.sh` (copy it to `/usr/local/bin` first), which deploys if the branch has new commits. Like the deploy script, it reads `deploy.conf` from its working directory, so the service's `WorkingDirectory` is the site directory (`<APP_PATH>`, not `<APP_PATH>/current`). Fill in the placeholders in `github-update-check.service` (`<SCRIPT_PATH>`, `<WWW_USER>`, `<APP_PATH>`), then install the same way as the scheduler:

```
sudo cp deploy/systemd/github-update-check.{service,timer} /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now github-update-check.timer
```

Check it with `systemctl list-timers github-update-check` and `journalctl -u github-update-check`.
