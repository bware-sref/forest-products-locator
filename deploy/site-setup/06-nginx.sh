#!/bin/bash
# Step 6 of deploy/site-user-and-php-fpm-pool.md: point the site's nginx server block at its own php-fpm pool.
#
# Usage: ./06-nginx.sh <config file>
#
# The server block itself (server_name, certificate, locations) is site-specific, so write NGINX_CONF by hand first.
# This script checks it, tests nginx's config and restarts nginx (restart, not reload, so workers pick up the site group).
# A restart briefly affects every site on the server, so it asks first.

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
source "${SCRIPT_DIR}/common.sh"
load_config "${1:-}"
shift

UPSTREAM="${SITE_USER}-fpm"
SOCKET="/run/php-fpm/${SITE_USER}.sock"

print_snippet() {
	cat << EOF
upstream ${UPSTREAM} {
    server unix:${SOCKET};
}

server {
    root ${SITE_PATH}/current/public;
    # ...
    location ~ \.php\$ {
        fastcgi_pass ${UPSTREAM};
        include fastcgi_params;
        # after the include: the release 'current' points to now, not the symlink path
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        # ... other existing fastcgi params ...
    }
}
EOF
}

section "Server block '${NGINX_CONF}'"
if ! sudo test -f "$NGINX_CONF"; then
	echo "'${NGINX_CONF}' doesn't exist. Write the site's server block there, with at least:"
	echo
	print_snippet
	exit 1
fi

ERRORS=0
if ! sudo grep -Eq "upstream[[:space:]]+${UPSTREAM}[[:space:]]*\{" "$NGINX_CONF"; then
	warn "'${NGINX_CONF}' doesn't define 'upstream ${UPSTREAM}'."
	ERRORS=1
fi
if ! sudo grep -q "unix:${SOCKET}" "$NGINX_CONF"; then
	warn "'${NGINX_CONF}' doesn't use the pool's socket, '${SOCKET}'."
	ERRORS=1
fi
if ! sudo grep -Eq "fastcgi_pass[[:space:]]+${UPSTREAM}[[:space:]]*;" "$NGINX_CONF"; then
	warn "'${NGINX_CONF}' doesn't send PHP to '${UPSTREAM}' (fastcgi_pass ${UPSTREAM};)."
	ERRORS=1
fi
# Amazon Linux's default.d/php.conf sends PHP to the stock www pool, whatever the block itself says
if sudo grep -Eq 'include[[:space:]]+[^;]*default\.d' "$NGINX_CONF"; then
	warn "'${NGINX_CONF}' includes default.d/*.conf, whose php.conf sends PHP to the stock www pool."
	ERRORS=1
fi
if ! sudo grep -Eq "root[[:space:]]+${SITE_PATH}/current/public[[:space:]]*;" "$NGINX_CONF"; then
	warn "'${NGINX_CONF}' doesn't set root to '${SITE_PATH}/current/public'."
	ERRORS=1
fi
# without the resolved path, PHP can keep running the old release after a deploy until php-fpm reloads
if ! sudo grep -Eq 'fastcgi_param[[:space:]]+SCRIPT_FILENAME[[:space:]]+\$realpath_root\$fastcgi_script_name[[:space:]]*;' "$NGINX_CONF"; then
	warn "'${NGINX_CONF}' doesn't set 'fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;'."
	ERRORS=1
fi
if ! sudo grep -Eq 'fastcgi_param[[:space:]]+DOCUMENT_ROOT[[:space:]]+\$realpath_root[[:space:]]*;' "$NGINX_CONF"; then
	warn "'${NGINX_CONF}' doesn't set 'fastcgi_param DOCUMENT_ROOT \$realpath_root;'."
	ERRORS=1
fi
if sudo grep -Eq 'fastcgi_param[[:space:]]+(SCRIPT_FILENAME|DOCUMENT_ROOT)[[:space:]]+\$document_root' "$NGINX_CONF"; then
	warn "'${NGINX_CONF}' still passes \$document_root (the symlink path) in SCRIPT_FILENAME or DOCUMENT_ROOT; use \$realpath_root."
	ERRORS=1
fi
if ((ERRORS)); then
	echo
	echo "Expected, at least:"
	echo
	print_snippet
	exit 1
fi
echo "'${NGINX_CONF}' uses the site's pool."

if [[ "$NGINX_CONF" != *.conf ]]; then
	warn "'${NGINX_CONF}' doesn't end in .conf, so nginx doesn't load it and the test below doesn't cover it."
fi

if ! sudo test -S "$SOCKET"; then
	warn "the pool's socket '${SOCKET}' doesn't exist yet. Run 05-php-fpm-pool.sh first."
fi

section "Test and restart"
sudo nginx -t
if ! confirm "Restart nginx now? It briefly affects every site on this server."; then
	echo "Not restarted. Restart it with 'sudo systemctl restart nginx' (not reload) when ready."
	exit 0
fi
sudo systemctl restart nginx
echo "nginx: $(systemctl is-active nginx)"
