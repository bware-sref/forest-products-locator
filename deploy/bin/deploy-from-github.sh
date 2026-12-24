#!/bin/bash
# Laravel deployment script

# Usage:
# Expected to be invoked from a directory containing a configuration file.
# The name of the configuration file is specified via the CONFIG_FILE variable.
#
# Runs as ec2-user, which keeps sudo for supervisorctl. Everything that runs a program in the site directory
# (git, composer, npm, artisan, ln, rm, ...) goes through as_site_user, so the files belong to the site user (FILE_USER)
# and php-fpm, the queue worker and SSR, which run as that user, can write to them.
# Shell built-ins (cd, [[ -f ]]) can't go through sudo; they work because ec2-user is in the site group.
# Output redirections are opened by this shell, not by the command, so write site files with '| as_site_user tee'.
# See deploy/site-user-and-php-fpm-pool.md.

# exit on any error or undefined variable
set -eu

# we update this when deployment complete so if an error occurs we can decide whether to rollback or not
DEPLOYMENT_COMPLETE=0

# highest migration batch number recorded before this deployment ran migrations
# empty means we haven't reached the migration step, so there's nothing to roll back
PRE_MIGRATION_BATCH=""

# rollback state: set as the deployment puts the site into maintenance mode and stops the queue worker,
# and by the error handler once it has pointed 'current' back at the previous release
MAINTENANCE_ENABLED=0
WORKER_STOPPED=0
SYMLINK_RESTORED=0

# a copy of this deployment's output, and the commit being deployed, for the failure email
DEPLOY_LOG=""
DEPLOY_COMMIT=""

# run a command as the site user, with HOME set to the site user's home (for its deploy key and Composer/npm config)
# sudo resets the environment, so pass variables explicitly: as_site_user env NAME=value command
# shell functions can't cross sudo: wrap the commands inside a function, not the function
as_site_user() {
	sudo -u "$FILE_USER" -H -- "$@"
}

# let the site user read a file this script created in /tmp (mktemp makes it 0600), so artisan can include it in an email
grant_site_user_read() {
	setfacl -m "u:${FILE_USER}:r" "$1" || echo "Warning: couldn't give '${FILE_USER}' read access to '${1}' (is the acl package installed?). The email will be sent without it." >&2
}

# print every path under the given directories that isn't owned by the site user
# runs as root so a directory the site user can't enter can't hide anything
find_misowned() {
	sudo find "$@" ! -user "$FILE_USER" -print
}

# stop the queue worker, waiting for its current job to finish
# fine if the worker wasn't running (as on a first deployment), but fails if it's still running afterwards
stop_worker() {
	if sudo supervisorctl stop "$WORKER_PROGRAM"; then
		return 0
	fi

	local STATE
	STATE=$(sudo supervisorctl status "$WORKER_PROGRAM" 2>/dev/null | awk '{print $2}') || true
	case "$STATE" in
		STOPPED|EXITED|FATAL|BACKOFF)
			echo "Queue worker was not running (${STATE})."
			return 0
			;;
	esac
	echo "Error: queue worker '${WORKER_PROGRAM}' is in state '${STATE:-unknown}'." >&2
	return 1
}

# restart SSR through Supervisor
#
# Until the move to per-site users (2026-12), this ran 'php artisan inertia:stop-ssr' and let Supervisor's autorestart
# bring SSR back (commit 1d981f8). That works while SSR is running, but:
# - if SSR is FATAL (Supervisor gave up after a bad build made it crash on every start), stopping it does nothing and
#   nothing restarts it, so the deployment with the fix would time out waiting for SSR and roll back to the broken release;
#   'restart' starts the program whatever its state, so a fix deployment recovers on its own
# - 'restart' fails right away if SSR doesn't stay up for startsecs, instead of after the 30 second wait below
# - inertia:stop-ssr stops whatever listens on the port in INERTIA_SSR_URL; with several sites on one server, a wrong port
#   in one site's .env would stop another site's SSR, while 'restart' only touches this site's program (<prefix>-ssr)
restart_ssr() {
	sudo supervisorctl restart "$SSR_PROGRAM"
}

# print the highest batch number in the migrations table (0 if there are no migrations)
get_migration_batch() {
	as_site_user /usr/bin/php artisan tinker --no-ansi --execute='echo \Illuminate\Support\Facades\DB::table("migrations")->max("batch") ?? 0;'
}

# roll back any migrations applied by this deployment
# must run from the new release directory: the down() methods for new migrations only exist there
# returns non-zero if rollback was needed and failed
rollback_migrations() {
	if [[ -z "${PRE_MIGRATION_BATCH}" ]]; then
		echo "Migrations had not run yet. No database rollback needed."
		return 0
	fi

	cd "$NEW_RELEASE_PATH" || return 1

	local CURRENT_BATCH
	if ! CURRENT_BATCH=$(get_migration_batch) || [[ ! "$CURRENT_BATCH" =~ ^[0-9]+$ ]]; then
		echo "Error: unable to determine current migration batch ('${CURRENT_BATCH:-}')." >&2
		return 1
	fi

	if [[ "$CURRENT_BATCH" -le "$PRE_MIGRATION_BATCH" ]]; then
		echo "No migrations were applied during this deployment. No database rollback needed."
		return 0
	fi

	# 'migrate --force' puts every migration it runs into a single new batch,
	# so any batch above the one we recorded belongs to this deployment
	local BATCH
	for (( BATCH=CURRENT_BATCH; BATCH>PRE_MIGRATION_BATCH; BATCH-- )); do
		echo "Rolling back migration batch ${BATCH}..."
		if ! as_site_user /usr/bin/php artisan migrate:rollback --batch="$BATCH" --force; then
			echo "Error: rollback of migration batch ${BATCH} failed." >&2
			return 1
		fi
	done
	echo "Database migrations rolled back."
}

# point the 'current' symlink back at the previous release if this deployment already switched it
restore_symlinks() {
	local CURRENT_LINK="${SITE_PATH:-}/current"

	if [[ -z "${SITE_PATH:-}" || ! -L "$CURRENT_LINK" || "$(as_site_user readlink "$CURRENT_LINK")" != "${NEW_RELEASE_PATH:-}" ]]; then
		echo "'current' symlink was not switched to the failed release. No symlinks to restore."
		return 0
	fi

	if [[ -n "${PREVIOUS_RELEASE_PATH:-}" && -d "$PREVIOUS_RELEASE_PATH" ]]; then
		echo "Restoring 'current' symlink to previous release '${PREVIOUS_RELEASE_PATH}'..."
		as_site_user ln -nfs "$PREVIOUS_RELEASE_PATH" "$CURRENT_LINK" || return 1
		SYMLINK_RESTORED=1
	else
		# first deployment: there's nothing to go back to, so don't leave 'current' pointing at a directory we're about to delete
		echo "No previous release to restore. Removing 'current' symlink..."
		as_site_user rm -f "$CURRENT_LINK" || return 1
	fi
}

# get the queue worker and SSR running on the previous release again
# they run from 'current' under Supervisor, and a process's working directory is resolved when it starts,
# so anything started while 'current' pointed at the failed release has to be restarted
restore_services() {
	if [[ "${SYMLINK_RESTORED:-0}" -eq "0" && "${WORKER_STOPPED:-0}" -eq "0" ]]; then
		return 0
	fi

	if [[ -z "${PREVIOUS_RELEASE_PATH:-}" || ! -d "$PREVIOUS_RELEASE_PATH" ]]; then
		echo "No previous release to run the queue worker and SSR from."
		return 0
	fi

	# stop-then-start works whether the worker is currently running or was stopped by this deployment
	# (the 'stop' errors harmlessly if it's already stopped)
	echo "Restarting queue worker on the previous release..."
	sudo supervisorctl stop "$WORKER_PROGRAM" > /dev/null 2>&1
	sudo supervisorctl start "$WORKER_PROGRAM" || echo "Warning: failed to start queue worker. Run 'sudo supervisorctl start ${WORKER_PROGRAM}' manually." >&2

	if [[ "${SYMLINK_RESTORED:-0}" -gt "0" ]]; then
		# same approach as the deployment: Supervisor restarts SSR from 'current'
		echo "Restarting Inertia SSR on the previous release..."
		restart_ssr || echo "Warning: failed to restart Inertia SSR. Run 'sudo supervisorctl restart ${SSR_PROGRAM}' manually." >&2
	fi
}

# take the site out of maintenance mode if this deployment put it there
# must run before the failed release directory is removed, since that's the artisan we use
bring_site_up() {
	if [[ "${MAINTENANCE_ENABLED:-0}" -eq "0" ]]; then
		return 0
	fi

	echo "Taking site out of maintenance mode..."
	if (cd "$NEW_RELEASE_PATH" && as_site_user /usr/bin/php artisan up); then
		MAINTENANCE_ENABLED=0
	else
		echo "Warning: failed to take site out of maintenance mode. Run 'php artisan up' from '${SITE_PATH}/current' manually." >&2
	fi
}

# email the people in DEPLOY_FAILURE_NOTIFY_EMAILS (.env) that the deployment failed
# this script has no mail tools, so it asks Laravel to send it: from the previous release, which is known to work,
# or, when that one has no 'deploy:notify-failure' command yet (the first deployment that includes it), from the failed release if it got far enough to have its dependencies
# $1 is "site-down" when the rollback failed and the site was left in maintenance mode
# never fails the caller: an email that can't be sent mustn't get in the way of the rollback's exit status
notify_failure() {
	local NOTIFIED_FILE="${SITE_PATH:-}/.deploy-failure-notified"
	local SITE_DOWN_OPTION=()

	if [[ "${1:-}" == "site-down" ]]; then
		SITE_DOWN_OPTION=(--site-down)
	elif [[ -n "$DEPLOY_COMMIT" && -f "$NOTIFIED_FILE" && "$(as_site_user cat "$NOTIFIED_FILE")" == "$DEPLOY_COMMIT" ]]; then
		# the update check retries every 15 minutes, so don't send the same commit's failure over and over
		echo "Already sent a failure notice for commit ${DEPLOY_COMMIT}. Not sending another."
		return 0
	fi

	# the output of this script goes through 'tee', which can lag a moment behind the last messages
	sleep 1

	local DIR
	for DIR in "${PREVIOUS_RELEASE_PATH:-}" "${NEW_RELEASE_PATH:-}"; do
		if [[ -z "$DIR" || ! -f "${DIR}/vendor/autoload.php" ]]; then
			continue
		fi
		echo "Sending failure notice from '${DIR}'..."
		if (cd "$DIR" && as_site_user /usr/bin/php artisan deploy:notify-failure --no-interaction \
			--release="${NEW_RELEASE:-}" --branch="${BRANCH:-}" --commit="$DEPLOY_COMMIT" \
			--log-file="$DEPLOY_LOG" "${SITE_DOWN_OPTION[@]}"); then
			if [[ -n "$DEPLOY_COMMIT" ]]; then
				echo "$DEPLOY_COMMIT" | as_site_user tee "$NOTIFIED_FILE" > /dev/null
			fi
			return 0
		fi
	done

	echo "Warning: no failure notice was sent. Check DEPLOY_FAILURE_NOTIFY_EMAILS in '${ENV_PATH:-.env}'." >&2
	return 0
}

# email the people in DEPLOY_FAILURE_NOTIFY_EMAILS (.env) that a successful deployment had to fix file ownership
# $1 is the list of paths that weren't owned by the site user, one per line
# sent from the new release, which is live and working by now
# never fails the caller, like notify_failure
notify_ownership() {
	local LIST_FILE
	LIST_FILE=$(mktemp) || return 0
	printf '%s\n' "$1" > "$LIST_FILE"
	grant_site_user_read "$LIST_FILE"

	echo "Sending file ownership notice..."
	if ! (cd "$NEW_RELEASE_PATH" && as_site_user /usr/bin/php artisan deploy:notify-ownership --no-interaction \
		--release="$NEW_RELEASE" --branch="$BRANCH" --commit="$DEPLOY_COMMIT" \
		--owner="$FILE_OWNER" --file-list="$LIST_FILE"); then
		echo "Warning: no file ownership notice was sent. Check DEPLOY_FAILURE_NOTIFY_EMAILS in '${ENV_PATH}'." >&2
	fi

	rm -f "$LIST_FILE"
	return 0
}

# crude error handler
handle_error() {
	echo "An error occurred on line ${1}: ${BASH_COMMAND} failed."
	if [[ "${DEPLOYMENT_COMPLETE}" -gt "0" ]]; then
		echo "Error occurred after successful deployment. No need to rollback."
		exit 0
	fi

	# don't let set -e abort the handler partway through cleanup
	set +e

	# restore the previous release first so the site is serving known-good code as soon as possible
	if ! restore_symlinks; then
		echo "Error: failed to restore 'current' symlink. Point it at '${PREVIOUS_RELEASE_PATH:-<previous release>}' manually:" >&2
		echo "  ln -nfs ${PREVIOUS_RELEASE_PATH:-<previous release>} ${SITE_PATH:-<site path>}/current" >&2
	fi

	restore_services

	if ! rollback_migrations; then
		echo "Database rollback failed. Keeping failed release directory '${NEW_RELEASE_PATH}' so its migrations can be rolled back manually:" >&2
		echo "  cd ${NEW_RELEASE_PATH} && php artisan migrate:status && php artisan migrate:rollback --batch=<batch> --force" >&2
		echo "A migration that failed partway through may also have left partial schema changes (MySQL DDL is not transactional)." >&2
		if [[ "${MAINTENANCE_ENABLED:-0}" -gt "0" ]]; then
			# the database may not match the previous release's code, so a 503 is safer than serving it
			echo "Leaving the site in maintenance mode. Once the database is fixed, run 'php artisan up' from '${SITE_PATH}/current'." >&2
		fi
		notify_failure "$([[ "${MAINTENANCE_ENABLED:-0}" -gt "0" ]] && echo site-down)"
		exit 1
	fi

	bring_site_up

	# before the failed release is removed: it's the fallback to send from when there's no previous release with the command
	notify_failure

	if [[ -n "${NEW_RELEASE_PATH:-}" && -d "$NEW_RELEASE_PATH" ]]; then
		echo "Removing failed release directory '${NEW_RELEASE_PATH}'..."
		# cd out first: the handler may have been triggered while inside the release directory
		cd /
		# as root only if the site user can't: a failed ownership check means some of it may belong to someone else
		as_site_user rm -rf "$NEW_RELEASE_PATH" || sudo rm -rf "$NEW_RELEASE_PATH"
	else
		echo "Nothing to clean up!"
	fi
	exit 1
}

# trap errors and send them to handle_error with the line number where the error occurred
trap 'handle_error $LINENO' ERR

STAGES_COMPLETE=0


#
# required configs
# FILE_USER and FILE_GROUP are the site user and group, which own everything in the site directory
# SERVICE_PREFIX names this site's Supervisor programs: <prefix>-worker and <prefix>-ssr
REQUIRED_CONFIGS=("SITE_NAME" "BRANCH" "REPO_URL" "FILE_USER" "FILE_GROUP" "SERVICE_PREFIX")

# look for 'deploy.conf' in the current directory
CONFIG_FILE="$(pwd)/deploy.conf"

# Ensure config file exists in the current directory.
if [[ ! -f "$CONFIG_FILE" ]]; then
	echo "Error: no configuration file found in current directory." >&2
	exit 1
fi

# slurp up the configs
source "$CONFIG_FILE"

# base path of the web directories, the same default as github-update-check.sh
WWW_BASE_PATH=${WWW_BASE_PATH:-"/srv/www/htdocs"}

# releases to keep also has a default!
RELEASES_TO_KEEP=${RELEASES_TO_KEEP:-3}

# how long to wait after entering maintenance mode for in-progress web requests to finish before migrating
REQUEST_DRAIN_SECONDS=${REQUEST_DRAIN_SECONDS:-5}

# loop over the required configs to make sure none are empty
for REQ_CON in "${REQUIRED_CONFIGS[@]}"; do
	# indirect expansion to extract the value!
	# "${!variable_name}" evaluates to the value stored in variable_name
	# CONFIG_VALUE="${!REQ_CON}"

	if [[ -z "${!REQ_CON:-}" ]]; then
		echo "Error: required config '$REQ_CON' is empty or unset. Exiting..." >&2
		exit 1
	#else
		# verify the settings for testing
		#echo "${REQ_CON}: '${!REQ_CON}'"
	fi
done

if ! id -u "$FILE_USER" > /dev/null 2>&1; then
	echo "Error: FILE_USER '${FILE_USER}' is not a user on this server. Exiting..." >&2
	exit 1
fi

# set up additional variables to make our lives easier
SITE_PATH="${WWW_BASE_PATH}/${SITE_NAME}"
RELEASES_PATH="${SITE_PATH}/releases"
STORAGE_PATH="${SITE_PATH}/storage"
ENV_PATH="${SITE_PATH}/.env"
FILE_OWNER="${FILE_USER}:${FILE_GROUP}"
WORKER_PROGRAM="${SERVICE_PREFIX}-worker"
SSR_PROGRAM="${SERVICE_PREFIX}-ssr"
# releases named for timestamps in the format YYYYMMDDHHMMSS
NEW_RELEASE=$(date +"%Y%m%d%H%M%S")
NEW_RELEASE_PATH="${RELEASES_PATH}/${NEW_RELEASE}"
NEW_RELEASE_STORAGE="${NEW_RELEASE_PATH}/storage"

# verify all our variables have the values we expect
MY_STUFF=("SITE_PATH" "RELEASES_PATH" "STORAGE_PATH" "ENV_PATH" "FILE_OWNER" "WORKER_PROGRAM" "SSR_PROGRAM" "NEW_RELEASE" "NEW_RELEASE_PATH" "NEW_RELEASE_STORAGE")
#for MY_THING in "${MY_STUFF[@]}"; do
	# echo "${MY_THING}: ${!MY_THING}"
#done

# keep a copy of everything below for the failure email, as well as sending it to the terminal or journal as usual
# the email is sent by artisan, which runs as the site user, so it needs read access to the log
DEPLOY_LOG=$(mktemp)
grant_site_user_read "$DEPLOY_LOG"
exec > >(tee -a "$DEPLOY_LOG") 2>&1
trap 'rm -f "$DEPLOY_LOG"' EXIT

# one deployment at a time on this server, across all sites: building the front end takes most of the memory
# (the lock is released when this script exits)
# The lock file sits in a directory only the deploying account can write. In a shared, world-writable directory such
# as /tmp, any local account could create the file first and block every deployment. /run is emptied at boot, so the
# directory is created here (with sudo, as /run belongs to root) when it's missing. Every site on the server must deploy
# as the same account, since that account owns the directory.
DEPLOY_LOCK_DIR="/run/site-deploy"
if [[ ! -d "$DEPLOY_LOCK_DIR" ]]; then
	if ! sudo install -d -m 0700 -o "$(id -un)" -g "$(id -gn)" "$DEPLOY_LOCK_DIR"; then
		echo "Error: couldn't create the deployment lock directory '${DEPLOY_LOCK_DIR}'. Exiting..." >&2
		exit 1
	fi
fi
if [[ -L "$DEPLOY_LOCK_DIR" || "$(stat -c '%U %a' "$DEPLOY_LOCK_DIR")" != "$(id -un) 700" ]]; then
	echo "Error: '${DEPLOY_LOCK_DIR}' must be a directory (not a link) owned by '$(id -un)' with mode 700. Exiting..." >&2
	exit 1
fi
exec 9>> "${DEPLOY_LOCK_DIR}/deploy.lock"
if ! flock -n 9; then
	echo "Another deployment is running on this server. Waiting for it to finish..."
	flock 9
fi

echo "Begin deploying release '${NEW_RELEASE}' from branch '${BRANCH}' to ${SITE_NAME} as '${FILE_USER}'"

# some folks recommend putting the site in maintenance mode before deploying...

# remember what 'current' points to so we can restore it if this deployment fails
# empty on a first deployment, when there is no 'current' symlink yet
PREVIOUS_RELEASE_PATH=""
if [[ -L "${SITE_PATH}/current" ]]; then
	PREVIOUS_RELEASE_PATH=$(as_site_user readlink "${SITE_PATH}/current")
fi
echo "Previous release: '${PREVIOUS_RELEASE_PATH:-none}'"

echo "Creating new release directory '${NEW_RELEASE_PATH}'..."
as_site_user mkdir -p "$NEW_RELEASE_PATH"

# checkout a shallow clone of the specified branch
echo "Cloning branch '${BRANCH}' from ${REPO_URL} into ${NEW_RELEASE_PATH}..."
as_site_user git clone --depth 1 -b "$BRANCH" "$REPO_URL" "$NEW_RELEASE_PATH"

DEPLOY_COMMIT=$(as_site_user git -C "$NEW_RELEASE_PATH" rev-parse HEAD)
echo "Deploying commit '${DEPLOY_COMMIT}'."

# enter new release directory
echo "Entering release directory '${NEW_RELEASE_PATH}'..."
cd "$NEW_RELEASE_PATH"

# symlink the shared .env file
echo "Creating symlink to shared .env file '${ENV_PATH}'..."
as_site_user ln -nfs "$ENV_PATH" .env

# remove the storage directory we just checked out
echo "Removing local storage directory '${NEW_RELEASE_STORAGE}'..."
as_site_user rm -rf "$NEW_RELEASE_STORAGE"

# create symlink to shared storage
echo "Creating symlink to shared storage directory '${STORAGE_PATH}'..."
as_site_user ln -nfs "$STORAGE_PATH" storage

# no chown/chmod needed: php-fpm, the queue worker and SSR run as the site user, which owns everything here,
# and its files get the site group, which only needs to read them (nginx serves public/ and storage/app/public)

# install composer packages
# (the Composer and npm caches are set in the site user's own config: see deploy/site-user-and-php-fpm-pool.md)
echo "Installing composer packages..."
as_site_user /usr/bin/composer install --no-interaction --prefer-dist --optimize-autoloader

# link laravel storage
echo "Linking Laravel storage..."
as_site_user /usr/bin/php artisan storage:link

# install NPM packages
echo "Installing Node packages..."
as_site_user /usr/bin/npm install

# run npm audit fix to update package vulnerabilities
# this should really happen in dev because it updates package.json which is stored in repo
#echo "Running 'npm audit fix' to update vulnerable packages..."
#npm audit fix --force

# adjust node head size before building front-end to (hopefull) avoid OOM issues
# rec for max-old-space-size is <memory - 512MB>
# server only has 916Mi, so 916-512 = 404, which probably won't do.
# let's just use 750MB and see what happens
# (passed through 'env' because sudo doesn't keep this script's environment)
NODE_OPTIONS=--max-old-space-size=750

# build front-end assets
echo "Building front-end assets..."
# needs to be npm run build:ssr
as_site_user env NODE_OPTIONS="$NODE_OPTIONS" /usr/bin/npm run build:ssr

# rebuild config and view caches
echo "Dumping and rebuilding caches..."
as_site_user /usr/bin/php artisan optimize

# anything the site user doesn't own was created by a command above that isn't run through as_site_user
# fail now, while the live site is still untouched, rather than switch to a release php-fpm may not be able to write to
# (storage is shared, so it's checked too: 'optimize' writes compiled views there)
echo "Checking that '${FILE_USER}' owns everything in the new release and shared storage..."
MISOWNED=$(find_misowned "$NEW_RELEASE_PATH" "$STORAGE_PATH")
if [[ -n "$MISOWNED" ]]; then
	echo "Error: $(wc -l <<< "$MISOWNED") paths aren't owned by '${FILE_USER}'. A command in this script isn't run through as_site_user. The first 50:" >&2
	head -n 50 <<< "$MISOWNED" >&2
	echo "Fix the script. Files in shared storage stay as they are, so fix those too before the next deployment:" >&2
	echo "  sudo find ${STORAGE_PATH} ! -user ${FILE_USER} -exec chown -h ${FILE_OWNER} {} +" >&2
	false
fi
echo "Ownership OK."

#
# Everything above only touches the new release directory, so the live site keeps serving the previous release.
# Everything from here to 'artisan up' changes shared state (database, 'current', running services),
# so it happens in maintenance mode. That keeps any code from running against a database that doesn't match it,
# for the few seconds between migrating and switching releases (and while rolling back, if anything fails).
#

# storage/ is shared across releases and the file maintenance driver writes storage/framework/down,
# so running 'down' from the new release also takes down the live (previous) release
# if someone already put the site in maintenance mode on purpose, leave it that way when we're done
if [[ -f "${STORAGE_PATH}/framework/down" ]]; then
	echo "Site is already in maintenance mode. It will be left in maintenance mode after deployment."
else
	echo "Putting site into maintenance mode..."
	# set before running it so the error handler still tries 'up' if 'down' fails partway
	MAINTENANCE_ENABLED=1
	as_site_user /usr/bin/php artisan down
fi

# new requests now get a 503, but requests already in progress run to completion
# give them a moment to finish before we change the database out from under them
echo "Waiting ${REQUEST_DRAIN_SECONDS} seconds for in-progress requests to finish..."
sleep "$REQUEST_DRAIN_SECONDS"

# maintenance mode stops the worker from starting new jobs, but not one already running
# 'supervisorctl stop' sends TERM, which lets the worker finish its current job before exiting,
# and doesn't return until it has (or until stopwaitsecs in the worker's Supervisor config runs out and Supervisor kills it)
echo "Stopping queue worker (waits for the current job to finish)..."
WORKER_STOPPED=1
stop_worker
echo "Queue worker stopped."

# record the current migration batch so we can roll back this deployment's migrations if a later step fails
echo "Recording current migration batch..."
# use a temp variable so PRE_MIGRATION_BATCH stays empty (no rollback attempted) unless we got a valid number
MIGRATION_BATCH_OUTPUT=$(get_migration_batch)
if [[ ! "$MIGRATION_BATCH_OUTPUT" =~ ^[0-9]+$ ]]; then
	echo "Error: unexpected migration batch value '${MIGRATION_BATCH_OUTPUT}'." >&2
	false
fi
PRE_MIGRATION_BATCH="$MIGRATION_BATCH_OUTPUT"
echo "Current migration batch: ${PRE_MIGRATION_BATCH}"

# run DB migrations
echo "Running DB migrations..."
as_site_user /usr/bin/php artisan migrate --force

# update current symlink BEFORE starting the queue worker and restarting SSR:
# Supervisor runs them from 'current', and a process resolves its working directory when it starts,
# so starting them first would leave them running the previous release's code
# (we stay in the new release directory so the artisan commands below still work)
echo "Updating current symlink to point to latest release '${NEW_RELEASE}'..."
as_site_user ln -nfs "$NEW_RELEASE_PATH" "${SITE_PATH}/current"

# start the worker on the new release; it won't pick up jobs until the site is back up
# (no 'queue:restart' needed: the worker was fully stopped, so no old worker is left to signal)
echo "Starting queue worker..."
sudo supervisorctl start "$WORKER_PROGRAM"
WORKER_STOPPED=0
echo "Queue worker started."

# restart Inertia SSR from 'current'
echo "Restarting Inertia SSR..."
restart_ssr
echo "Waiting for Inertia SSR to answer..."
# inertia:check-ssr exits with an error until SSR is listening
# but we can use 'until' to handle this because it suppresses errors on the command it executes!
SSR_TIMEOUT=30
SSR_ELAPSED=0
# until checks for exit code 0 (all good (or at least no bad))
until as_site_user /usr/bin/php artisan inertia:check-ssr > /dev/null 2>&1; do
	if [ "$SSR_ELAPSED" -ge "$SSR_TIMEOUT" ]; then
		echo "Error: Inertia SSR failed to restart within ${SSR_TIMEOUT} seconds." >&2
		# a plain 'exit' bypasses the ERR trap, so call the handler directly to roll back and clean up
		handle_error $LINENO
	fi
	sleep 1
	SSR_ELAPSED=$((SSR_ELAPSED + 1))
done
echo "Inertia SSR restarted."

if [[ "$MAINTENANCE_ENABLED" -gt "0" ]]; then
	echo "Taking site out of maintenance mode..."
	as_site_user /usr/bin/php artisan up
	MAINTENANCE_ENABLED=0
fi

# return to site directory
echo "Entering site directory '${SITE_PATH}'..."
cd "$SITE_PATH"

# record our success to better know what to clean up
echo "$NEW_RELEASE" | as_site_user tee -a "${RELEASES_PATH}/.successes" > /dev/null

# update our flag that indicates the important part is done
# this lets us avoid keeping track of the line number where deployment has finished
# (from here on, an error ends the script without rolling back)
DEPLOYMENT_COMPLETE=1
echo "Deployment complete."

# a later failure is a new problem, so it should be emailed even for a commit we already reported
as_site_user rm -f "${SITE_PATH}/.deploy-failure-notified"

# the release is live and working, so don't fail it over file ownership: fix it, and email the list so the script gets fixed
echo "Checking that '${FILE_USER}' owns everything in '${SITE_PATH}'..."
# '|| true': an error here would end the script before cleanup (see DEPLOYMENT_COMPLETE)
MISOWNED=$(find_misowned "$SITE_PATH") || true
if [[ -n "$MISOWNED" ]]; then
	echo "Warning: $(wc -l <<< "$MISOWNED") paths weren't owned by '${FILE_USER}'. A command in this script isn't run through as_site_user. The first 100:" >&2
	head -n 100 <<< "$MISOWNED" >&2
	echo "Changing their owner to '${FILE_OWNER}'..."
	sudo find "$SITE_PATH" ! -user "$FILE_USER" -exec chown -h "$FILE_OWNER" {} + \
		|| echo "Warning: couldn't fix all of them. Run: sudo find ${SITE_PATH} ! -user ${FILE_USER} -exec chown -h ${FILE_OWNER} {} +" >&2
	notify_ownership "$MISOWNED"
else
	echo "Ownership OK."
fi

echo "Cleaning up old stuff..."
cd "$RELEASES_PATH"

echo "Deleting failed releases..."
# release directories that do NOT appear in .successes
FAILED_RELEASES=$(as_site_user find . -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | as_site_user grep -vxF -f .successes) || true
if [[ -n "$FAILED_RELEASES" ]]; then
	# display the directories we are about to delete
	echo "$FAILED_RELEASES"
	while IFS= read -r RELEASE; do
		as_site_user rm -rf -- "$RELEASE"
	done <<< "$FAILED_RELEASES"
else
	echo "No failed releases found."
fi

echo "Deleting old successful releases..."
# release names are timestamps, so sorting by name is oldest first; keep the newest RELEASES_TO_KEEP, counting this one
OLD_RELEASES=$(as_site_user find . -mindepth 1 -maxdepth 1 -type d ! -name "$NEW_RELEASE" -printf '%f\n' | sort | head -n -"$((RELEASES_TO_KEEP - 1))")
if [[ -n "$OLD_RELEASES" ]]; then
	# display the directories we are about to delete
	echo "$OLD_RELEASES"
	while IFS= read -r RELEASE; do
		as_site_user sed -i -e "/^${RELEASE}\$/d" .successes
		as_site_user rm -rf -- "$RELEASE"
	done <<< "$OLD_RELEASES"
else
	TOTAL_STORED_RELEASES=$(as_site_user find . -maxdepth 1 -mindepth 1 -type d -printf '%f\n' | wc -l)
	printf 'There are only %s successful releases, which is less than or equal to %s, the defined number to retain.\n' "$TOTAL_STORED_RELEASES" "$RELEASES_TO_KEEP"
fi

echo "Stored releases:"
as_site_user find . -maxdepth 1 -mindepth 1 -type d -printf '%f\n' | sort -r

echo "Finished deploying ${NEW_RELEASE}."
