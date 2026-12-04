#!/usr/bin/env bash
set -euo pipefail
test "$GITHUB_ACTIONS" = true
cd /var/www/polyversal
token=$(openssl rand -hex 16)
sudo -u www-data /usr/bin/php8.3 artisan polyversal:runtime "$token"
sudo -u www-data /usr/bin/php8.3 artisan queue:work redis --queue=diagnostics --once --tries=1 --timeout=20
sudo -u www-data /usr/bin/php8.3 artisan polyversal:runtime "$token" --check
echo 'PASS: actual Redis cache write, queued job processed by separate PHP worker, cache result read.'
