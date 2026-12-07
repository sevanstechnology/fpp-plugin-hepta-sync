#!/bin/bash
# Hepta Sync: nothing to compile - Python 3 standard library only
DIR="$(cd "$(dirname "$0")/.." && pwd)"
chmod +x "$DIR"/scripts/*.sh "$DIR"/hepta_sync.py
CONF="${MEDIADIR:-/home/fpp/media}/config/plugin.fpp-plugin-hepta-sync.json"
if [ ! -f "$CONF" ]; then
  cat > "$CONF" <<JSON
{ "enabled": true, "server": "https://sevans.io/xlights", "show": "blossom-time", "key": "", "uploadMedia": true, "multisync": true, "offsetMs": 0,
  "name": "", "address": "", "lat": null, "lng": null, "message": "", "showTimes": [], "links": [] }
JSON
  chown fpp:fpp "$CONF" 2>/dev/null
  chmod 640 "$CONF"
fi
echo "Hepta Sync installed. Open Content Setup > Hepta Sync to connect your show, then restart FPPD."
