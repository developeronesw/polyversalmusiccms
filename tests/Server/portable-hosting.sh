#!/usr/bin/env bash
# Disposable Ubuntu runner only. Emulates a hosting panel with a separate PHP pool.
set -euo pipefail
test "$GITHUB_ACTIONS" = true
root=/srv/polyversal/hosted-ci
account=pvhostedci
sudo useradd --system --user-group --no-create-home --shell /usr/sbin/nologin "$account"
sudo install -d -m 755 -o root -g root /srv/polyversal
archive=$(find artifact -maxdepth 1 -name 'PolyversalMusicCMS-*-test.zip' -print)
digest=$(awk '{print $1}' "$archive.sha256")
sudo python3 bin/install-fresh.py "$archive" "$digest" --root "$root" --service-user "$account"
test "$(sudo stat -c '%U:%a' "$root/artisan")" = root:644
test "$(sudo stat -c '%U:%a' "$root/data")" = "$account:700"
sudo -u "$account" test ! -w "$root/artisan"
sudo -u www-data test ! -r "$root/data"
# CLI setup must work with root-owned source and no writable application root.
cli_root=/srv/polyversal/cli-ci
sudo python3 bin/install-fresh.py "$archive" "$digest" --root "$cli_root" --service-user "$account"
sudo -u "$account" /usr/bin/php8.3 "$cli_root/bin/prepare-install.php" >/dev/null
sudo test -f "$cli_root/data/.env"
sudo test -f "$cli_root/data/setup-key.hash"
sudo test ! -e "$cli_root/.env"
if sudo -u "$account" /usr/bin/php8.3 "$cli_root/bin/prepare-install.php" >/dev/null; then echo 'Unexpected setup-key regeneration'; exit 1; fi
if sudo python3 bin/install-fresh.py "$archive" "$digest" --root "$root" --service-user "$account"; then exit 1; fi
# A privileged install through any tenant-writable ancestor must be refused.
sudo install -d -o "$account" -g "$account" -m 755 /srv/polyversal/untrusted
if sudo python3 bin/install-fresh.py "$archive" "$digest" --root /srv/polyversal/untrusted/site --service-user "$account"; then exit 1; fi
sudo test ! -e /srv/polyversal/untrusted/site
# Separate database and pool. The original site remains on its own root/user/pool.
export PGPASSWORD=ci-disposable-password
psql -h 127.0.0.1 -U polyversal -d postgres -v ON_ERROR_STOP=1 -c "CREATE ROLE pvhosteddb LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE PASSWORD 'ci-hosted-disposable-password'"
psql -h 127.0.0.1 -U polyversal -d postgres -v ON_ERROR_STOP=1 -c 'CREATE DATABASE polyversal_hosted_ci OWNER pvhosteddb'
# The original CI database user is a fixture superuser; deny the new non-superuser login access to the original database.
psql -h 127.0.0.1 -U polyversal -d postgres -v ON_ERROR_STOP=1 -c 'REVOKE CONNECT ON DATABASE polyversal_web_ci FROM PUBLIC'
if PGPASSWORD=ci-hosted-disposable-password psql -h 127.0.0.1 -U pvhosteddb -d polyversal_web_ci -Atc 'select 1'; then echo 'Unexpected cross-site DB access'; exit 1; fi
sudo tee /etc/php/8.3/fpm/pool.d/polyversal-hosted-ci.conf >/dev/null <<'FPM'
[polyversal-hosted-ci]
user = pvhostedci
group = pvhostedci
listen = /run/php/polyversal-hosted-ci.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = ondemand
pm.max_children = 3
php_admin_flag[display_errors] = off
php_admin_value[upload_max_filesize] = 80M
php_admin_value[post_max_size] = 90M
FPM
{
    printf 'server {\n listen 127.0.0.1:8445 ssl;\n server_name localhost;\n ssl_certificate /etc/nginx/polyversal-ci/cert.pem;\n ssl_certificate_key /etc/nginx/polyversal-ci/key.pem;\n'
    sudo python3 bin/hosting-config.py nginx --root "$root" --service-user "$account" --fpm unix:/run/php/polyversal-hosted-ci.sock
    printf '}\n'
} | sudo tee /etc/nginx/sites-available/polyversal-hosted-ci >/dev/null
sudo ln -s /etc/nginx/sites-available/polyversal-hosted-ci /etc/nginx/sites-enabled/polyversal-hosted-ci
sudo /usr/sbin/php-fpm8.3 -t
sudo nginx -t
sudo systemctl reload php8.3-fpm nginx
sudo python3 bin/hosting-config.py worker --root "$root" --service-user "$account" --instance hosted-ci | sudo tee /etc/systemd/system/polyversal-hosted-ci-worker.service >/dev/null
sudo systemd-analyze verify /etc/systemd/system/polyversal-hosted-ci-worker.service
node /tmp/polyversal-browser/portable-install.mjs
sudo test -f "$root/data/installation.enc"
sudo -u www-data test ! -r "$root/data/installation.enc"
sudo -u "$account" test ! -r /var/www/polyversal/data/installation.enc
# Verify the second instance has its own Redis namespace and worker can consume its own job.
prefix=$(sudo sed -n 's/^REDIS_PREFIX=//p' "$root/data/.env")
original=$(sudo sed -n 's/^REDIS_PREFIX=//p' /var/www/polyversal/data/.env)
[[ "$prefix" =~ ^pv_[a-f0-9]{32}_$ && "$original" =~ ^pv_[a-f0-9]{32}_$ && "$prefix" != "$original" ]]
token=$(openssl rand -hex 16)
cd "$root"
sudo -u "$account" /usr/bin/php8.3 artisan polyversal:runtime "$token"
# The original instance must not consume the second site's queued diagnostic job.
sudo -u www-data /usr/bin/php8.3 /var/www/polyversal/artisan queue:work redis --queue=diagnostics --once --tries=1 --timeout=20
if sudo -u "$account" /usr/bin/php8.3 artisan polyversal:runtime "$token" --check; then
    echo 'Unexpected cross-instance queue execution'; exit 1
fi
sudo -u "$account" /usr/bin/php8.3 artisan queue:work redis --queue=diagnostics --once --tries=1 --timeout=20
sudo -u "$account" /usr/bin/php8.3 artisan polyversal:runtime "$token" --check
sudo systemctl daemon-reload
sudo systemctl start polyversal-hosted-ci-worker
sudo systemctl is-active --quiet polyversal-hosted-ci-worker
sudo systemctl stop polyversal-hosted-ci-worker
curl --insecure --fail --silent --show-error --max-time 20 https://localhost:8443/ >/dev/null
curl --insecure --fail --silent --show-error --max-time 20 https://localhost:8445/ >/dev/null
echo 'PASS: custom root and account, separate PHP pool, browser installation, private files and Redis isolation; both sites respond.'
