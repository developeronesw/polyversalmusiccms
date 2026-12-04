#!/usr/bin/env bash
# Disposable runner only. Restore into a separate database and private directory.
set -euo pipefail
test "$GITHUB_ACTIONS" = true
root=/var/www/polyversal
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
export PGPASSWORD=ci-disposable-password
psql -h 127.0.0.1 -U polyversal -d polyversal_web_ci -v ON_ERROR_STOP=1 -c 'CREATE DATABASE polyversal_restore_ci'
sudo -u www-data env PGPASSWORD="$PGPASSWORD" pg_restore -h 127.0.0.1 -U polyversal -d polyversal_restore_ci --exit-on-error "$work/restored/database.dump"
test "$(psql -h 127.0.0.1 -U polyversal -d polyversal_restore_ci -Atc "select count(*) from users where username='browserowner' and email='owner@example.test' and role='owner' and mfa_secret is not null")" = 1
test "$(psql -h 127.0.0.1 -U polyversal -d polyversal_restore_ci -Atc "select value->>'name' from settings where key='site'")" = 'Polyversal QA Preserved'
test "$(psql -h 127.0.0.1 -U polyversal -d polyversal_restore_ci -Atc "select value->>'timezone' from settings where key='site'")" = UTC
sudo -u www-data /usr/bin/php8.3 artisan up
sudo rm -rf -- "$work"
echo 'PASS: encrypted backup, decryption, private file integrity and restore into an independent PostgreSQL database.'
