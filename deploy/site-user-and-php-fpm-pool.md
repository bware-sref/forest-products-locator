# Site-specific user and isolated php-fpm pool

How to move a site from the shared setup (`ec2-user` deploys, the stock `www` php-fpm pool serves every site) to one where each site has its own Linux user and group, its own php-fpm pool and its own temp directory.

Run everything on the server over SSH as `ec2-user`. Items marked **(open)** haven't been decided yet.

Steps 0–7 are also scripted in [site-setup/](site-setup/), one script per step, for any site: a new one or one moving off the shared setup. Copy the repo's `deploy/` directory to the server, fill in a copy of `site-setup/site-setup.conf` for the site, and run each script with that file's path: `./01-user-and-group.sh ~/fpn.site-setup.conf`. Each script's header says what it does and its options (`03-site-directory.sh --convert` for an existing site directory, `07-units.sh --activate` at the switch).

Moving a live site is done next to it: build the isolated site beside the shared one, switch when it's complete, and keep the shared one stopped as a fallback until the isolated one has proven itself. The server-specific runbooks for that live outside this repository.

## The model

- **Site user** (`<SITE_USER>`) owns everything under the site directory: releases, shared `storage`, `.env`, `deploy.conf`, the Composer and npm caches. Its pool's temp directory is `/var/lib/php/<SITE_USER>/tmp`. php-fpm, the queue worker, SSR and the scheduler run as this user, and so does every deploy command that touches the site (through the `as_site_user` helper in `deploy-from-github.sh`).
- **Site group** (`<SITE_GROUP>`) gives read access to the site directory. Members: the site user, `nginx` (to serve `public/` and `storage/app/public` directly) and `ec2-user` (the admin, which already has full sudo; this lets it read `deploy.conf` and enter the site directory as the update check's working directory).
- **Others** get nothing: the site directory is `750`, so other sites' users and pools can't get in, whatever the permissions inside.
- **Deploys** still run as `ec2-user`, which keeps sudo for `supervisorctl`/`systemctl` and runs site commands with `sudo -u <SITE_USER> -H`. No new sudoers rules are needed.
- **The php-fpm pool** listens on its own Unix socket, which only `nginx` can connect to.

## Names and placeholders

| Placeholder | Meaning | Example |
|---|---|---|
| `<SITE_NAME>` | Site directory name, as in `deploy.conf` | `fpn.sref.info` |
| `<SITE_PATH>` | `/srv/www/htdocs/<SITE_NAME>` | |
| `<SITE_USER>` | Site user, also used for the pool name and socket | `fpn` |
| `<SITE_GROUP>` | Site group, same name as the user | `fpn` |
| `<REPO>` | GitHub repository | `bware-sref/fpn.sref.info` |
| `<SERVICE_PREFIX>` | Prefix for this site's Supervisor programs and systemd units | `fpn` |
| `<SITE_HOSTNAME>` | The site's public hostname | |

Keep the user name short and without dots. If each environment has its own server, the same name works on all of them.

A server can host more than one site, so each site's services need names that say which site they belong to. Every name starts with `<SERVICE_PREFIX>` (normally the same as `<SITE_USER>`):

| Today | Per site |
|---|---|
| `laravel-worker` (Supervisor) | `<SERVICE_PREFIX>-worker` |
| `inertia-ssr` (Supervisor) | `<SERVICE_PREFIX>-ssr` |
| `laravel-schedule.{service,timer}` | `<SERVICE_PREFIX>-schedule.{service,timer}` |
| `github-update-check.{service,timer}` | `<SERVICE_PREFIX>-update-check.{service,timer}` |
| `/var/log/supervisor/inertia-ssr.*.log` | `/var/log/supervisor/<SERVICE_PREFIX>-ssr.*.log` |
| php-fpm pool and socket | `<SITE_USER>`, `/run/php-fpm/<SITE_USER>.sock` |

`deploy.conf` gets `SERVICE_PREFIX`, and the deploy script derives the worker's name from it instead of hard-coding `laravel-worker`.

A shared site being moved keeps its current names, so during the move the two sets don't collide.

Sites that run at the same time on one server also need different SSR ports (`INERTIA_SSR_URL`). The default is `13714`, and `inertia:stop-ssr` stops whatever listens on the configured port. One site can keep the default; each other one picks another port.

Pick names you're happy to keep: renaming later means editing `deploy.conf`, nginx, the units and the tmpfiles rule.

## 0. Look at the current state first

```bash
cat /etc/os-release | head -2
php -v; php-fpm -v
ls /etc/php-fpm.d/                          # pool files; the stock one is www.conf
grep -Ev '^\s*(;|$)' /etc/php-fpm.d/www.conf  # what the stock pool sets (user, listen, session path, error log)
systemctl cat php-fpm | grep -i -E 'PrivateTmp|UMask'
ls -ld /srv/www/htdocs /srv/www/htdocs/<SITE_NAME>
ls -la /srv/www/htdocs/<SITE_NAME>
grep -rn 'fastcgi_pass\|upstream' /etc/nginx/nginx.conf /etc/nginx/conf.d/ /etc/nginx/default.d/
grep -rn 'include.*default\.d' /etc/nginx/nginx.conf /etc/nginx/conf.d/   # blocks whose PHP goes to www through default.d/php.conf
ps -o user= -C php-fpm | sort | uniq -c     # users the php-fpm workers run as
php -i | grep validate_permission
sudo supervisorctl status
systemctl list-timers laravel-schedule github-update-check
sudo -l                                     # ec2-user needs sudo
free -m
```

Note which pool user and which socket the site uses today: that's what a fallback to the shared site returns to. Note also which user the stock `www` pool runs as. If it's the web server's user (`nginx`), its workers can read every isolated site's group-readable files once `nginx` joins the site groups (step 1), because php-fpm gives a pool's workers their user's supplementary groups. Retire it once nothing needs it (step 8).

## 1. Create the group and user

```bash
sudo groupadd <SITE_GROUP>
sudo useradd --create-home --gid <SITE_GROUP> --shell /sbin/nologin \
    --comment "<SITE_NAME> site" <SITE_USER>
sudo chmod 700 /home/<SITE_USER>
```

- `nologin` is fine: `sudo -u <SITE_USER> <command>` runs the command directly, without a login shell. Use `sudo -u <SITE_USER> -H bash` (not `-i`) when you need an interactive shell as the site user.
- The home directory holds the deploy key and small config files (`-H` in the deploy helper points `HOME` at it). The Composer and npm caches are large, so they go under `/srv` (step 4), in case `/home` is on a small root volume.
- `--create-home` also copies the shell dotfiles from `/etc/skel` (`.bashrc`, `.bash_profile`, `.bash_logout`). Nothing needs them, and they're harmless, so leave them. Deploys and services run commands through `sudo -u` or a Supervisor/systemd `user=`, which start no shell that reads them, and `PATH` comes from sudo's `secure_path`. A hand-run `sudo -u <SITE_USER> -H bash` does read `.bashrc`, so it can hold a prompt or aliases, but never anything a deploy relies on. What the home directory does need: `.ssh` (step 2) and the Composer and npm config files (step 4). Git needs no `~/.gitconfig`: it runs as the site user, in repositories the site user owns.

Add `nginx` and `ec2-user` to the group:

```bash
sudo usermod -aG <SITE_GROUP> nginx
sudo usermod -aG <SITE_GROUP> ec2-user
```

- nginx picks up the new group only after a full restart (step 6), not a reload.
- `ec2-user` picks it up at its next login: log out and back in, or check with `id ec2-user`. systemd services started as `ec2-user` get it right away.

## 2. Deploy key

One read-only GitHub deploy key per site per environment. Create it as the site user. Give the full path: with `sudo -u`, `~` would expand to `ec2-user`'s home in your own shell.

```bash
sudo -u <SITE_USER> -H mkdir -m 700 /home/<SITE_USER>/.ssh
sudo -u <SITE_USER> -H ssh-keygen -t ed25519 -N '' \
    -C "<SITE_USER>@$(hostname) deploy key" -f /home/<SITE_USER>/.ssh/id_ed25519
sudo cat /home/<SITE_USER>/.ssh/id_ed25519.pub
```

Add the public key in GitHub: **repository → Settings → Deploy keys → Add deploy key**, read access only, titled with the environment (for example "QA server").

Accept GitHub's host key and test (expect "successfully authenticated … does not provide shell access"):

```bash
sudo -u <SITE_USER> -H ssh -o StrictHostKeyChecking=accept-new -T git@github.com
```

`REPO_URL` in `deploy.conf` must be the SSH form (`git@github.com:<REPO>.git`).

Once no shared site needs it, remove `ec2-user`'s old key from the repository's deploy keys (or from the GitHub account it belongs to) if nothing else uses it.

## 3. Site directory ownership and permissions

A new site starts with a site directory that holds the shared files every release links to. The deploy script creates `releases/` and the releases themselves.

```bash
sudo install -d -m 750 -o <SITE_USER> -g <SITE_GROUP> <SITE_PATH>
sudo -u <SITE_USER> -H mkdir -p <SITE_PATH>/releases \
    <SITE_PATH>/storage/app/public <SITE_PATH>/storage/app/private \
    <SITE_PATH>/storage/framework/cache/data <SITE_PATH>/storage/framework/sessions \
    <SITE_PATH>/storage/framework/views <SITE_PATH>/storage/logs
sudo -u <SITE_USER> -H touch <SITE_PATH>/releases/.successes
```

Then write `<SITE_PATH>/.env` and `<SITE_PATH>/deploy.conf` (from the repo's `deploy/deploy.conf`) as the site user, for example with `sudo -u <SITE_USER> -H nano <SITE_PATH>/.env`. Set their permissions:

```bash
sudo chmod 600 <SITE_PATH>/.env               # only the site user reads it; nginx has no need to
sudo chmod 640 <SITE_PATH>/deploy.conf        # ec2-user reads it through the group
```

The update check and the deploy script read `deploy.conf` as `ec2-user`.

If you're converting an existing site directory instead of starting fresh, the same result comes from `sudo chown -R <SITE_USER>:<SITE_GROUP> <SITE_PATH>`, then `sudo chmod 750 <SITE_PATH>`, then the two `chmod` commands above. That changes who can write to a live site, so it belongs in a maintenance window.

Leave the inside of the tree at its usual `755`/`644`. The `750` on the site directory already locks out everyone outside the group, and the group only needs read. Check that nginx can reach what it serves:

```bash
sudo -u nginx test -r <SITE_PATH>/current/public/index.php && echo ok
sudo -u nginx ls <SITE_PATH>/current/public/build/ | head -3
sudo -u nginx ls <SITE_PATH>/current/public/storage/ | head -3   # follows the storage:link symlink
```

**(follow-up)** `bootstrap/app.php` sets `umask(0002)` so `ec2-user` and the `www` pool's user could both write files the other created. Once everything runs as the site user, the group only needs read, and `umask(0027)` (dirs `750`, files `640`) fits better. Ship that change once no shared site runs the same code. (The deploy script no longer runs `chown`/`chmod` on `storage` and `bootstrap/cache`.)

## 4. Temp and cache directories

One flat temp directory per pool, used by PHP uploads, `sys_get_temp_dir()` and PHP sessions. Laravel itself keeps sessions in the database (`SESSION_DRIVER=database`), so the PHP session setting is only a guard against anything falling back to a shared directory.

It goes in the pool's own directory, `/var/lib/php/<SITE_USER>/` (the pool is named after the site user), following the distribution's layout: the stock pool uses `/var/lib/php/{session,wsdlcache,opcache}`. Package updates leave per-pool directories alone. The pool directory belongs to root, so the site user can only write to what's made for it inside.

If `/var/lib` is on a small root volume, that's fine: the temp directory only holds short-lived files (PHP deletes an uploaded file at the end of its request unless the app has moved it), and the large caches stay on `/srv` (below).

```bash
sudo install -d -m 755 -o root -g root /var/lib/php/<SITE_USER>
sudo install -d -m 700 -o <SITE_USER> -g <SITE_GROUP> /var/lib/php/<SITE_USER>/tmp
```

Let systemd recreate them if they go missing and clear temp files older than 10 days, in `/etc/tmpfiles.d/<SITE_USER>.conf`:

```
d /var/lib/php/<SITE_USER> 0755 root root -
d /var/lib/php/<SITE_USER>/tmp 0700 <SITE_USER> <SITE_GROUP> 10d
```

```bash
sudo systemd-tmpfiles --create /etc/tmpfiles.d/<SITE_USER>.conf
```

Keep the temp directory flat, without subdirectories. Aging also removes old empty directories, and a missing `upload_tmp_dir` breaks uploads.

Composer and npm caches, under the site directory on `/srv` instead of the site user's home on the root volume. The settings go in the site user's own config files (`~/.config/composer/config.json`, `~/.npmrc`), so they apply to the deploy script and to anything you run by hand as the site user:

```bash
sudo -u <SITE_USER> -H mkdir -p <SITE_PATH>/cache/composer <SITE_PATH>/cache/npm
sudo -u <SITE_USER> -H composer config --global cache-dir <SITE_PATH>/cache/composer
sudo -u <SITE_USER> -H npm config set cache <SITE_PATH>/cache/npm
# check: both should print paths under <SITE_PATH>/cache
sudo -u <SITE_USER> -H composer config --global cache-dir
sudo -u <SITE_USER> -H npm config get cache
```

These aren't aged by the tmpfiles rule. Clear them with `composer clear-cache` / `npm cache clean --force` as the site user if they grow too large. Check `du -sh /home/<SITE_USER>` after the first deploy: anything big there is another cache that needs moving.

## 5. php-fpm pool

`/etc/php-fpm.d/<SITE_USER>.conf`, filled in from the template [`deploy/php-fpm/pool.conf`](php-fpm/pool.conf). Its comments explain each setting. `site-setup/fill-pool-conf.sh <config file> <output file>` fills in the placeholders from a site's config file, and `site-setup/05-php-fpm-pool.sh` installs and loads the result. In short, the pool:

- runs as `<SITE_USER>:<SITE_GROUP>` and listens on `/run/php-fpm/<SITE_USER>.sock`, which only `nginx` can connect to
- uses `pm = ondemand` (no idle workers), with `pm.max_children`, `pm.process_idle_timeout` and `pm.max_requests` from the config file
- writes its slow log to `/var/log/php-fpm/<SITE_USER>-slow.log`, and sends PHP-level errors to the master log tagged with the pool name
- points uploads, `sys_get_temp_dir()`, PHP sessions and `TMPDIR` at `/var/lib/php/<SITE_USER>/tmp`
- limits PHP to `<SITE_PATH>/` and `/var/lib/php/<SITE_USER>/` with `open_basedir` (plus the `auto_prepend_file`'s directory, if one is set)
- optionally runs a hardening `auto_prepend_file` before every script
- sets every security-relevant directive with `php_admin_value`/`php_admin_flag`, which the app can't change with `ini_set()`
- takes `display_errors` from the config file (`DISPLAY_ERRORS`)

The template writes `$pool` wherever the pool's name repeats; php-fpm replaces it with the section name. `sudo php-fpm -tt` prints the parsed config with the values expanded, and `05-php-fpm-pool.sh` checks them. Tested on php-fpm 8.4: `$pool` expands in `listen`, `slowlog`, `php_admin_value[...]` and `env[...]`. The section name, `user` and `group` stay placeholders.

Decided:

- **`open_basedir`**: `<SITE_PATH>/:/var/lib/php/<SITE_USER>/`, plus the `auto_prepend_file`'s directory if one is set. The scripts build the value (`OPEN_BASEDIR` in `common.sh`).
  - Symlinked releases work: PHP checks the resolved path, and releases, the shared `storage` and `.env` all resolve inside the site directory.
  - The trailing slashes matter: without them, `<SITE_PATH>` would also match a sibling directory whose name starts with it.
  - Cost, accepted: PHP turns off its realpath cache for every request when `open_basedir` is set (`main/main.c`, `php_request_startup`), so each request resolves file paths on disk again.
- **`open_basedir` for CLI processes too:** the queue worker, the scheduler (and the artisan commands it starts) and SSR get the same `open_basedir` and temp directory from a per-site ini file, [`deploy/php-cli/open_basedir.ini`](php-cli/open_basedir.ini), installed by `05-php-fpm-pool.sh` as `/etc/php-cli.d/<SITE_USER>/open_basedir.ini` (root-owned).
  - PHP only reads it in processes started with `PHP_INI_SCAN_DIR=":/etc/php-cli.d/<SITE_USER>"`, which the Supervisor programs and the scheduler unit set (step 7). The leading `:` keeps PHP's usual `/etc/php.d`. A process started by one of them inherits it, which is what covers the scheduler's tasks: `schedule:run` starts each one as a new `php artisan` process, which a `php -d` flag wouldn't reach.
  - Deploys aren't restricted: `sudo` drops the variable, and Composer needs paths outside the site. Neither is artisan run by hand, unless it's started the same way (`sudo -u <SITE_USER> -H env PHP_INI_SCAN_DIR=":/etc/php-cli.d/<SITE_USER>" php artisan <command>`). `tinker` then warns about PsySH's history file in `$HOME`, which is harmless.
  - If a job or scheduled task fails with "open_basedir restriction in effect": comment out the `open_basedir` line in the ini file and restart the worker and SSR to lift it for all of the site's CLI processes, or drop `PHP_INI_SCAN_DIR` from one unit to lift it for that one alone. The ini file and each unit say how.
  - Tested with PHP 8.4's CLI: the restriction applies and is inherited by child processes, extensions still load, temp files go to the pool directory, and `artisan about`, `schedule:list` and `route:list` run normally.
  - Laravel turns PHP warnings into exceptions. Code that touches a path outside the list without `@` (a library probing a config file in `$HOME`, say) fails with "open_basedir restriction in effect" instead of quietly getting `false`. Check `storage/logs/laravel.log` and `/var/log/php-fpm/error.log` for that message while testing ("Verify", under step 9).
- **Not set, on purpose:** `disable_functions`. The separate user already provides the isolation.
- **`display_errors`:** `php_admin_flag`, from `DISPLAY_ERRORS` in the config file: `off` on production, `on` allowed elsewhere. It only affects errors PHP prints itself before Laravel boots; Laravel shows its own according to `APP_DEBUG`. With `on`, Laravel's own `ini_set('display_errors', 'Off')` has no effect, so a fatal error can show PHP's message as well as Laravel's error page.
- **`pm.max_children`:** the config file's default is 5, a starting guess for a small instance. Set each server's value once you've measured worker memory (see [server-memory-and-swap.md](server-memory-and-swap.md)). Sites on one instance share its memory, so a second site usually means lower values for both.
- **No php-fpm reload on deploy:** a reload of the master touches every pool. Instead, nginx passes the resolved release path to PHP (`$realpath_root`, step 6), so each request runs the release `current` points to when the request arrives, with no stale path from PHP's realpath cache. Old releases' scripts stay in OPcache until they're evicted, but nothing requests them.
- **OPcache: `opcache.validate_permission=1`.** OPcache is shared by all pools of one php-fpm master. With this set, a pool can only use a cached script its own user is allowed to read. It's a system-wide setting in `/etc/php.d/10-opcache.ini`, not a pool one, and takes a php-fpm restart, which briefly drops requests on every pool. Turn it on when the first isolated site is set up (step 8 has the commands); `05-php-fpm-pool.sh` warns while it's off. The cost is a permission check each time a worker uses a cached script, which shouldn't be noticeable.
- **`auto_prepend_file` (optional):** a hardening script to run before every script of the site, set as `AUTO_PREPEND_FILE` in the config file. It's off by default: the template lines for it start with `;if:AUTO_PREPEND_FILE;`, and the fill step uncomments them only when `AUTO_PREPEND_FILE` is set. It goes in the pool and in the CLI ini.
  - Its directory must be in `open_basedir`. PHP opens the prepend like any other script, so if `open_basedir` excludes it, every request fails before the app runs (tested). The scripts add the directory whenever the file is set.
  - One file can serve every site on the server. It must belong to root and be writable by no one else, in a directory that's the same. `05-php-fpm-pool.sh` checks that, and that the site user can read it, and stops if the file is missing.
  - `php -r` skips `auto_prepend_file`, so test it with a script file. `05-php-fpm-pool.sh` does that for the CLI ini: it checks that the prepend is the first file PHP loaded.
- **`opcache.file_cache`: not set.** It's a second cache level on disk, beside the shared memory, so it doesn't isolate pools (`opcache.validate_permission` does that). It speeds up the first requests after a php-fpm restart, but a site user who can write to it can also plant compiled code that survives a deploy.
- **It only isolates if no PHP runs as `nginx`.** `nginx` is in every site group, so a pool running as `nginx` passes the check for every site's scripts. Retire such a pool, or run it as a user of its own (step 8). `05-php-fpm-pool.sh` warns about any pool running as `nginx`.

Check the config and load it:

```bash
sudo php-fpm -t
sudo systemctl reload php-fpm
ls -l /run/php-fpm/                         # <SITE_USER>.sock owned by nginx:nginx, srw-rw----
```

The new pool is idle until nginx points at it (step 6), so this step can happen before the maintenance window.

## 6. nginx

Give the site a server block file of its own, `/etc/nginx/conf.d/<SITE_USER>.conf`, with root `<SITE_PATH>/current/public`, and send PHP to the new socket instead of the shared one. When it replaces a shared site's block, it uses the same `server_name` and certificate. Two enabled blocks with one name don't work (nginx warns "conflicting server name" and ignores the second), so only one of the two files may end in `.conf` at a time: write the new one as `<SITE_USER>.conf.disabled` and swap the names at the switch.

Amazon Linux's packages define `upstream php-fpm` (the `www` pool) in `conf.d/php-fpm.conf`, and `default.d/php.conf` uses it. If the site's server block includes `default.d/*.conf`, its PHP still goes to `www` no matter what you add, so check that first.

```nginx
upstream <SITE_USER>-fpm {
    server unix:/run/php-fpm/<SITE_USER>.sock;
}

server {
    root <SITE_PATH>/current/public;
    # ...
    location ~ \.php$ {
        fastcgi_pass <SITE_USER>-fpm;
        include fastcgi_params;
        # after the include: the release 'current' points to now, not the symlink path
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        # ... other existing fastcgi params ...
    }
}
```

`$realpath_root` is the document root with symlinks resolved. Passing it means PHP sees the release's own path (`<SITE_PATH>/releases/<timestamp>/public/index.php`), so a request that arrives after the deploy switches `current` runs the new release without a php-fpm reload (step 5). Use it in place of any `$document_root` in those two params. Leave `root` itself on the `current` symlink.

```bash
sudo nginx -t
sudo systemctl restart nginx                # restart, not reload, so workers pick up the new group
```

## 7. Supervisor and systemd units

| Unit | Runs as | Directory |
|---|---|---|
| `<SERVICE_PREFIX>-worker` (Supervisor) | `<SITE_USER>` | `<SITE_PATH>/current` |
| `<SERVICE_PREFIX>-ssr` (Supervisor) | `<SITE_USER>` | `<SITE_PATH>/current` |
| `<SERVICE_PREFIX>-schedule.{service,timer}` | `<SITE_USER>` | `<SITE_PATH>/current` |
| `<SERVICE_PREFIX>-update-check.{service,timer}` | `ec2-user` | `<SITE_PATH>` (holds `deploy.conf`) |

The three site-user units set `PHP_INI_SCAN_DIR=":/etc/php-cli.d/<SITE_USER>"`, which gives their PHP the site's `open_basedir` and temp directory (step 5). Each template says how to drop it for that unit if it causes problems.

Optional, for consistency with the pool: give the three site-user units the same `TMPDIR` for programs other than PHP (`environment=TMPDIR="/var/lib/php/<SITE_USER>/tmp",PATH=...` in Supervisor, `Environment=TMPDIR=/var/lib/php/<SITE_USER>/tmp` in systemd).

Install the systemd units without enabling them (`enable --now` happens at the switch):

```bash
sudo cp <SERVICE_PREFIX>-schedule.{service,timer} <SERVICE_PREFIX>-update-check.{service,timer} /etc/systemd/system/   # after filling placeholders
sudo systemctl daemon-reload
```

Supervisor starts a new `autostart=true` program as soon as `supervisorctl update` sees it. So keep the filled-in Supervisor files somewhere else (for example `/home/ec2-user/staged/`) until the switch, and copy them in then:

```bash
sudo cp <SERVICE_PREFIX>-{worker,ssr}.conf /etc/supervisor/conf.d/
sudo supervisorctl reread
sudo supervisorctl update                   # starts both
```

- **Node:** the site user has no nvm, so the build uses `/usr/bin/node` (dnf), the same as the SSR runtime.
- **Templates:** `deploy/supervisor/{worker,ssr}.conf` and `deploy/systemd/{schedule,update-check}.{service,timer}`; each file's header says what to fill in and the name to install it under.

## 8. Retire the stock `www` pool

Once no site's PHP runs in the stock `www` pool, retire it, and turn on `opcache.validate_permission` (step 5) if it isn't on yet. Then no PHP runs as `nginx`, and each pool only gets cached scripts its own user can read. When moving a shared site, do this at the switch, after the shared site is stopped.

Find out what still uses `www` first:

```bash
grep -rln 'fastcgi_pass' /etc/nginx/conf.d/          # server blocks that pass PHP somewhere
grep -rn 'include.*default\.d' /etc/nginx/nginx.conf /etc/nginx/conf.d/   # blocks whose PHP goes to www through default.d/php.conf
grep -n 'php-fpm' /etc/nginx/conf.d/php-fpm.conf      # the upstream named php-fpm is www's socket
```

- **Another site still runs PHP through `www`:** give it its own user and pool first, as a change of its own. This guide's steps carry over: user and group (step 1), ownership with `750` on its directory (step 3, the "converting an existing site directory" commands), a temp directory (step 4), a pool (step 5), and its server block's `fastcgi_pass` pointed at the new socket (step 6). `01-user-and-group.sh` and `05-php-fpm-pool.sh` work with a config file of its own (fill in `SITE_PATH` directly). `03-site-directory.sh`, `04-temp-and-cache.sh` and `06-nginx.sh` assume a Laravel site's layout (`releases/`, `storage/`, Composer and npm, `current/public`), so do those steps by hand. Check which of its directories PHP writes to: they have to belong to its new user.
- **The default server** in `nginx.conf` (for unknown hostnames) usually includes `default.d/*.conf`, so its PHP goes to `www` too. Once `www` is gone, a PHP request there gets a 502 instead, which is fine for a server nobody should be using.

`www.conf` is replaced with a comment rather than deleted: a package upgrade can put a deleted `www.conf` back, while a changed one is kept (the new version arrives as `www.conf.rpmnew`). The original is kept as `www.conf.orig` (php-fpm only loads `*.conf`) for a fallback that needs `www` again. The restart briefly drops requests on every pool:

```bash
sudo cp -p /etc/php-fpm.d/www.conf /etc/php-fpm.d/www.conf.orig
echo '; www pool retired; the original is www.conf.orig (see deploy/site-user-and-php-fpm-pool.md)' \
    | sudo tee /etc/php-fpm.d/www.conf
sudo sed -i.orig -E 's/^;?[[:space:]]*opcache\.validate_permission[[:space:]]*=.*/opcache.validate_permission=1/' /etc/php.d/10-opcache.ini
grep -q '^opcache.validate_permission=1' /etc/php.d/10-opcache.ini \
    || echo 'opcache.validate_permission=1' | sudo tee -a /etc/php.d/10-opcache.ini
sudo php-fpm -t && sudo systemctl restart php-fpm
ps -o user= -C php-fpm | sort | uniq -c       # root (the master) and site users only: no nginx
php -i | grep validate_permission             # => On
```

To bring `www` back (a fallback to a shared site), restore the copy and restart. Leave `opcache.validate_permission` on: a pool user that can read its own files is unaffected.

```bash
sudo cp -p /etc/php-fpm.d/www.conf.orig /etc/php-fpm.d/www.conf
sudo php-fpm -t && sudo systemctl restart php-fpm
```

Once no fallback needs `www`, delete `www.conf.orig` but keep the comment-only `www.conf`, so a package upgrade doesn't bring the pool back.

## 9. Switching a site on

For a new site, or at the switch when moving a shared site (after the first deployment, so `current` exists):

1. nginx: the site's block enabled (`.conf`), then `sudo nginx -t && sudo systemctl reload nginx`.
2. Supervisor programs: `./07-units.sh <config file> --activate` (they start right away).
3. Scheduler: `sudo systemctl enable --now <SERVICE_PREFIX>-schedule.timer`
4. Verify (below).
5. One deployment with the script, by hand, to check it end to end: `cd <SITE_PATH> && /usr/local/bin/site-deploy`
6. Then automatic deploys: `sudo systemctl enable --now <SERVICE_PREFIX>-update-check.timer`

"Not active" has to survive a reboot: a stopped timer starts again at boot if it's enabled, and Supervisor starts every `autostart=true` program it knows about. So to switch a site off (a shared site being replaced, or a fallback), **disable** its timers rather than stopping them, and **move** its Supervisor files out of `conf.d`.

When the deploy scripts change, reinstall them in `/usr/local/bin` (`deploy/bin/deploy-from-github.sh` as `site-deploy`, `deploy/bin/github-update-check.sh` as `site-update-check`); a deployment doesn't update them.

### Verify

```bash
ps -o user,pid,cmd -C php-fpm | grep -E '<SITE_USER>|pool'   # pool workers appear after the first request (ondemand)
ps -o user= -C php-fpm | sort | uniq -c                       # no nginx (or apache) once www is retired
php -i | grep validate_permission                             # On
sudo supervisorctl status                                     # only <SERVICE_PREFIX>-worker and -ssr
ps -eo user,cmd | grep -E 'queue:work|inertia:start-ssr|ssr/app.js' | grep -v grep   # all as <SITE_USER>
systemctl list-timers | grep -E 'schedule|update-check'       # only the <SERVICE_PREFIX>- ones
curl -sI https://<SITE_HOSTNAME>/ | head -1
sudo find <SITE_PATH> -not -user <SITE_USER> | head           # expect nothing
sudo tail /var/log/php-fpm/error.log
sudo php-fpm -tt 2>&1 | grep -E 'open_basedir|auto_prepend_file'   # the site's pool has open_basedir (and the prepend, if set)
sudo grep -c 'open_basedir restriction' /var/log/php-fpm/error.log <SITE_PATH>/storage/logs/laravel.log   # expect 0
sudo ls -l /var/lib/php/<SITE_USER>/tmp                       # owned by <SITE_USER>; holds upload files only briefly
sudo tr '\0' '\n' < /proc/$(pgrep -f 'queue:work' | head -1)/environ | grep PHP_INI_SCAN_DIR   # the worker has the site's CLI ini
sudo -u <SITE_USER> tail <SITE_PATH>/storage/logs/laravel.log
du -sh /home/<SITE_USER>                                      # small: caches are under <SITE_PATH>/cache
```

Then click through: a public page with SSR (view source shows rendered HTML), the map, an admin login, an image from `storage`, a file upload (Filament import wizard), a queued job (an edit that sends a review email) and the next scheduler minute (`journalctl -u <SERVICE_PREFIX>-schedule -n 5`). On a test environment, push a commit that fails on purpose to the site's branch to see the rollback and the failure email.

Afterwards, re-measure memory (PSS) as in [server-memory-and-swap.md](server-memory-and-swap.md).
