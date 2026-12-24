# Changelog

Notable code changes and behavior differences, newest first.

Entries before 2026-12-16 were backfilled from git history (mostly pull request titles and commit messages), so they are summaries, not a complete record, and some dates are approximate. Routine Dependabot and package-update merges are not listed individually. From here on, add entries as work is finished, including major version upgrades of packages (framework, Filament, Inertia, Spatie and so on) but not minor or patch bumps, docs or test-script updates.

## 2026-12-24

### Added
- **Per-site user and php-fpm pool.** Each site can run as its own Linux user with its own php-fpm pool instead of the shared deploy account and `www` pool. `deploy/site-user-and-php-fpm-pool.md` walks through converting a shared site or setting up a new one, and `deploy/site-setup/` has a script per step, driven by a per-site `site-setup.conf`. New templates: `deploy/php-fpm/pool.conf` (per-pool socket, temp and session directories under `/var/lib/php/<pool>/`, `open_basedir` and other security settings as admin values, `display_errors` per site) and `deploy/php-cli/open_basedir.ini`, which the queue worker, SSR and scheduler load through `PHP_INI_SCAN_DIR`.
- **Ownership check during deployment.** The deployment fails before maintenance mode if anything in the new release or the shared `storage` isn't owned by the site user. After the site is back up, the new `deploy:notify-ownership` command emails `DEPLOY_FAILURE_NOTIFY_EMAILS` a list of any files it had to fix.

### Changed
- **The deploy script runs everything in the site directory as the site user** (`FILE_USER`), and no longer runs `chown`/`chmod` on `storage` and `bootstrap/cache`. `FILE_USER`, `FILE_GROUP` and the new `SERVICE_PREFIX` in `deploy.conf` are required. The scripts are now installed as `/usr/local/bin/site-deploy` and `/usr/local/bin/site-update-check`, and the update check runs git as the site user.
- Supervisor and systemd templates renamed to `deploy/supervisor/{worker,ssr}.conf` and `deploy/systemd/{schedule,update-check}.*`, with program and unit names from `SERVICE_PREFIX`. SSR restarts through `supervisorctl restart`, which also recovers a program stuck in `FATAL`.
- Only one deployment runs at a time on a server; another one waits. The lock is in `/run/site-deploy/`, owned by the deploying account, so every site on a server must deploy as the same account.

## 2026-12-22

### Added
- **Deployment failure email.** When a deployment fails and is rolled back, `deploy-from-github.sh` runs the new `deploy:notify-failure` command from the previous release, which emails the addresses in `DEPLOY_FAILURE_NOTIFY_EMAILS` the branch, commit and end of the deployment log. A commit that already failed isn't emailed again on the update check's next try, and a rollback that leaves the site in maintenance mode is always emailed and marked urgent.

### Changed
- Removed the unused `NOTIFY_ON_FAIL` setting from `deploy/deploy.conf`; the recipients are now `DEPLOY_FAILURE_NOTIFY_EMAILS` in `.env`.

## 2026-12-18

### Added
- **Queue alerts in the admin panel.** Superadmins now have a notification bell in the panel. The urgent failed job and stalled queue alerts put a notice there as well as emailing, with a link to the jobs. It appears within 30 seconds on an open page, is written without using the queue, and follows the same `JOB_ALERT_*` thresholds and cooldowns. New `notifications` table and `alert_markers.panel_notified_at` column.
- **Failed job digest.** Superadmins and Administrators get at most one email an hour listing the jobs that failed since the last one, grouped by job and error. Nothing is sent when nothing failed. It is sent directly rather than through the queue, and needs the scheduler running. New `alert_markers` table.
- **Urgent failed job alert.** Superadmins are emailed straight away when more than 20 jobs fail within a minute, at most once every 30 minutes. Set `JOB_ALERT_URGENT_THRESHOLD`, `_WINDOW_MINUTES` and `_COOLDOWN_MINUTES` to change that; a threshold of 0 turns it off.
- **Stalled queue alert.** Superadmins are emailed when a queued job has waited more than 10 minutes and no worker is processing anything (for example, the worker is down), with a reminder every hour while it lasts. Set with `JOB_ALERT_STALLED_THRESHOLD_MINUTES` and `_COOLDOWN_MINUTES`.

## 2026-12-16

### Added
- **Queue admin panel.** A **Queue** group in the admin menu with **Pending Jobs** and **Failed Jobs** pages (`/admin/queue/pending`, `/admin/queue/failed`), each with a count badge, a queue filter and a 15-second refresh. Failed Jobs shows the full error and stack trace, and can retry (one or many) or delete jobs. Pending Jobs can delete a stuck job, which then never runs.
- New `queue.see` and `queue.edit` permissions, given to Superadmins only for now. A migration adds them.

### Changed
- **Geocoding failures are no longer silent.** Admin-triggered lookups (`Mill::geocodeIfNeeded()` after an edit or approved submission, and `Mill::queueGeocodeLookup()` for **Look up location**) no longer dispatch `GeocodeMill` with `allowFailures`. A lookup that errors now fails the job and appears under Queue → Failed Jobs. This might affect the import process.
- **Invalid mills are restored once located.** New `Mill::restoreIfLocated()` sets an Invalid mill back to Approved once it has coordinates, whether a `GeocodeMill` lookup found them or an admin entered them (checked at admin save). A lookup that finds nothing leaves the mill Invalid.

## 2026-12-15

- **"Needs attention" panel** on the admin dashboard and state pages, with matching Mills filters and an enum of attention states: Not on the map, Map pin may be wrong, Invalid, No county, Stuck in Pending. Dropped `mills.needs_review`.
- **Geocode after edits.** Changing a mill's physical address queues a new lookup. Added **Look up location** actions (single and bulk) for mills lacking coordinates, and counties are backfilled when the mill has none.
- **Filament two-factor authentication** enabled for the admin panel; setup is mandatory at next login.

## 2026-12-14

- Upgraded Spatie Activitylog to v5 (new migration; changes stored in `attribute_changes`), Spatie Permission to 8.x, and maatwebsite/excel to 4.x.

## 2026-12-07 to 2026-12-11

- **Backpack removed and Filament adopted for the whole admin panel** (at `/admin`): Mills, Users/Roles/Permissions, Counties, Mill Types, Wood Species, Activity Log, Statistics, and the file import. Fortify removed.
- **Spreadsheet import** rebuilt as a Filament wizard and command; used for the Florida file. `mills.mill_name` is now required.
- **State pages** redesigned (hero images, Forest Overview, page SEO fields); state hero images are deleted after a replacement is saved.
- Fixed foreign keys between mills and counties.
- Dark-mode contrast fix.

## 2026-12-01 to 2026-12-04

- Installed Filament (spike). Fixed an FAQ published-state bug.
- Mill export gained the new mill columns; the export route no longer collides with a specific mill, and export rate limits and error handling were adjusted.
- More geolocation states and tests.
- State abbreviations redirect to state URLs; added a scope to replace `State::$southernStates`.
- Accessibility fixes for the map, home-page cards, logo alt text, assistance card headings and focus states.


## 2026-11-17 to 2026-11-24

- **Sitemap:** `Mill` is sitemappable and a command generates `sitemap.xml`.
- **FAQs:** categories removed; the page uses accordions and FAQ search was reworked to match. FAQ content is seeded from `docs/content/`.
- Default search radius changed from 50 to 25 miles; added 5-mile increments between 25 and 50.

## 2026-11-09 to 2026-11-13

- **Mill filters** moved from a dialog to a sheet, with active-filter pills, a **Show Results** button, and filters kept for the browser session. Selecting a location sets the radius to 50 miles.
- **FAQs searchable.**
- **Approve and reject notices** emailed to submitters, including the rejection reason; added `mill_edits.rejection_reason` and `submitter_notified_at`, a command to reset a mill edit's review status, and a trait to prefix subjects outside production.
- Map settings (center, zoom, tiles, attribution) moved to environment configuration.
- Mill listings hide empty species and type values.
- Fixed title casing of OSB and MDF, and mill type parsing.

## 2026-11-02 to 2026-11-06

- **Activity log** added (Spatie Activitylog), including changes to many-to-many relationships and source labels, with an admin page.
- **Statistics** pages rebuilt, with new migrations.
- **Accessibility audit** follow-up: color contrast, landmarks, aria labels, screen reader announcements of result counts, and a manual test plan (`docs/accessibility/`).
- Mill status messaging; all mills show in the admin list.
- Rate limits became configuration values.
- Mill coordinates are stored as decimals.
- Review emails go to state agents first, with state contacts only as a fallback; users limited to one role.

## 2026-10-29 to 2026-10-30

- Radius search uses a true circle test, with fixes for ordering and rounding.
- Added `mills.needs_geocode`, a geocode trigger on admin saves, and a `zed:geocode-mill` force option.
- Removed unused models (State resource, Agent) and added factories and many tests.
- Fixed SVG uploads in the admin panel.

## 2026-10-01 to 2026-10-20

- **State agent access control:** list views are limited to the agent's state and a state hub was added, with more permission checks across the admin menu.
- FAQ answers are rich text, with a sticky category navigation, smooth scrolling and screen reader friendly markup.
- Mill types and wood species names are unique.
- Single mill listings show contact name, title, second phone and second email.
- Map tile attribution fixes; admin color scheme meets WCAG 2.2 AA.
- Fixed address replacement bug and over-aggressive mill type roll-up in imports.

## 2026-09

- **Add and edit mills:** visitors can submit new businesses and suggested edits, which go to reviewers.
- **Bot protection** (honeypots) and **rate limiting** for the contact, mill and export routes; Inertia error pages styled to match the site.
- Deployment script rolls back migrations when a release fails; QA emails get a subject prefix.
- Map tiles switched to OpenStreetMap with attribution.
- Animated counters on state pages, a refactored hero, and all physical address fields required.

## 2026-08

- **State pages** with additional fields and forest imagery, custom location search, secondary navigation, view transitions, and a loading state for the mill list.
- **SEO** metadata and **server-side rendering** (Inertia SSR) with deployment support; Inertia 3.
- **Browser (Playwright) and accessibility tests** with Pest.

## 2026-06 to 2026-07

- **Mill imports** from files and from ArcGIS services for multiple states, run as queued jobs.
- Role and permission based access (ACL); state resources managed in the admin panel.
- Admin statistics; skip-to-content link; password reset fix.

## 2026-01 to 2026-05

- Initial application: Laravel with Inertia and React, running in Laravel Sail (with phpMyAdmin and Mailhog).
- Interactive mill map and list backed by the database, with filters and location search.
- Backpack admin panel; state resources page; FAQs; Contact Us form; Excel export of mills; state agent role; extracted components; mobile styles.
