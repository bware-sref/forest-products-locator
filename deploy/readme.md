# Deployment!

## What we got here...
- deploy/
    - __deploy.conf__ - configs for the deployment script
    - __readme.md__ - that's us!
    - __site-user-and-php-fpm-pool.md__ - steps for giving a site its own Linux user/group, php-fpm pool and temp directory (work in progress)
    - __bin/__
        - __deploy-from-github.sh__ - (installed as `/usr/local/bin/site-deploy`) script to checkout from github, build the release, then (in maintenance mode) run migrations, switch the webroot to the new release, and restart the job queue worker and SSR node server; rolls everything back if any step fails
        - __github-update-check.sh__ - (installed as `/usr/local/bin/site-update-check`) checks github for updates to the specified branch
    - __site-setup/__ - one script per step (0–7) of [site-user-and-php-fpm-pool.md](site-user-and-php-fpm-pool.md), run as `ec2-user` with a site's config file as the first argument
        - __site-setup.conf__ - the values for one site; copy and fill in per site
        - __common.sh__ - config loading and helpers the step scripts share
        - __fill-pool-conf.sh__ - fills in `php-fpm/pool.conf` for a site and writes it to the file named; step 5 installs the result
    - __php-fpm/__ (installed as `/etc/php-fpm.d/<SITE_USER>.conf`)
        - __pool.conf__ - template for a site's own php-fpm pool
    - __php-cli/__ (installed as `/etc/php-cli.d/<SITE_USER>/open_basedir.ini`)
        - __open_basedir.ini__ - `open_basedir` and temp directory for a site's queue worker, scheduler and SSR, read through `PHP_INI_SCAN_DIR` in their units
    - __supervisor/__ (installed as `<SERVICE_PREFIX>-ssr.conf` and `<SERVICE_PREFIX>-worker.conf`)
        - __ssr.conf__ - config file for a supervisor task that manages the InertiaJS SSR server
        - __worker.conf__ - config file for a supervisor task that manages the Laravel job queue worker
    - __systemd/__ (installed as `<SERVICE_PREFIX>-update-check.*` and `<SERVICE_PREFIX>-schedule.*`)
        - __update-check.service__ / __update-check.timer__ - a systemd timer that runs `site-update-check` 5 minutes after boot and every 15 minutes after that; the script triggers a deployment when the branch has new commits
        - __schedule.service__ / __schedule.timer__ - a systemd timer that runs `php artisan schedule:run` every minute; Laravel decides what's due, so new scheduled tasks need no change here

## Who runs what
Each site has its own Linux user and group (`FILE_USER` / `FILE_GROUP` in `deploy.conf`), which own everything in the site directory. php-fpm (the site's own pool), the queue worker, SSR and the scheduler run as that user. The update check and the deploy script run as `ec2-user`, which needs sudo for `supervisorctl`, and run every command in the site directory as the site user (`as_site_user` in the script). The site's services are named after `SERVICE_PREFIX`, so several sites can share a server. Setting a site up this way is in [site-user-and-php-fpm-pool.md](site-user-and-php-fpm-pool.md).

## How a deployment goes
1. Build the new release in `releases/<timestamp>` while the live site keeps serving the current release: clone, symlink the shared `.env` and `storage`, composer, `storage:link`, npm install and `build:ssr`, `optimize`. Then check that the site user owns everything in the new release and the shared `storage`; if not, the deployment fails here, before the live site is touched. Only one deployment runs at a time on a server: another one waits for it. The lock is in `/run/site-deploy/`, which the script creates (with sudo, owned by the deploying account, mode 700) when it's missing, so every site on a server must deploy as the same account.
2. Put the site in maintenance mode (`artisan down`). `storage` is shared, so this takes down the live release too. Wait `REQUEST_DRAIN_SECONDS` for in-progress requests to finish, then stop the queue worker (Supervisor lets it finish its current job first).
3. Run migrations and point the `current` symlink at the new release.
4. Start the queue worker and restart SSR on the new release, wait for SSR to come back, then `artisan up`.
5. Check the whole site directory for files the site user doesn't own. Any it finds are given back to the site user, and the addresses in `DEPLOY_FAILURE_NOTIFY_EMAILS` get a list: a command in the script isn't run as the site user and needs fixing. The deployment still counts as a success.
6. Clean up failed releases and old releases beyond `RELEASES_TO_KEEP`.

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
- Nothing is sent if there's no previous release with its dependencies installed, such as on a first deployment. The failed release is tried as a fallback, but only if it got as far as `composer install`. Otherwise read the deployment output in `journalctl -u <SERVICE_PREFIX>-update-check`.

## Required configs
- `SITE_NAME`, `BRANCH`, `REPO_URL` (the SSH form, `git@github.com:...`)
- `FILE_USER` / `FILE_GROUP` - the site user and group (no defaults: a missing value stops the deployment)
- `SERVICE_PREFIX` - names the site's Supervisor programs, `<SERVICE_PREFIX>-worker` and `<SERVICE_PREFIX>-ssr`

## Optional configs
These have defaults and can be added to `deploy.conf`:
- `WWW_BASE_PATH` - parent of the site directory (default `/srv/www/htdocs`)
- `RELEASES_TO_KEEP` - successful releases to keep (default `3`)
- `REQUEST_DRAIN_SECONDS` - how long to wait after `artisan down` before migrating (default `5`)

## Supervisor notes
`worker.conf` sets `stopwaitsecs=70` so a stopped worker can finish its current job (default job timeout is 60 seconds) before Supervisor kills it. Keep it larger than any `--timeout` you give `queue:work`. After changing either Supervisor config on a server:

```
sudo cp <file>.conf /etc/supervisor/conf.d/<SERVICE_PREFIX>-<file>.conf
sudo supervisorctl reread
sudo supervisorctl update
```

## Scheduler (systemd timer)
One timer drives every scheduled task (see `routes/console.php`). Fill in the placeholders in `schedule.service` and `schedule.timer` (`<SERVICE_PREFIX>`, `<APP_PATH>`, `<PHP_BIN>`, `<SITE_USER>`), then:

```
sudo cp deploy/systemd/schedule.service /etc/systemd/system/<SERVICE_PREFIX>-schedule.service
sudo cp deploy/systemd/schedule.timer /etc/systemd/system/<SERVICE_PREFIX>-schedule.timer
sudo systemctl daemon-reload
sudo systemctl enable --now <SERVICE_PREFIX>-schedule.timer
```

Check it with `systemctl list-timers <SERVICE_PREFIX>-schedule`, `systemctl status <SERVICE_PREFIX>-schedule` and `journalctl -u <SERVICE_PREFIX>-schedule`. The service runs from `<APP_PATH>/current`, so deploys need no restart. It runs fresh each minute, and Laravel skips scheduled tasks while the site is in maintenance mode, so the deploy script doesn't need to touch it. Missed ticks aren't replayed after downtime (`Persistent=false`).

## Update check (systemd timer)
`<SERVICE_PREFIX>-update-check.timer` starts `<SERVICE_PREFIX>-update-check.service` 5 minutes after boot, then 15 minutes after each run finishes. The service runs `site-update-check` (install both scripts first: `sudo install -m 755 deploy/bin/github-update-check.sh /usr/local/bin/site-update-check` and `sudo install -m 755 deploy/bin/deploy-from-github.sh /usr/local/bin/site-deploy`), which deploys if the branch has new commits. It runs as `ec2-user`, and runs git as the site user. Like the deploy script, it reads `deploy.conf` from its working directory, so the service's `WorkingDirectory` is the site directory (`<APP_PATH>`, not `<APP_PATH>/current`). Fill in the placeholders in `update-check.service` and `update-check.timer` (`<SERVICE_PREFIX>`, `<SCRIPT_PATH>`, `<APP_PATH>`), then install the same way as the scheduler:

```
sudo cp deploy/systemd/update-check.service /etc/systemd/system/<SERVICE_PREFIX>-update-check.service
sudo cp deploy/systemd/update-check.timer /etc/systemd/system/<SERVICE_PREFIX>-update-check.timer
sudo systemctl daemon-reload
sudo systemctl enable --now <SERVICE_PREFIX>-update-check.timer
```

Check it with `systemctl list-timers <SERVICE_PREFIX>-update-check` and `journalctl -u <SERVICE_PREFIX>-update-check`.

The update check compares `current` with the upstream of the branch it was cloned from. After changing `BRANCH` in `deploy.conf`, deploy once by hand (`cd <APP_PATH> && /usr/local/bin/site-deploy`) so the update check follows the new branch.
