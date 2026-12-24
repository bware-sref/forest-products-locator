#!/bin/bash
# Step 1 of deploy/site-user-and-php-fpm-pool.md: create the site group and user, and add nginx and ec2-user to the group.
#
# Usage: ./01-user-and-group.sh <config file>
#
# Safe to run again: an existing group or user is kept.

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
source "${SCRIPT_DIR}/common.sh"
load_config "${1:-}"
shift

section "Group '${SITE_GROUP}'"
if getent group "$SITE_GROUP" > /dev/null; then
	echo "Group '${SITE_GROUP}' already exists."
else
	sudo groupadd "$SITE_GROUP"
	echo "Created group '${SITE_GROUP}'."
fi

section "User '${SITE_USER}'"
if id "$SITE_USER" &> /dev/null; then
	echo "User '${SITE_USER}' already exists."
else
	# nologin: 'sudo -u <user> <command>' runs commands without a login shell
	sudo useradd --create-home --gid "$SITE_GROUP" --shell /sbin/nologin \
		--comment "${SITE_NAME} site" "$SITE_USER"
	echo "Created user '${SITE_USER}'."
fi
sudo chmod 700 "$(site_home)"

section "Group members"
sudo usermod -aG "$SITE_GROUP" nginx
sudo usermod -aG "$SITE_GROUP" ec2-user
id "$SITE_USER"
id nginx
id ec2-user

echo
echo "Done. nginx picks up the new group only after a full restart (step 6), not a reload."
echo "ec2-user picks it up at its next login: log out and back in before step 3."
