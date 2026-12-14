#!/usr/bin/env bash
# Disposable runner only. Restore into a separate database and private directory.
set -euo pipefail
test "$GITHUB_ACTIONS" = true
root=/var/www/polyversal
source "$GITHUB_WORKSPACE/tests/Server/recovery-state.sh"
work=$(sudo mktemp -d /var/tmp/polyversal-recovery.XXXXXXXX)
sudo chown www-data:www-data "$work"
sudo chmod 700 "$work"
sudo -u www-data mkdir -m 700 "$work/gnupg" "$work/backups" "$work/restored"
sudo -u www-data env GNUPGHOME="$work/gnupg" gpg --batch --passphrase '' --quick-generate-key 'Disposable Polyversal QA <qa@example.test>' rsa2048 encr 1d >/dev/null 2>&1
fingerprint=$(sudo -u www-data env GNUPGHOME="$work/gnupg" gpg --batch --with-colons --list-keys | awk -F: '$1=="fpr"{print $10;exit}')
[[ "$fingerprint" =~ ^[A-F0-9]{40}$ ]]
sudo -u www-data mkdir -p "$root/data/media" "$root/data/legal-docs"
printf 'synthetic media fixture\n' | sudo -u www-data tee "$root/data/media/qa.txt" >/dev/null
printf 'synthetic legal fixture, not personal information\n' | sudo -u www-data tee "$root/data/legal-docs/qa.txt" >/dev/null
export PGPASSWORD=ci-disposable-password
owner_state_before=$(owner_recovery_state polyversal_web_ci)
restored_state_after=$(expected_after_recovery "$owner_state_before" /tmp/polyversal-browser/restore-code)
cd "$root"
sudo -u www-data /usr/bin/php8.3 artisan down
sudo -u www-data env GNUPGHOME="$work/gnupg" /usr/bin/php8.3 artisan polyversal:backup --recipient="$fingerprint" --output="$work/backups"
snapshot=$(sudo find "$work/backups" -maxdepth 1 -name '*.tar.gpg' -print -quit)
test -n "$snapshot"
sudo -u www-data env GNUPGHOME="$work/gnupg" gpg --batch --decrypt --output "$work/restored/snapshot.tar" "$snapshot" 2>/dev/null
sudo -u www-data tar -xf "$work/restored/snapshot.tar" -C "$work/restored"
sudo test -f "$work/restored/database.dump"
sudo cmp "$work/restored/active.env" "$root/data/.env"
sudo cmp "$work/restored/data/installation.enc" "$root/data/installation.enc"
sudo cmp "$work/restored/data/media/qa.txt" "$root/data/media/qa.txt"
sudo cmp "$work/restored/data/legal-docs/qa.txt" "$root/data/legal-docs/qa.txt"
# Independently exercise age encryption and decryption with a disposable identity.
sudo -u www-data age-keygen -o "$work/age-identity" 2>/dev/null
age_recipient=$(sudo -u www-data age-keygen -y "$work/age-identity")
sudo -u www-data /usr/bin/php8.3 artisan polyversal:backup --age-recipient="$age_recipient" --output="$work/backups"
age_snapshot=$(sudo find "$work/backups" -maxdepth 1 -name '*.tar.age' -print -quit)
test -n "$age_snapshot"
sudo -u www-data mkdir -m 700 "$work/age-restored"
sudo -u www-data age --decrypt --identity "$work/age-identity" --output "$work/age-restored/snapshot.tar" "$age_snapshot"
sudo -u www-data tar -xf "$work/age-restored/snapshot.tar" -C "$work/age-restored"
sudo -u www-data pg_restore --list "$work/age-restored/database.dump" >/dev/null
sudo cmp "$work/age-restored/active.env" "$root/data/.env"
sudo cmp "$work/age-restored/data/installation.enc" "$root/data/installation.enc"
sudo cmp "$work/age-restored/data/media/qa.txt" "$root/data/media/qa.txt"
sudo diff -qr "$root/data/legal-docs" "$work/age-restored/data/legal-docs"
echo 'PASS: age-encrypted snapshot decrypts and preserves private files and a readable PostgreSQL dump.'
# Verify the actual encrypted onboarding documents, not just the QA text fixture.
sudo diff -qr "$root/data/legal-docs" "$work/restored/data/legal-docs"
psql -h 127.0.0.1 -U polyversal -d polyversal_web_ci -v ON_ERROR_STOP=1 -c 'CREATE DATABASE polyversal_restore_ci'
sudo -u www-data env PGPASSWORD="$PGPASSWORD" pg_restore -h 127.0.0.1 -U polyversal -d polyversal_restore_ci --exit-on-error "$work/restored/database.dump"
test "$(psql -h 127.0.0.1 -U polyversal -d polyversal_restore_ci -Atc "select count(*) from users where username='browserowner' and email='owner@example.test' and role='owner' and mfa_secret is not null")" = 1
test "$(psql -h 127.0.0.1 -U polyversal -d polyversal_restore_ci -Atc "select value->>'name' from settings where key='site'")" = 'Polyversal QA Preserved'
test "$(psql -h 127.0.0.1 -U polyversal -d polyversal_restore_ci -Atc "select value->>'timezone' from settings where key='site'")" = UTC
assert_recovery_state polyversal_restore_ci "$owner_state_before" 'Restored DB starts with the exact original recovery state'
# Boot an independent restored application from a clean copy of the compiled ZIP.
restored=/var/www/polyversal-restored
test ! -e "$restored"
sudo mkdir "$restored"
sudo unzip -q "$GITHUB_WORKSPACE"/artifact/PolyversalMusicCMS-*-test.zip -d "$restored"
sudo cp -a "$work/restored/data/." "$restored/data/"
# The backup contains persistent storage but intentionally excludes framework runtime state.
sudo cp -a "$work/restored/storage/." "$restored/storage/"
sudo chown -R www-data:www-data "$restored/data" "$restored/storage" "$restored/bootstrap/cache"
sudo chmod 700 "$restored/data" "$restored/storage" "$restored/bootstrap/cache"
# Same APP_KEY is essential for decrypting restored MFA/config, but Redis keys must be isolated.
sudo -u www-data sed -i '/^REDIS_PREFIX=/d' "$restored/data/.env"
printf '\nREDIS_PREFIX=pv_restore_ci_\n' | sudo -u www-data tee -a "$restored/data/.env" >/dev/null
cd "$restored"
sudo -u www-data /usr/bin/php8.3 artisan down
sudo -u www-data /usr/bin/php8.3 artisan polyversal:rebind-restored --database=polyversal_restore_ci --url=https://localhost:8444
sudo -u www-data /usr/bin/php8.3 artisan up
{
  printf 'server {\n listen 127.0.0.1:8444 ssl;\n server_name localhost;\n ssl_certificate /etc/nginx/polyversal-ci/cert.pem;\n ssl_certificate_key /etc/nginx/polyversal-ci/key.pem;\n'
  sed 's|/var/www/polyversal|/var/www/polyversal-restored|g' "$restored/deploy/nginx-root.conf.example"
  printf '\n}\n'
} | sudo tee /etc/nginx/sites-available/polyversal-restored >/dev/null
sudo ln -s /etc/nginx/sites-available/polyversal-restored /etc/nginx/sites-enabled/polyversal-restored
sudo nginx -t
sudo systemctl reload nginx
node /tmp/polyversal-browser/restored-install.mjs
# Verify isolation and exact one-time consumption, regardless of earlier MFA use.
assert_recovery_state polyversal_web_ci "$owner_state_before" 'Original database recovery state unchanged'
assert_recovery_state polyversal_restore_ci "$restored_state_after" 'Only the selected restore code was consumed'
sudo diff -qr "$root/data/legal-docs" "$restored/data/legal-docs"
cd "$root"
sudo -u www-data /usr/bin/php8.3 artisan up
sudo rm -rf -- "$work"
echo 'PASS: encrypted backup, decryption, private file integrity and restore into an independent PostgreSQL database.'
