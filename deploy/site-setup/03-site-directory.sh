#!/bin/bash
# Step 3 of deploy/site-user-and-php-fpm-pool.md: site directory ownership and permissions.
#
# Usage: ./03-site-directory.sh <config file> [--convert]
#
#   (no option)  new site: create the site directory and the shared directories every release links to
#   --convert    existing site directory: give everything in it to the site user. That changes who can write
#                to a live site, so run it in a maintenance window.
#
# .env and deploy.conf are written by hand, as the site user. Run this again once they exist: it sets their
# permissions and checks deploy.conf against the config file.

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
source "${SCRIPT_DIR}/common.sh"
load_config "${1:-}"
shift

CONVERT=0
case "${1:-}" in
	--convert) CONVERT=1 ;;
	"") ;;
	*) die "unknown option '${1}'. Usage: $(basename "$0") <config file> [--convert]" ;;
esac

section "Site directory '${SITE_PATH}'"
if ((CONVERT)); then
	if ! sudo test -d "$SITE_PATH"; then
		die "'${SITE_PATH}' doesn't exist, so there's nothing to convert. Run this without --convert for a new site."
	fi
	if ! confirm "Give everything under '${SITE_PATH}' to '${SITE_USER}:${SITE_GROUP}'? This changes who can write to a live site."; then
		die "stopped; nothing changed."
	fi
	sudo chown -R "${SITE_USER}:${SITE_GROUP}" "$SITE_PATH"
	sudo chmod 750 "$SITE_PATH"
else
	if sudo test -e "$SITE_PATH"; then
		OWNER=$(sudo stat -c '%U' "$SITE_PATH")
		if [[ "$OWNER" != "$SITE_USER" ]]; then
			die "'${SITE_PATH}' already exists and belongs to '${OWNER}'. To convert an existing site, use --convert."
		fi
	fi
	sudo install -d -m 750 -o "$SITE_USER" -g "$SITE_GROUP" "$SITE_PATH"
fi

# the deploy script creates the releases themselves
sudo -u "$SITE_USER" -H mkdir -p "${SITE_PATH}/releases" \
	"${SITE_PATH}/storage/app/public" "${SITE_PATH}/storage/app/private" \
	"${SITE_PATH}/storage/framework/cache/data" "${SITE_PATH}/storage/framework/sessions" \
	"${SITE_PATH}/storage/framework/views" "${SITE_PATH}/storage/logs"
sudo -u "$SITE_USER" -H touch "${SITE_PATH}/releases/.successes"
sudo ls -la "$SITE_PATH"

section ".env and deploy.conf"
MISSING=()
if sudo test -f "${SITE_PATH}/.env"; then
	# only the site user reads it; nginx has no need to
	sudo chmod 600 "${SITE_PATH}/.env"
else
	MISSING+=(".env")
fi
if sudo test -f "${SITE_PATH}/deploy.conf"; then
	# ec2-user reads it through the group
	sudo chmod 640 "${SITE_PATH}/deploy.conf"
else
	MISSING+=("deploy.conf")
fi

if ((${#MISSING[@]})); then
	echo "Still to write, as the site user, then run this script again to set their permissions:"
	for FILE in "${MISSING[@]}"; do
		echo "  sudo -u ${SITE_USER} -H nano ${SITE_PATH}/${FILE}"
	done
	echo "deploy.conf starts from the repo's deploy/deploy.conf."
fi

if sudo test -f "${SITE_PATH}/deploy.conf"; then
	# read deploy.conf in a separate shell, so its values don't replace this script's
	mapfile -t DEPLOY_VALUES < <(sudo -u "$SITE_USER" -H bash -c \
		'source "$1"; printf "%s\n" "${SITE_NAME:-}" "${FILE_USER:-}" "${FILE_GROUP:-}" "${SERVICE_PREFIX:-}" "${REPO_URL:-}"' \
		_ "${SITE_PATH}/deploy.conf")
	MISMATCHES=0
	check_deploy_value() {
		if [[ "$2" != "$3" ]]; then
			warn "deploy.conf has ${1}='${2}', expected '${3}'."
			MISMATCHES=1
		fi
	}
	check_deploy_value SITE_NAME "${DEPLOY_VALUES[0]}" "$SITE_NAME"
	check_deploy_value FILE_USER "${DEPLOY_VALUES[1]}" "$SITE_USER"
	check_deploy_value FILE_GROUP "${DEPLOY_VALUES[2]}" "$SITE_GROUP"
	check_deploy_value SERVICE_PREFIX "${DEPLOY_VALUES[3]}" "$SERVICE_PREFIX"
	check_deploy_value REPO_URL "${DEPLOY_VALUES[4]}" "git@github.com:${REPO}.git"
	if ((!MISMATCHES)); then
		echo "deploy.conf matches the config file."
	fi
fi

section "Can nginx reach what it serves?"
if sudo test -e "${SITE_PATH}/current"; then
	if sudo -u nginx test -r "${SITE_PATH}/current/public/index.php"; then
		echo "index.php: ok"
	else
		warn "nginx can't read '${SITE_PATH}/current/public/index.php'. Has nginx been restarted since joining the group (step 6)?"
	fi
	sudo -u nginx ls "${SITE_PATH}/current/public/build/" | head -3 || warn "nginx can't list public/build/."
	# follows the storage:link symlink
	sudo -u nginx ls "${SITE_PATH}/current/public/storage/" | head -3 || warn "nginx can't list public/storage/."
else
	echo "No release yet ('${SITE_PATH}/current' doesn't exist). Run this script again after the first deploy to check."
fi
