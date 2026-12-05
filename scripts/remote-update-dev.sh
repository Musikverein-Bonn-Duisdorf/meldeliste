#!/usr/bin/env bash
# Trigger git pull + DB repair on the Meldeliste dev host (MELD-258).
#
# Env:
#   MELDELISTE_DEV_URL   default https://meldeliste-dev.musikverein-bonn-duisdorf.de
#   MELDELISTE_DEV_UPDATE_TOKEN  required — same value as $updateToken in server config.php
#
set -euo pipefail

URL="${MELDELISTE_DEV_URL:-https://meldeliste-dev.musikverein-bonn-duisdorf.de}"
URL="${URL%/}"
TOKEN="${MELDELISTE_DEV_UPDATE_TOKEN:-}"

if [[ -z "$TOKEN" ]]; then
  echo "remote-update-dev: set MELDELISTE_DEV_UPDATE_TOKEN (min 32 chars, matches \$updateToken on the server)" >&2
  exit 1
fi

echo "remote-update-dev: POST ${URL}/cron.php?cmd=update"
curl -fsS -X GET \
  -H "Authorization: Bearer ${TOKEN}" \
  -H "Accept: text/plain" \
  "${URL}/cron.php?cmd=update"
echo
echo "remote-update-dev: ok"
