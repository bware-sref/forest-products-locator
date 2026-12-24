#!/bin/bash
# Step 7 of deploy/site-user-and-php-fpm-pool.md: the site's Supervisor programs and systemd units.
#
# Usage: ./07-units.sh <config file> [--activate]
#
#   (no option)  fill in the templates from the repo's deploy/supervisor/ and deploy/systemd/, install the systemd
#                units without enabling them, and stage the Supervisor files in STAGED_DIR
#   --activate   at the switch: copy the staged Supervisor files in, which starts the worker and SSR
#
# Supervisor starts a new autostart=true program as soon as 'supervisorctl update' sees it, which is why its files
# wait in STAGED_DIR. Enabling the timers is part of the switch too:
#   sudo systemctl enable --now <SERVICE_PREFIX>-schedule.timer <SERVICE_PREFIX>-update-check.timer

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
source "${SCRIPT_DIR}/common.sh"
load_config "${1:-}"
shift

ACTIVATE=0
case "${1:-}" in
	--activate) ACTIVATE=1 ;;
	"") ;;
	*) die "unknown option '${1}'. Usage: $(basename "$0") <config file> [--activate]" ;;
esac

SUPERVISOR_FILES=("${SERVICE_PREFIX}-worker.conf" "${SERVICE_PREFIX}-ssr.conf")

if ((ACTIVATE)); then
	section "Supervisor programs"
	for FILE in "${SUPERVISOR_FILES[@]}"; do
		if [[ ! -f "${STAGED_DIR}/${FILE}" ]]; then
			die "'${STAGED_DIR}/${FILE}' isn't staged. Run this without --activate first."
		fi
	done
	if ! sudo test -e "${SITE_PATH}/current"; then
		warn "'${SITE_PATH}/current' doesn't exist: the worker and SSR will fail to start until the first deploy."
		confirm "Install the Supervisor programs anyway?" || die "stopped; nothing changed."
	fi
	for FILE in "${SUPERVISOR_FILES[@]}"; do
		install_file "${STAGED_DIR}/${FILE}" "/etc/supervisor/conf.d/${FILE}"
	done
	sudo supervisorctl reread
	# starts both
	sudo supervisorctl update
	sudo supervisorctl status "${SERVICE_PREFIX}-worker" "${SERVICE_PREFIX}-ssr"
	echo
	echo "If the timers aren't enabled yet:"
	echo "  sudo systemctl enable --now ${SERVICE_PREFIX}-schedule.timer ${SERVICE_PREFIX}-update-check.timer"
	exit 0
fi

for TEMPLATE_DIR in "${DEPLOY_FILES_DIR}/supervisor" "${DEPLOY_FILES_DIR}/systemd"; do
	if [[ ! -d "$TEMPLATE_DIR" ]]; then
		die "'${TEMPLATE_DIR}' doesn't exist. Set DEPLOY_FILES_DIR to the repo's deploy/ directory."
	fi
done
if [[ ! -x "$PHP_BIN" ]]; then
	warn "PHP_BIN '${PHP_BIN}' isn't an executable."
fi
if [[ ! -x "$SCRIPT_PATH" ]]; then
	warn "SCRIPT_PATH '${SCRIPT_PATH}' isn't installed yet (the repo's deploy/bin/github-update-check.sh)."
fi

mkdir -p "$STAGED_DIR"

section "Supervisor programs (staged in '${STAGED_DIR}')"
# <APP_PATH> differs between templates: the worker and SSR run in the 'current' release
APP_PATH="${SITE_PATH}/current"
fill_template "${DEPLOY_FILES_DIR}/supervisor/worker.conf" "${STAGED_DIR}/${SERVICE_PREFIX}-worker.conf"
fill_template "${DEPLOY_FILES_DIR}/supervisor/ssr.conf" "${STAGED_DIR}/${SERVICE_PREFIX}-ssr.conf"
ls -l "${STAGED_DIR}/${SERVICE_PREFIX}"-{worker,ssr}.conf

section "systemd units"
# schedule.service adds /current itself; the update check runs in the site directory, which holds deploy.conf
APP_PATH="$SITE_PATH"
for UNIT in schedule.service schedule.timer update-check.service update-check.timer; do
	fill_template "${DEPLOY_FILES_DIR}/systemd/${UNIT}" "${STAGED_DIR}/${SERVICE_PREFIX}-${UNIT}"
	install_file "${STAGED_DIR}/${SERVICE_PREFIX}-${UNIT}" "/etc/systemd/system/${SERVICE_PREFIX}-${UNIT}"
done
sudo systemctl daemon-reload
systemctl list-timers --all "${SERVICE_PREFIX}-schedule.timer" "${SERVICE_PREFIX}-update-check.timer"

echo
echo "Done. The timers are installed but not enabled, and the Supervisor programs are only staged."
echo "At the switch (after the first deploy, for a new site):"
echo "  ./$(basename "$0") <config file> --activate"
echo "  sudo systemctl enable --now ${SERVICE_PREFIX}-schedule.timer ${SERVICE_PREFIX}-update-check.timer"
