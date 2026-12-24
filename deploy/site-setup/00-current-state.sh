#!/bin/bash
# Step 0 of deploy/site-user-and-php-fpm-pool.md: look at the server's current state before changing anything.
#
# Usage: ./00-current-state.sh <config file>
#
# Read-only. For a new site, errors about a site directory, user or units that don't exist yet are expected.
# Note which pool user and socket an existing site uses today: that's the shared setup a fallback returns to.

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
source "${SCRIPT_DIR}/common.sh"
load_config "${1:-}"
shift

# keep going past failed checks: each one only prints what it finds
set +e

section "OS"
head -2 /etc/os-release

section "PHP and php-fpm"
php -v
php-fpm -v

section "php-fpm pools (the stock one is www.conf)"
ls /etc/php-fpm.d/

section "What the stock pool sets (user, listen, session path, error log)"
grep -Ev '^\s*(;|$)' /etc/php-fpm.d/www.conf

section "php-fpm service: PrivateTmp and UMask"
systemctl cat php-fpm | grep -i -E 'PrivateTmp|UMask'

section "php-fpm worker users (no nginx or apache once every site is isolated)"
ps -o user= -C php-fpm | sort | uniq -c

section "OPcache: validate_permission (should be On; see step 5)"
php -i | grep validate_permission

section "Site directory"
ls -ld "$WWW_BASE_PATH" "$SITE_PATH"
ls -la "$SITE_PATH"

section "Site user and group"
id "$SITE_USER"
getent group "$SITE_GROUP"

section "nginx: where PHP goes"
grep -rn 'fastcgi_pass\|upstream' /etc/nginx/nginx.conf /etc/nginx/conf.d/ /etc/nginx/default.d/

section "nginx: blocks whose PHP goes to the stock www pool through default.d/php.conf"
grep -rn 'include.*default\.d' /etc/nginx/nginx.conf /etc/nginx/conf.d/

section "Supervisor programs"
sudo supervisorctl status

section "Timers (shared setup's names, then this site's)"
systemctl list-timers --all laravel-schedule.timer github-update-check.timer \
	"${SERVICE_PREFIX}-schedule.timer" "${SERVICE_PREFIX}-update-check.timer"

section "sudo (ec2-user needs it)"
sudo -l

section "Memory"
free -m
