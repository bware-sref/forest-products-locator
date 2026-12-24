#!/bin/bash
# Shared helpers for the site-setup scripts. Sourced by each of them, not run directly.
#
# Each script takes the site's config file (see site-setup.conf) as its first argument:
#   source "${SCRIPT_DIR}/common.sh"
#   load_config "${1:-}"
#   shift

# exit on any error, undefined variable or failed pipe
set -euo pipefail

# configs every script needs
REQUIRED_CONFIGS=("WWW_BASE_PATH" "SITE_NAME" "SITE_PATH" "SITE_USER" "SITE_GROUP" "REPO" "SERVICE_PREFIX"
	"PHP_BIN" "SCRIPT_PATH" "STAGED_DIR" "NGINX_CONF" "PM_MAX_CHILDREN" "PM_PROCESS_IDLE_TIMEOUT" "PM_MAX_REQUESTS"
	"TMP_MAX_AGE" "DISPLAY_ERRORS")

die() {
	echo "Error: $*" >&2
	exit 1
}

warn() {
	echo "Warning: $*" >&2
}

section() {
	printf '\n=== %s\n' "$*"
}

# ask a yes/no question; succeeds only on yes
confirm() {
	local ANSWER
	read -r -p "$1 [y/N] " ANSWER
	[[ "$ANSWER" == [yY]* ]]
}

# load and check the config file given as the script's first argument
# sets CONFIG_FILE, so a script can pass it on to another
load_config() {
	CONFIG_FILE=$1

	if [[ -z "$CONFIG_FILE" || ! -f "$CONFIG_FILE" ]]; then
		echo "Usage: $(basename "$0") <config file> [options]" >&2
		echo "The config file is a filled-in copy of site-setup.conf." >&2
		exit 1
	fi

	# the steps run as ec2-user and use sudo where they need root, as the guide does
	if [[ $EUID -eq 0 ]]; then
		die "run this as ec2-user, not root: it uses sudo where it needs to."
	fi

	source "$CONFIG_FILE"

	local REQ_CON
	for REQ_CON in "${REQUIRED_CONFIGS[@]}"; do
		if [[ -z "${!REQ_CON:-}" ]]; then
			die "'${REQ_CON}' is not set in '${CONFIG_FILE}'."
		fi
	done

	# open_basedir needs exactly one trailing slash on each entry
	SITE_PATH=${SITE_PATH%/}

	# optional: a hardening script PHP runs before every script of the site. Its directory has to be in open_basedir,
	# or PHP can't open it and every script fails.
	AUTO_PREPEND_FILE=${AUTO_PREPEND_FILE:-}
	AUTO_PREPEND_DIR=""
	OPEN_BASEDIR="${SITE_PATH}/:/var/lib/php/${SITE_USER}/"
	if [[ -n "$AUTO_PREPEND_FILE" ]]; then
		if [[ "$AUTO_PREPEND_FILE" != /* ]]; then
			die "AUTO_PREPEND_FILE '${AUTO_PREPEND_FILE}' must be an absolute path."
		fi
		AUTO_PREPEND_DIR=$(dirname "$AUTO_PREPEND_FILE")
		OPEN_BASEDIR+=":${AUTO_PREPEND_DIR}/"
	fi

	if [[ "$SITE_USER" == *.* ]]; then
		die "SITE_USER '${SITE_USER}' contains a dot; keep the user name short and without dots."
	fi

	DEPLOY_FILES_DIR=${DEPLOY_FILES_DIR:-"$(cd "${SCRIPT_DIR}/.." && pwd)"}
}

# the site user's home directory, from the passwd database (the user must exist: step 1)
site_home() {
	local HOME_DIR
	HOME_DIR=$(getent passwd "$SITE_USER" | cut -d: -f6) || true
	if [[ -z "$HOME_DIR" ]]; then
		die "user '${SITE_USER}' doesn't exist. Run 01-user-and-group.sh first."
	fi
	echo "$HOME_DIR"
}

# copy a template ($1) to $2, replacing each <NAME> placeholder with the value of the shell variable NAME
# (from the config file, or set by load_config or the caller).
# A line starting with ';if:NAME; ' or '#if:NAME; ' is optional: it becomes active (the marker is removed) when NAME has
# a value, and stays a comment otherwise.
# Fails if a placeholder on an active line has no value; one in a comment is left as it is.
fill_template() {
	local SOURCE=$1 DEST=$2
	local ACTIVATED NAME VALUE
	local SED_ARGS=()

	ACTIVATED=$(mktemp)
	for NAME in $(grep -oE '^[;#]if:[A-Z_]+; ' "$SOURCE" | sed -E 's/^[;#]if:([A-Z_]+); $/\1/' | sort -u || true); do
		if [[ -n "${!NAME:-}" ]]; then
			SED_ARGS+=(-e "s/^[;#]if:${NAME}; //")
		fi
	done
	if ((${#SED_ARGS[@]})); then
		sed "${SED_ARGS[@]}" "$SOURCE" > "$ACTIVATED"
	else
		cp "$SOURCE" "$ACTIVATED"
	fi

	SED_ARGS=()
	for NAME in $(grep -o '<[A-Z_]\+>' "$ACTIVATED" | tr -d '<>' | sort -u || true); do
		if [[ -z "${!NAME:-}" ]]; then
			if grep -vE '^[[:space:]]*[;#]' "$ACTIVATED" | grep -qF "<${NAME}>"; then
				rm -f "$ACTIVATED"
				die "'${SOURCE}' uses <${NAME}>, but '${NAME}' has no value."
			fi
			continue
		fi
		# escape what sed treats as special in a replacement: \, & and the | delimiter
		VALUE=$(printf '%s' "${!NAME}" | sed -e 's/[\\&|]/\\&/g')
		SED_ARGS+=(-e "s|<${NAME}>|${VALUE}|g")
	done

	if ((${#SED_ARGS[@]})); then
		sed "${SED_ARGS[@]}" "$ACTIVATED" > "$DEST"
	else
		cp "$ACTIVATED" "$DEST"
	fi
	rm -f "$ACTIVATED"
}

# install a root-owned config file ($1) at $2 with mode 644
# when $2 already exists and differs, shows the difference and asks before replacing it
install_file() {
	local SOURCE=$1 DEST=$2

	if sudo test -f "$DEST"; then
		if sudo cmp -s "$SOURCE" "$DEST"; then
			echo "'${DEST}' is already up to date."
			return 0
		fi
		echo "'${DEST}' exists and differs:"
		sudo diff -u "$DEST" "$SOURCE" || true
		if ! confirm "Replace '${DEST}'?"; then
			echo "Kept '${DEST}' as it is."
			return 0
		fi
	fi

	sudo install -m 644 -o root -g root "$SOURCE" "$DEST"
	echo "Installed '${DEST}'."
}
