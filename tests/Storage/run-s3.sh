#!/usr/bin/env bash
set -euo pipefail
test "$GITHUB_ACTIONS" = true
venv=$(mktemp -d)
trap 'if [[ -n "${pid:-}" ]]; then kill "$pid" 2>/dev/null || true; fi; rm -rf "$venv"' EXIT
python3 -m venv "$venv"
"$venv/bin/pip" -q install 'moto[server]>=5,<6'
"$venv/bin/moto_server" -H 127.0.0.1 -p 5000 >"$venv/server.log" 2>&1 &
pid=$!
for i in $(seq 1 60); do
  if curl -fsS http://127.0.0.1:5000/ >/dev/null; then break; fi
  sleep 1
done
curl -fsS http://127.0.0.1:5000/ >/dev/null
php tests/Storage/s3-roundtrip.php
