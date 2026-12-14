#!/usr/bin/env bash
# Disposable runner only. No official release or real signing key is used.
set -Eeuo pipefail
test "$GITHUB_ACTIONS" = true
root=/var/www/polyversal
source "$GITHUB_WORKSPACE/tests/Server/recovery-state.sh"
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out "$work/private.pem" 2>/dev/null
openssl pkey -in "$work/private.pem" -pubout -out "$work/public.pem"
sudo install -m 644 -o root -g root "$work/public.pem" /etc/nginx/polyversal-ci/update-public.pem
export PGPASSWORD=ci-disposable-password
psql -h 127.0.0.1 -U polyversal -d polyversal_web_ci -v ON_ERROR_STOP=1 -c 'CREATE DATABASE polyversal_failed_ci'
psql -h 127.0.0.1 -U polyversal -d polyversal_web_ci -v ON_ERROR_STOP=1 -c 'CREATE DATABASE polyversal_upgrade_ci'
unzip -q artifact/PolyversalMusicCMS-*-test.zip -d "$work/package"
printf '0.1.1\n' > "$work/package/VERSION"
cat > "$work/package/database/migrations/2026_12_03_999999_create_upgrade_probe.php" <<'PHP'
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::create('upgrade_probe',fn(Blueprint $table)=>$table->id()); }
    public function down(): void { Schema::dropIfExists('upgrade_probe'); }
};
PHP
cp "$work/package/app/Console/Commands/UpgradeHealth.php" "$work/health-original.php"
# Inject a failure only after directory exchange, not before. This exercises the actual rollback path.
python3 - "$work/package/app/Console/Commands/UpgradeHealth.php" <<'PY'
import sys
from pathlib import Path
p = Path(sys.argv[1])
s = p.read_text()
needle = "if (!InstallationState::installed()"
assert needle in s
p.write_text(s.replace(needle, "if (base_path()==='/var/www/polyversal') throw new \\RuntimeException('Synthetic post-switch failure.');\n            " + needle, 1))
PY
function sign_fixture() {
    local label=$1
    mkdir "$work/$label"
    (cd "$work/package" && zip -q -r "$work/$label/PolyversalMusicCMS-0.1.1.zip" .)
    python3 - "$work/$label" <<'PY'
import hashlib,json,sys
from pathlib import Path
p=Path(sys.argv[1]); z=p/'PolyversalMusicCMS-0.1.1.zip'
(p/'manifest.json').write_text(json.dumps({'repository':'developeronesw/polyversalmusiccms','version':'0.1.1','file':z.name,'size':z.stat().st_size,'sha256':hashlib.sha256(z.read_bytes()).hexdigest()}))
PY
    openssl dgst -sha256 -sign "$work/private.pem" "$work/$label/manifest.json" | base64 -w0 > "$work/$label/manifest.sig"
}
sign_fixture failed
cp "$work/health-original.php" "$work/package/app/Console/Commands/UpgradeHealth.php"
sign_fixture success
# Capture preserved file hashes and record values before maintenance.
owner_state_before=$(owner_recovery_state polyversal_web_ci)
upgraded_state_after=$(expected_after_recovery "$owner_state_before" /tmp/polyversal-browser/upgrade-code)
state_before=$(sudo sha256sum "$root/data/installation.enc" | cut -d ' ' -f1)
media_before=$(sudo sha256sum "$root/data/media/qa.txt" | cut -d ' ' -f1)
legal_before=$(sudo find "$root/data/legal-docs" -type f -exec sha256sum {} + | LC_ALL=C sort)
owner_before=$(psql -h 127.0.0.1 -U polyversal -d polyversal_web_ci -Atc "select id||':'||username||':'||email||':'||password||':'||mfa_secret from users where role='owner'")
sudo -u www-data /usr/bin/php8.3 "$root/artisan" down
sudo systemctl stop php8.3-fpm
# Tampered signature must fail before touching live data or destination.
printf 'invalid' > "$work/invalid.sig"
if sudo bash "$root/bin/activate-upgrade.sh" "$root" "$work/success/PolyversalMusicCMS-0.1.1.zip" "$work/success/manifest.json" "$work/invalid.sig" /etc/nginx/polyversal-ci/update-public.pem polyversal_failed_ci --offline-confirmed; then
    echo 'Invalid signature unexpectedly accepted'; exit 1
fi
test "$(sudo sha256sum "$root/data/installation.enc" | cut -d ' ' -f1)" = "$state_before"
# Exercise the /srv path restriction with a minimal offline, root-owned fixture.
# It must reject a shared PHP service and reach signature verification with the dedicated service.
srv_probe=/srv/polyversal/qa-path-probe
sudo install -d -m 755 "$srv_probe/bin" "$srv_probe/app/Services" "$srv_probe/storage/framework"
sudo install -m 644 "$root/VERSION" "$srv_probe/VERSION"
sudo install -m 644 "$root/bin/verify-upgrade.php" "$root/bin/exchange-directories.py" "$srv_probe/bin/"
sudo install -m 644 "$root/app/Services/ReleaseStager.php" "$srv_probe/app/Services/"
sudo touch "$srv_probe/storage/framework/down"
if sudo env POLYVERSAL_FPM_SERVICE=php8.3-fpm bash "$root/bin/activate-upgrade.sh" "$srv_probe" "$work/success/PolyversalMusicCMS-0.1.1.zip" "$work/success/manifest.json" "$work/invalid.sig" /etc/nginx/polyversal-ci/update-public.pem polyversal_failed_ci --offline-confirmed >"$work/srv-shared.log" 2>&1; then
    echo 'Shared PHP service unexpectedly accepted'; exit 1
fi
grep -F 'requires the isolated Polyversal PHP-FPM service' "$work/srv-shared.log"
if sudo env POLYVERSAL_FPM_SERVICE=polyversal-music-fpm.service bash "$root/bin/activate-upgrade.sh" "$srv_probe" "$work/success/PolyversalMusicCMS-0.1.1.zip" "$work/success/manifest.json" "$work/invalid.sig" /etc/nginx/polyversal-ci/update-public.pem polyversal_failed_ci --offline-confirmed >"$work/srv-signature.log" 2>&1; then
    echo 'Invalid signature unexpectedly accepted for /srv path'; exit 1
fi
grep -F 'Release verification failed.' "$work/srv-signature.log"
echo 'PASS: /srv path rejects shared FPM and retains signature verification.'
# Signed but unhealthy candidate must be exchanged back, leaving original database intact.
if sudo bash "$root/bin/activate-upgrade.sh" "$root" "$work/failed/PolyversalMusicCMS-0.1.1.zip" "$work/failed/manifest.json" "$work/failed/manifest.sig" /etc/nginx/polyversal-ci/update-public.pem polyversal_failed_ci --offline-confirmed; then
    echo 'Unhealthy candidate unexpectedly accepted'; exit 1
fi
test "$(cat "$root/VERSION")" = '0.1.0-alpha'
test "$(sudo sha256sum "$root/data/installation.enc" | cut -d ' ' -f1)" = "$state_before"
test "$(psql -h 127.0.0.1 -U polyversal -d polyversal_failed_ci -Atc "select to_regclass('upgrade_probe')")" = upgrade_probe
test -z "$(psql -h 127.0.0.1 -U polyversal -d polyversal_web_ci -Atc "select to_regclass('upgrade_probe')")"
assert_recovery_state polyversal_web_ci "$owner_state_before" 'Rollback preserves original recovery state'
assert_recovery_state polyversal_failed_ci "$owner_state_before" 'Failed candidate retains copied recovery state'
echo 'PASS: failed post-switch health check rolled back the active directory and original database binding.'
sudo bash "$root/bin/activate-upgrade.sh" "$root" "$work/success/PolyversalMusicCMS-0.1.1.zip" "$work/success/manifest.json" "$work/success/manifest.sig" /etc/nginx/polyversal-ci/update-public.pem polyversal_upgrade_ci --offline-confirmed
test "$(cat "$root/VERSION")" = '0.1.1'
test "$(sudo sha256sum "$root/data/media/qa.txt" | cut -d ' ' -f1)" = "$media_before"
test "$(sudo find "$root/data/legal-docs" -type f -exec sha256sum {} + | LC_ALL=C sort)" = "$legal_before"
test "$(psql -h 127.0.0.1 -U polyversal -d polyversal_upgrade_ci -Atc "select id||':'||username||':'||email||':'||password||':'||mfa_secret from users where role='owner'")" = "$owner_before"
test "$(psql -h 127.0.0.1 -U polyversal -d polyversal_upgrade_ci -Atc "select value->>'name' from settings where key='site'")" = 'Polyversal QA Preserved'
test "$(psql -h 127.0.0.1 -U polyversal -d polyversal_upgrade_ci -Atc "select to_regclass('upgrade_probe')")" = upgrade_probe
test -z "$(psql -h 127.0.0.1 -U polyversal -d polyversal_web_ci -Atc "select to_regclass('upgrade_probe')")"
sudo -u www-data /usr/bin/php8.3 "$root/artisan" up
sudo systemctl start php8.3-fpm
assert_recovery_state polyversal_upgrade_ci "$owner_state_before" 'Upgrade starts with preserved recovery state'
node /tmp/polyversal-browser/upgraded-install.mjs
assert_recovery_state polyversal_web_ci "$owner_state_before" 'Upgrade leaves original recovery state untouched'
assert_recovery_state polyversal_upgrade_ci "$upgraded_state_after" 'Only selected upgrade code was consumed'
echo 'PASS: signed upgrade activated, new migration applied only to cloned DB, owner credentials, settings, logo, private files and original DB preserved.'
