#!/bin/bash

# After checkout, move this file to /usr/local/bin or similar.

# Usage:
# Expected to be invoked from the site directory (the one containing 'deploy.conf'),
# the same as deploy-from-github.sh. The systemd service sets WorkingDirectory for this.
# All site-specific values come from deploy.conf; nothing needs editing in this file.
# Uses SITE_NAME, BRANCH, and optionally SYMLINK_NAME, WWW_BASE_PATH, and DEPLOY_SCRIPT.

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
DEPLOY_SCRIPT=${DEPLOY_SCRIPT:-"/usr/local/bin/deploy-from-github.sh"}

# make sure the configs we can't do without are present
for REQ_CON in "SITE_NAME" "BRANCH"; do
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

# do him fetch
git fetch origin "$BRANCH"

# compare local and remote hashes
LOCAL=$(git rev-parse @)
REMOTE=$(git rev-parse @{u})

if [ "$LOCAL" != "$REMOTE" ]; then
	echo "Changes detected in remote branch '${BRANCH}'. Triggering deployment..."
	# deployment script needs to run in SITE_PATH!
	cd "$SITE_PATH" || exit 1
	"$DEPLOY_SCRIPT"
else
	echo "No changes."
fi
