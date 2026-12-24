#!/bin/bash

# After checkout, move this file to /usr/local/bin or similar.

# Usage:
# Expected to be invoked from the site directory (the one containing 'deploy.conf'),
# the same as deploy-from-github.sh. The systemd service sets WorkingDirectory for this.
# All site-specific values come from deploy.conf; nothing needs editing in this file.
# Uses SITE_NAME, BRANCH, FILE_USER, and optionally SYMLINK_NAME, WWW_BASE_PATH, and DEPLOY_SCRIPT.
#
# Runs as ec2-user, like the deploy script it starts, but runs git as the site user (FILE_USER):
# the GitHub deploy key is the site user's, and git refuses to work in a repository another user owns.

# exit on undefined variables
set -u

# look for 'deploy.conf' in the current directory
CONFIG_FILE="$(pwd)/deploy.conf"

if [[ ! -f "$CONFIG_FILE" ]]; then
	echo "Error: no configuration file found in current directory." >&2
	exit 1
fi

# slurp up the configs
source "$CONFIG_FILE"

# defaults for optional configs
SYMLINK_NAME=${SYMLINK_NAME:-"current"}
WWW_BASE_PATH=${WWW_BASE_PATH:-"/srv/www/htdocs"}
DEPLOY_SCRIPT=${DEPLOY_SCRIPT:-"/usr/local/bin/site-deploy"}

# make sure the configs we can't do without are present
for REQ_CON in "SITE_NAME" "BRANCH" "FILE_USER"; do
	if [[ -z "${!REQ_CON:-}" ]]; then
		echo "Error: required config '$REQ_CON' is empty or unset. Exiting..." >&2
		exit 1
	fi
done

# SITE_PATH is parent of the symlink to the repo directory.
SITE_PATH="${WWW_BASE_PATH}/${SITE_NAME}"
# REPO_PATH is the local path to the checked out repo we're comparing against origin.
# The last portion of REPO_PATH is the symlink mentioned above.
REPO_PATH="${SITE_PATH}/${SYMLINK_NAME}"

echo "github-update-check running as '$(whoami)'"
echo "changing to repo directory '${REPO_PATH}'..."

cd "$REPO_PATH" || exit 1

# run a command as the site user, with HOME set to its home (for its deploy key)
as_site_user() {
	sudo -u "$FILE_USER" -H -- "$@"
}

# do him fetch
as_site_user git fetch origin "$BRANCH"

# compare local and remote hashes
# @{u} is the upstream of the branch 'current' was cloned from, not BRANCH:
# after changing BRANCH in deploy.conf, deploy once by hand so 'current' is a clone of the new branch
LOCAL=$(as_site_user git rev-parse @)
REMOTE=$(as_site_user git rev-parse @{u})

if [ "$LOCAL" != "$REMOTE" ]; then
	echo "Changes detected in remote branch '${BRANCH}'. Triggering deployment..."
	# deployment script needs to run in SITE_PATH!
	cd "$SITE_PATH" || exit 1
	"$DEPLOY_SCRIPT"
else
	echo "No changes."
fi
