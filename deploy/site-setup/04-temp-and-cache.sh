#!/bin/bash
# Step 4 of deploy/site-user-and-php-fpm-pool.md: the pool's temp directory and the site's Composer and npm caches.
#
# Usage: ./04-temp-and-cache.sh <config file>
#
# Run after step 3: the caches go under the site directory. The temp directory goes in the pool's own directory,
# /var/lib/php/<SITE_USER>/, following the distribution's /var/lib/php layout (the pool is named after the site user).

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
source "${SCRIPT_DIR}/common.sh"
load_config "${1:-}"
shift

if ! sudo test -d "$SITE_PATH"; then
	die "'${SITE_PATH}' doesn't exist. Run 03-site-directory.sh first."
fi

POOL_DIR="/var/lib/php/${SITE_USER}"

section "Temp directory '${POOL_DIR}/tmp'"
# the pool directory belongs to root, so the site user can only write to the directories made for it inside;
# the temp directory is one flat directory for PHP uploads, sys_get_temp_dir() and PHP sessions. Keep it without
# subdirectories: aging also removes old empty directories, and a missing upload_tmp_dir breaks uploads
sudo install -d -m 755 -o root -g root "$POOL_DIR"
sudo install -d -m 700 -o "$SITE_USER" -g "$SITE_GROUP" "${POOL_DIR}/tmp"

# systemd recreates them if they go missing and clears temp files older than TMP_MAX_AGE
TMPFILES_CONF="/etc/tmpfiles.d/${SITE_USER}.conf"
TMPFILES_SOURCE=$(mktemp)
trap 'rm -f "$TMPFILES_SOURCE"' EXIT
{
	printf 'd %s 0755 root root -\n' "$POOL_DIR"
	printf 'd %s 0700 %s %s %s\n' "${POOL_DIR}/tmp" "$SITE_USER" "$SITE_GROUP" "$TMP_MAX_AGE"
} > "$TMPFILES_SOURCE"
install_file "$TMPFILES_SOURCE" "$TMPFILES_CONF"
sudo systemd-tmpfiles --create "$TMPFILES_CONF"
sudo ls -ld "$POOL_DIR" "${POOL_DIR}/tmp"

section "Composer and npm caches"
# on /srv instead of the site user's home on the small root volume; the settings go in the site user's own
# config files, so they apply to the deploy script and to anything run by hand as the site user
sudo -u "$SITE_USER" -H mkdir -p "${SITE_PATH}/cache/composer" "${SITE_PATH}/cache/npm"
sudo -u "$SITE_USER" -H composer config --global cache-dir "${SITE_PATH}/cache/composer"
sudo -u "$SITE_USER" -H npm config set cache "${SITE_PATH}/cache/npm"

# check: both should print paths under the site's cache directory
COMPOSER_CACHE=$(sudo -u "$SITE_USER" -H composer config --global cache-dir)
NPM_CACHE=$(sudo -u "$SITE_USER" -H npm config get cache)
echo "Composer cache: ${COMPOSER_CACHE}"
echo "npm cache:      ${NPM_CACHE}"
if [[ "$COMPOSER_CACHE" != "${SITE_PATH}/cache/composer" || "$NPM_CACHE" != "${SITE_PATH}/cache/npm" ]]; then
	die "a cache isn't where it should be ('${SITE_PATH}/cache/...')."
fi

echo
echo "Done. These caches aren't aged. Check 'sudo du -sh $(site_home)' after the first deploy:"
echo "anything big there is another cache that needs moving."
