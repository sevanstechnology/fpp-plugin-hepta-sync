#!/bin/bash
# started by fppd after it starts
DIR="$(cd "$(dirname "$0")/.." && pwd)"
MEDIA="${MEDIADIR:-/home/fpp/media}"
PIDFILE="$MEDIA/tmp/hepta-sync.pid"
mkdir -p "$MEDIA/tmp"
if [ -f "$PIDFILE" ] && kill -0 "$(cat "$PIDFILE")" 2>/dev/null; then exit 0; fi
FPP_MEDIA_DIR="$MEDIA" nohup /usr/bin/python3 "$DIR/hepta_sync.py" >/dev/null 2>&1 &
echo $! > "$PIDFILE"
