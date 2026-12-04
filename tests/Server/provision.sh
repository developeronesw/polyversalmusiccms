#!/usr/bin/env bash
# Disposable GitHub-hosted Ubuntu runner ONLY. Never run on a production VPS.
set -euo pipefail
test "$GITHUB_ACTIONS" = true
root=/var/www/polyversal
test ! -e "$root"
sudo apt-get update -qq
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -qq nginx php8.3-cli php8.3-fpm php8.3-pgsql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-redis redis-server ffmpeg postgresql-client gnupg unzip
(cd artifact && sha256sum -c PolyversalMusicCMS-*-test.zip.sha256 2>/dev/null) || {
    # Existing packager includes the original absolute build path in its checksum file.
    # Verify against the local artifact name without trusting the original path.
    archive=$(find artifact -maxdepth 1 -name 'PolyversalMusicCMS-*-test.zip' -print)
    digest=$(awk '{print $1}' "$archive.sha256")
    [[ "$digest" =~ ^[0-9a-f]{64}$ ]]
    printf '%s  %s\n' "$digest" "$archive" | sha256sum -c -
}
sudo mkdir -p "$root"
sudo unzip -q artifact/PolyversalMusicCMS-*-test.zip -d "$root"
sudo chown -R root:root "$root"
sudo find "$root" -type d -exec chmod 755 {} +
sudo find "$root" -type f -exec chmod 644 {} +
sudo chown -R www-data:www-data "$root/data" "$root/storage" "$root/bootstrap/cache"
sudo chmod 700 "$root/data" "$root/storage" "$root/bootstrap/cache"
sudo install -d -m 700 /etc/nginx/polyversal-ci
sudo openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=localhost' -addext 'subjectAltName=DNS:localhost,IP:127.0.0.1' -keyout /etc/nginx/polyversal-ci/key.pem -out /etc/nginx/polyversal-ci/cert.pem >/dev/null 2>&1
{
  printf 'server {\n listen 127.0.0.1:8443 ssl;\n server_name localhost;\n ssl_certificate /etc/nginx/polyversal-ci/cert.pem;\n ssl_certificate_key /etc/nginx/polyversal-ci/key.pem;\n client_max_body_size 10m;\n'
  cat "$root/deploy/nginx-root.conf.example"
  printf '\n}\n'
} | sudo tee /etc/nginx/sites-available/polyversal-ci >/dev/null
sudo ln -s /etc/nginx/sites-available/polyversal-ci /etc/nginx/sites-enabled/polyversal-ci
sudo nginx -t
sudo systemctl restart php8.3-fpm redis-server nginx
test "$(redis-cli ping)" = PONG
ffmpeg -version | sed -n '1p'
ffprobe -version | sed -n '1p'
curl --fail --silent --show-error --insecure --location --max-time 20 https://localhost:8443/ >/tmp/polyversal-first.html
sudo test -f "$root/data/setup-key.txt"
sudo test -f "$root/data/.env"
echo 'Compiled ZIP served through Nginx and PHP-FPM; first-visit setup created.'
