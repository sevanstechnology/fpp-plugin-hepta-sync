#!/bin/bash
MEDIA="${MEDIADIR:-/home/fpp/media}"
PIDFILE="$MEDIA/tmp/hepta-sync.pid"
if [ -f "$PIDFILE" ]; then kill "$(cat "$PIDFILE")" 2>/dev/null; rm -f "$PIDFILE"; fi
pkill -f "fpp-plugin-hepta-sync/hepta_sync.py" 2>/dev/null
exit 0
