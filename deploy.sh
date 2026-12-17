#!/usr/bin/env bash
set -euo pipefail

# Manual deploy from your own machine (uses your "hetzner" SSH alias)
REMOTE_HOST="hetzner"
REMOTE_PATH="/home/elgersmav/html/hps-calendar/"

echo "==> Checking event files..."
php scripts/validate.php

metadata=$(python3 scripts/sources.py)
printf '%s\n' "$metadata" > site-info.json

echo "==> Uploading to $REMOTE_HOST..."
# Only these public directories are mirrored with --delete.
pages=(index.php event.php calendar.php subscribe.php lib.php correction.php contributing.php about.php)
rsync -avz --delete "${pages[@]}" style.css site-info.json lib js fonts events "$REMOTE_HOST:$REMOTE_PATH"

echo "==> Done: https://hps-calendar.vjbe.net"
