#!/bin/bash
# Fill in the php-fpm pool template (deploy/php-fpm/pool.conf) for one site.
#
# Usage: ./fill-pool-conf.sh <config file> <output file>
#
# Replaces the template's placeholders with the values of the same names in the config file and writes the result
# to <output file>. It installs nothing: 05-php-fpm-pool.sh uses this, then installs the result as
# /etc/php-fpm.d/<SITE_USER>.conf. Run it on its own to look at or diff a site's pool file.

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
source "${SCRIPT_DIR}/common.sh"
load_config "${1:-}"
shift

OUTPUT_FILE=${1:-}
if [[ -z "$OUTPUT_FILE" ]]; then
	die "no output file. Usage: $(basename "$0") <config file> <output file>"
fi

POOL_TEMPLATE="${DEPLOY_FILES_DIR}/php-fpm/pool.conf"
if [[ ! -f "$POOL_TEMPLATE" ]]; then
	die "'${POOL_TEMPLATE}' doesn't exist. Set DEPLOY_FILES_DIR to the repo's deploy/ directory."
fi

fill_template "$POOL_TEMPLATE" "$OUTPUT_FILE"
echo "Wrote '${OUTPUT_FILE}' from '${POOL_TEMPLATE}'."
