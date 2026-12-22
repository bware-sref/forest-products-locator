# Forest Products Network (FPN)

A public directory and map of forest products businesses (sawmills and other wood-using mills) in the southern United States, with a state page for each state and a review workflow for keeping the listings accurate.

- **Visitors** find mills on a map or list, filter by state, mill type, wood species and distance, submit a new business, suggest an edit, read the FAQs, and contact the team.
- **Reviewers** (State Agents, Administrators, Superadmins) approve or reject submissions by email link or from the admin dashboard.
- **Admins** manage mills, states, counties, mill types, wood species, FAQs, users and roles, run spreadsheet and ArcGIS imports, and watch the job queue, all at `/admin`.

## Stack

| Layer     | What                                                                                       |
| --------- | ------------------------------------------------------------------------------------------ |
| Backend   | Laravel 13, PHP 8.4, MySQL 8.4 locally (QA runs MariaDB 11.4)                              |
| Frontend  | Inertia 3, React 19, TypeScript, Tailwind 4, shadcn/ui, Leaflet maps, Wayfinder for routes |
| Admin     | Filament 5 at `/admin`, with mandatory two-factor sign-in                                  |
| Access    | Spatie Permission (roles and `table.action` permissions seeded from `database/data/`)      |
| Auditing  | Spatie Activitylog 5 (Admin → Activity Log)                                                |
| Geocoding | AWS Location Service, behind `GeocodeMill` and related jobs                                |
| Queues    | Database queue, with a Filament view of pending and failed jobs (Superadmins)              |
| Tests     | Pest 4, including Playwright browser and axe accessibility tests                           |
| Local dev | Laravel Sail                                                                               |

## Local setup

Use Sail for everything, and run artisan as the `sail` user (`sail artisan` does this; commands run as root leave root-owned files that break the app).

```bash
cp .env.example .env
composer install
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail npm install
./vendor/bin/sail npm run build      # or: sail composer dev
```

Notes:

- Run npm through Sail. A host `npm run build` fails because Wayfinder calls `php`.
- Fill in the AWS credentials in `.env` for geocoding. Use the IAM key pair (`AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY`); `AWS_LOCATION_API_KEY` is unused.
- Mail goes to Mailhog locally. Map, rate limit and geocoding settings are all in `.env.example` with comments.
- Job queue work (geocoding, emails, imports) needs a worker: `sail artisan queue:work`, or `sail composer dev`.

## Tests and linting

```bash
./vendor/bin/sail test                        # full suite, including browser tests
./vendor/bin/sail test --exclude-group=network   # skip tests that call outside services (e.g. offline)
./vendor/bin/sail bin pint                    # PHP formatting
./vendor/bin/sail npm run lint                # ESLint
./vendor/bin/sail npm run format              # Prettier
./vendor/bin/sail npm run types               # tsc
```

Run the full suite and lint before pushing. Don't run two full suite runs at once, since browser tests share servers and ports. Create a `State` first when writing factories.

**Browser tests need the frontend served.** They load real pages in Chromium, so one of these must be running first:

- the Vite dev server (`sail composer dev` or `sail npm run dev`), which also serves SSR, or
- built assets plus the SSR server (`sail composer dev:ssr`, which builds then starts SSR). Rebuild after frontend changes.

`public/hot` marks a running dev server. Recreating the container (`sail up -d`) or a crash kills the server but leaves `public/hot` behind; delete it, or restart the dev server. The browser tests check this before they start and stop with the fix; see `assertBrowserFrontendIsServed()` in `tests/Pest.php`. They are in the `browser` group, so `sail test --exclude-group=browser` skips them (CI does this).

## Where things are

| Path                              | What                                                                       |
| --------------------------------- | -------------------------------------------------------------------------- |
| `app/Filament/`                   | Admin panel resources, pages and widgets                                   |
| `app/Jobs/`                       | Background jobs, such as `GeocodeMill` and the import and review jobs      |
| `app/Console/Commands/`           | Imports (`mills:import-file`, `mills:import-arcgis`), sitemap, statistics  |
| `app/Models/Mill.php`             | The core model: statuses, geocoding and review behavior                    |
| `resources/js/`                   | React pages and components (Inertia)                                       |
| `database/data/`                  | Seed data for permissions and roles                                        |
| `deploy/`                         | Deployment scripts, Supervisor configs and systemd units; see [deploy/readme.md](deploy/readme.md) |
| `docs/testing/`                   | UAT tester scripts; see [docs/testing/README.md](docs/testing/README.md)   |
| `docs/accessibility/`             | WCAG 2.2 AA audit findings and manual test plan                            |
| [CHANGELOG.md](CHANGELOG.md)      | Notable changes and behavior differences, newest first                     |

The `zed:*` artisan commands are hand-run maintenance tools (re-mapping counties, states, mill types and so on). They only force or override data when you ask them to.

## Environments

- **Local:** Sail.
- **QA:** https://fpn.sref.info, a small AWS instance running MariaDB on RDS. Test against it before anything else; verify raw SQL on both MySQL and MariaDB.
- **Production:** not built yet.

Deploys run `deploy/bin/deploy-from-github.sh`: it builds a release, migrates in maintenance mode, switches the `current` symlink, restarts the queue worker and the Inertia SSR server, and rolls everything back if a step fails. The scheduler must be running (a systemd timer, see [deploy/readme.md](deploy/readme.md#scheduler-systemd-timer)); it captures the daily statistics snapshot and sends the hourly failed-job digest, the urgent failed-job alert and the stalled-queue alert.

## Contributing

Work on a branch, open a pull request into `main`, and let CI (lint and tests) pass. When a change alters code behavior or what testers see, update the changelog, and the tester scripts under `docs/testing/tester-scripts/` (then run `bash docs/testing/build-tester-scripts.sh`).
