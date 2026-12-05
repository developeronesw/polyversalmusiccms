#!/usr/bin/env bash
# Disposable Ubuntu runner only. Restart services and verify recovery.
set -euo pipefail
test "$GITHUB_ACTIONS" = true
origin=https://localhost:8443
probe(){ curl --insecure --fail --silent --show-error --max-time 15 "$origin/" -o /dev/null; }
probe
sudo systemctl restart php8.3-fpm nginx
probe
sudo systemctl restart redis-server
test "$(redis-cli ping)" = PONG
bash tests/Server/runtime.sh
probe
echo 'PASS: Nginx, PHP-FPM and Redis restart followed by HTTP and background-worker recovery.'
