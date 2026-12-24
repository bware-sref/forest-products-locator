#!/bin/bash
# Step 5 of deploy/site-user-and-php-fpm-pool.md: the site's own php-fpm pool, and the CLI ini that gives the site's
# queue worker, scheduler and SSR the same open_basedir and temp directory.
#
# Usage: ./05-php-fpm-pool.sh <config file>
#
# The pool is idle until nginx points at it (step 6), and the CLI ini is only read by processes started with
# PHP_INI_SCAN_DIR (step 7's units), so this can run before a maintenance window.
# Reloading php-fpm reloads every pool on the server.

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
source "${SCRIPT_DIR}/common.sh"
load_config "${1:-}"
shift

POOL_TMP="/var/lib/php/${SITE_USER}/tmp"
if ! sudo test -d "$POOL_TMP"; then
	die "'${POOL_TMP}' doesn't exist. Run 04-temp-and-cache.sh first."
fi

if [[ -n "$AUTO_PREPEND_FILE" ]]; then
	section "auto_prepend_file '${AUTO_PREPEND_FILE}'"
	# it runs before every script of the site: it must exist before the pool and the CLI ini point at it, and the site
	# user must be able to read it but not change it
	if ! sudo test -f "$AUTO_PREPEND_FILE"; then
		die "'${AUTO_PREPEND_FILE}' doesn't exist. Install it, root-owned, mode 644, or unset AUTO_PREPEND_FILE:
  sudo install -d -m 755 -o root -g root ${AUTO_PREPEND_DIR}
  sudo install -m 644 -o root -g root <file> ${AUTO_PREPEND_FILE}"
	fi
	for PREPEND_PATH in "$AUTO_PREPEND_DIR" "$AUTO_PREPEND_FILE"; do
		read -r PREPEND_OWNER PREPEND_MODE < <(sudo stat -c '%U %a' "$PREPEND_PATH")
		if [[ "$PREPEND_OWNER" != "root" ]] || (( 8#$PREPEND_MODE & 8#022 )); then
			die "'${PREPEND_PATH}' must belong to root and be writable by no one else (it's ${PREPEND_OWNER}, mode ${PREPEND_MODE})."
		fi
	done
	if ! sudo -u "$SITE_USER" test -r "$AUTO_PREPEND_FILE"; then
		die "'${SITE_USER}' can't read '${AUTO_PREPEND_FILE}'."
	fi
	sudo ls -l "$AUTO_PREPEND_FILE"
fi

POOL_CONF="/etc/php-fpm.d/${SITE_USER}.conf"
POOL_SOURCE=$(mktemp)
trap 'rm -f "$POOL_SOURCE"' EXIT

# fill in deploy/php-fpm/pool.conf for this site
"${SCRIPT_DIR}/fill-pool-conf.sh" "$CONFIG_FILE" "$POOL_SOURCE"

section "Pool file '${POOL_CONF}'"
install_file "$POOL_SOURCE" "$POOL_CONF"

section "CLI ini"
# read by the site's Supervisor programs and scheduler through PHP_INI_SCAN_DIR; owned by root, so the site user
# can't change it
CLI_INI_DIR="/etc/php-cli.d/${SITE_USER}"
CLI_INI_SOURCE=$(mktemp)
trap 'rm -f "$POOL_SOURCE" "$CLI_INI_SOURCE"' EXIT
fill_template "${DEPLOY_FILES_DIR}/php-cli/open_basedir.ini" "$CLI_INI_SOURCE"
sudo install -d -m 755 -o root -g root "$CLI_INI_DIR"
install_file "$CLI_INI_SOURCE" "${CLI_INI_DIR}/open_basedir.ini"

# check it the way the units load it, as the site user, with a script file: PHP skips auto_prepend_file for 'php -r'.
# The script goes in the pool's temp directory, which open_basedir allows.
CHECK_SCRIPT="${POOL_TMP}/site-setup-check.php"
# when set, the prepend runs before the script, so it's among the files PHP has loaded
echo '<?php $p = ini_get("auto_prepend_file"); echo ini_get("open_basedir"), "|", sys_get_temp_dir(), "|", extension_loaded("pdo_mysql") ? "pdo_mysql" : "no pdo_mysql", "|", $p ? (in_array(realpath($p), get_included_files(), true) ? "prepend ran" : "prepend set but not run") : "no prepend";' \
	| sudo -u "$SITE_USER" -H tee "$CHECK_SCRIPT" > /dev/null
CLI_CHECK=$(sudo -u "$SITE_USER" -H env PHP_INI_SCAN_DIR=":${CLI_INI_DIR}" "$PHP_BIN" "$CHECK_SCRIPT" 2>&1) || true
sudo -u "$SITE_USER" -H rm -f "$CHECK_SCRIPT"
EXPECTED_PREPEND="no prepend"
if [[ -n "$AUTO_PREPEND_FILE" ]]; then
	EXPECTED_PREPEND="prepend ran"
fi
EXPECTED="${OPEN_BASEDIR}|${POOL_TMP}|pdo_mysql|${EXPECTED_PREPEND}"
echo "CLI with the site's ini (open_basedir|temp dir|extensions|prepend): ${CLI_CHECK}"
if [[ "$CLI_CHECK" != "$EXPECTED" ]]; then
	die "the CLI ini didn't apply as expected. Expected: ${EXPECTED}"
fi

section "Check and load"
sudo php-fpm -t
# the template uses $pool for the pool's name: check that php-fpm expanded it ('-tt' prints the parsed config)
PARSED_CONFIG=$(sudo php-fpm -tt 2>&1)
if grep -qF '/var/lib/php/$pool' <<< "$PARSED_CONFIG"; then
	die "php-fpm left \$pool unexpanded in a pool's settings:
$(grep -F '$pool' <<< "$PARSED_CONFIG")"
fi
if ! grep -qF "open_basedir] = ${OPEN_BASEDIR}" <<< "$PARSED_CONFIG"; then
	die "php-fpm's parsed config doesn't show open_basedir = '${OPEN_BASEDIR}'. Check with 'sudo php-fpm -tt'."
fi
if [[ -n "$AUTO_PREPEND_FILE" ]] && ! grep -qF "auto_prepend_file] = ${AUTO_PREPEND_FILE}" <<< "$PARSED_CONFIG"; then
	die "php-fpm's parsed config doesn't show auto_prepend_file = '${AUTO_PREPEND_FILE}'. Check with 'sudo php-fpm -tt'."
fi
if ! grep -qF "upload_tmp_dir] = ${POOL_TMP}" <<< "$PARSED_CONFIG"; then
	die "php-fpm's parsed config doesn't show upload_tmp_dir = '${POOL_TMP}'. Check with 'sudo php-fpm -tt'."
fi
sudo systemctl reload php-fpm
# the new socket should be owned by nginx:nginx, srw-rw----
ls -l /run/php-fpm/

section "OPcache"
# OPcache is shared by all pools of one php-fpm master: with validate_permission, a pool only uses cached scripts its
# own user can read. That only isolates sites if no pool runs as nginx, which is in every site group.
VALIDATE_PERMISSION=$(php -r 'echo ini_get("opcache.validate_permission") ? "1" : "0";')
echo "opcache.validate_permission=${VALIDATE_PERMISSION}"
if [[ "$VALIDATE_PERMISSION" != "1" ]]; then
	warn "opcache.validate_permission is off. Set opcache.validate_permission=1 in /etc/php.d/10-opcache.ini, then 'sudo systemctl restart php-fpm' (briefly drops requests on every pool; guide, step 8)."
fi
NGINX_POOLS=$(sudo grep -lE '^[[:space:]]*user[[:space:]]*=[[:space:]]*nginx[[:space:]]*$' /etc/php-fpm.d/*.conf || true)
if [[ -n "$NGINX_POOLS" ]]; then
	warn "these pools run as nginx, which can read every site's files and cached scripts: $(echo $NGINX_POOLS). Retire them or give them a user of their own (guide, step 8: \"The stock www pool\")."
fi
