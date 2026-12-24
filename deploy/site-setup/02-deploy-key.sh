#!/bin/bash
# Step 2 of deploy/site-user-and-php-fpm-pool.md: create the site user's GitHub deploy key and test it.
#
# Usage: ./02-deploy-key.sh <config file>
#
# Stops for you to add the public key in GitHub, then accepts GitHub's host key and tests the connection.
# Safe to run again: an existing key is kept.

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
source "${SCRIPT_DIR}/common.sh"
load_config "${1:-}"
shift

# full paths: with 'sudo -u', ~ would expand to ec2-user's home
SITE_HOME=$(site_home)
KEY_FILE="${SITE_HOME}/.ssh/id_ed25519"

section "Deploy key"
if sudo test -f "$KEY_FILE"; then
	echo "'${KEY_FILE}' already exists; keeping it."
else
	sudo -u "$SITE_USER" -H mkdir -p -m 700 "${SITE_HOME}/.ssh"
	sudo -u "$SITE_USER" -H ssh-keygen -t ed25519 -N '' \
		-C "${SITE_USER}@$(hostname) deploy key" -f "$KEY_FILE"
fi

echo
echo "Add this public key in GitHub: https://github.com/${REPO}/settings/keys"
echo "(repository -> Settings -> Deploy keys -> Add deploy key), read access only,"
echo "titled with the environment (for example \"QA server\"):"
echo
sudo cat "${KEY_FILE}.pub"
echo
read -r -p "Press Enter once the key is added in GitHub..."

section "Connection test"
# GitHub refuses a shell, so ssh exits 1 even when the key works: check the message instead
TEST_OUTPUT=$(sudo -u "$SITE_USER" -H ssh -o StrictHostKeyChecking=accept-new -T git@github.com 2>&1) || true
echo "$TEST_OUTPUT"
if ! grep -q 'successfully authenticated' <<< "$TEST_OUTPUT"; then
	die "GitHub didn't accept the key. Check that it was added to '${REPO}', then run this again."
fi

echo
echo "Done. REPO_URL in deploy.conf must be the SSH form: git@github.com:${REPO}.git"
echo "After the cutover, remove ec2-user's old key from the repository's deploy keys if nothing else uses it."
