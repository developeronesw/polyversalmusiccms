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
# Prevent new connections to ONLY the disposable test database and terminate
# existing connections. Keep the control connection on the postgres database.
export PGPASSWORD=ci-disposable-password
sql(){ psql -h 127.0.0.1 -U polyversal -d postgres -v ON_ERROR_STOP=1 "$@"; }
restore_db(){ sql -c 'ALTER DATABASE polyversal_web_ci ALLOW_CONNECTIONS true' >/dev/null; }
trap restore_db EXIT
sql -c 'ALTER DATABASE polyversal_web_ci ALLOW_CONNECTIONS false'
sql -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='polyversal_web_ci' AND pid <> pg_backend_pid()"
code=$(curl --insecure --silent --show-error --max-time 20 -o /tmp/polyversal-db-outage.html -w '%{http_code}' "$origin/music")
[[ "$code" = 500 || "$code" = 503 ]]
if grep -Eqi 'ci-disposable-password|SQLSTATE|Stack trace|APP_KEY=' /tmp/polyversal-db-outage.html; then
  echo 'Sensitive diagnostic leaked during database outage'; exit 1
fi
restore_db
trap - EXIT
probe
curl --insecure --fail --silent --show-error --max-time 15 "$origin/music" -o /dev/null
echo 'PASS: database connection interruption fails safely and HTTP catalog recovers.'
