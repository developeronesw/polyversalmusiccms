#!/usr/bin/env bash
# Actual clamd/clamdscan integration with a harmless custom signature.
# This validates rejection and outage handling, NOT real malware coverage.
set -euo pipefail
test "$GITHUB_ACTIONS" = true
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -qq clamav-daemon
sudo systemctl stop clamav-daemon.service clamav-daemon.socket 2>/dev/null || true
sudo systemctl stop clamav-freshclam.service 2>/dev/null || true
# Use distribution-standard paths allowed by the daemon's confinement profile.
sudo install -d -o clamav -g clamav -m 755 /run/clamav /var/lib/clamav
sudo chown clamav:clamav /run/clamav
sudo usermod -aG clamav www-data
marker='POLYVERSAL_QA_SYNTHETIC_SIGNATURE_20261205'
hex=$(printf '%s' "$marker" | od -An -v -tx1 | tr -d ' \n')
printf 'Polyversal.QA.Synthetic:0:*:%s\n' "$hex" | sudo tee /var/lib/clamav/qa.ndb >/dev/null
# Disposable runner socket only; production socket permissions must be restricted.
sudo tee /etc/clamav/clamd.conf >/dev/null <<'EOF'
DatabaseDirectory /var/lib/clamav
LocalSocket /run/clamav/clamd.ctl
LocalSocketGroup clamav
LocalSocketMode 660
FixStaleSocket yes
User clamav
Foreground yes
EOF
work=$(mktemp -d)
chmod 755 "$work"
cleanup(){
  sudo systemctl stop polyversal-ci-clamd.service 2>/dev/null || true
  if [ -f "$work/env-saved" ]; then
    sudo cp "$work/env-saved" /var/www/polyversal/data/.env
    sudo chown www-data:www-data /var/www/polyversal/data/.env
    sudo chmod 600 /var/www/polyversal/data/.env
    sudo systemctl restart php8.3-fpm
  fi
  rm -rf "$work"
}
trap cleanup EXIT
printf 'Clean synthetic legal fixture\n' > "$work/clean.txt"
printf '%s\n' "$marker" > "$work/reject.txt"
chmod 644 "$work"/*.txt
sudo systemd-run --unit=polyversal-ci-clamd --property=Type=exec /usr/sbin/clamd --foreground --config-file=/etc/clamav/clamd.conf
for i in $(seq 1 30); do
 if sudo -u www-data clamdscan --stream --no-summary "$work/clean.txt" >/dev/null 2>&1; then break; fi
 sleep 1
done
sudo -u www-data clamdscan --stream --no-summary "$work/clean.txt"
set +e
sudo -u www-data clamdscan --stream --no-summary "$work/reject.txt"
rc=$?
set -e
test "$rc" = 1
cat > "$work/check.php" <<'PHP'
<?php
require '/var/www/polyversal/vendor/autoload.php';
$app=require '/var/www/polyversal/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['polyversal.legal_scan_required'=>true]);
$expected=$argv[2];
try{
 App\Services\LegalScan::check($argv[1]);
 if($expected!=='clean')throw new RuntimeException('Scanner accepted rejected input.');
 echo "PASS: LegalScan accepts clean fixture.\n";
}catch(Illuminate\Validation\ValidationException $e){
 if($expected==='clean')throw $e;
 echo "PASS: LegalScan rejects ".$expected." fixture.\n";
}
PHP
chmod 644 "$work/check.php"
sudo -u www-data php8.3 "$work/check.php" "$work/clean.txt" clean
sudo -u www-data php8.3 "$work/check.php" "$work/reject.txt" signature
# Enable only in this disposable installed fixture, then restore the private env.
sudo cp /var/www/polyversal/data/.env "$work/env-saved"
sudo chmod 600 "$work/env-saved"
sudo sed -i '/^POLYVERSAL_LABEL_ALPHA=/d; /^POLYVERSAL_LEGAL_SCAN_REQUIRED=/d' /var/www/polyversal/data/.env
printf '\nPOLYVERSAL_LABEL_ALPHA=true\nPOLYVERSAL_LEGAL_SCAN_REQUIRED=true\n' | sudo tee -a /var/www/polyversal/data/.env >/dev/null
sudo systemctl restart php8.3-fpm
# Fixture email verification only: real SMTP delivery is a separate gate.
PGPASSWORD=ci-disposable-password psql -h 127.0.0.1 -U polyversal -d polyversal_web_ci -v ON_ERROR_STOP=1 -c "UPDATE users SET email_verified_at=now() WHERE username IN ('browserowner','browserlistener')"
node /tmp/polyversal-browser/legal-acceptance.mjs
sudo systemctl stop polyversal-ci-clamd.service
for i in $(seq 1 15); do
 if ! sudo test -S /run/clamav/clamd.ctl; then break; fi
 sleep 1
done
sudo -u www-data php8.3 "$work/check.php" "$work/clean.txt" unavailable
echo 'PASS: actual scanner clean, synthetic-signature rejection and fail-closed daemon outage.'
