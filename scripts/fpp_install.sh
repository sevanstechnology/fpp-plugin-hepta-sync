#!/bin/bash
# Hepta Sync: nothing to compile - Python 3 standard library only
DIR="$(cd "$(dirname "$0")/.." && pwd)"
MEDIA="${MEDIADIR:-/home/fpp/media}"
chmod +x "$DIR"/scripts/*.sh "$DIR"/hepta_sync.py
CONF="$MEDIA/config/plugin.fpp-plugin-hepta-sync.json"
if [ ! -f "$CONF" ]; then
  cat > "$CONF" <<JSON
{ "enabled": true, "server": "https://sevans.io/xlights", "show": "blossom-time", "key": "", "uploadMedia": true, "multisync": true, "offsetMs": 0,
  "name": "", "address": "", "lat": null, "lng": null, "message": "", "showTimes": [], "links": [] }
JSON
fi
# the web page (user fpp) saves settings here, and the service writes its log and status
chown fpp:fpp "$CONF" 2>/dev/null; chmod 640 "$CONF"
mkdir -p "$MEDIA/tmp" "$MEDIA/logs"
# start now (and restart after an update) instead of waiting for the next FPPD restart
"$DIR/scripts/preStop.sh" >/dev/null 2>&1
"$DIR/scripts/postStart.sh" >/dev/null 2>&1
echo "Hepta Sync installed and started. Open Content Setup > Hepta Sync and paste your show key."
