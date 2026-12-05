#!/usr/bin/env bash
# Actual clamd/clamdscan integration with a harmless custom signature.
# This validates rejection and outage handling, NOT real malware coverage.
set -euo pipefail
test "$GITHUB_ACTIONS" = true
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -qq clamav-daemon
sudo systemctl stop clamav-daemon.service clamav-daemon.socket 2>/dev/null || true
sudo install -d -o clamav -g clamav -m 755 /run/clamav /var/lib/polyversal-ci-clamav
marker='POLYVERSAL_QA_SYNTHETIC_SIGNATURE_20261205'
hex=$(printf '%s' "$marker" | od -An -v -tx1 | tr -d ' \n')
printf 'Polyversal.QA.Synthetic:0:*:%s\n' "$hex" | sudo tee /var/lib/polyversal-ci-clamav/qa.ndb >/dev/null
# Disposable runner socket only; production socket permissions must be restricted.
sudo tee /etc/clamav/clamd.conf >/dev/null <<'EOF'
DatabaseDirectory /var/lib/polyversal-ci-clamav
LocalSocket /run/clamav/clamd.ctl
LocalSocketMode 666
FixStaleSocket yes
User clamav
PidFile /run/clamav/polyversal-ci.pid
Foreground no
EOF
work=$(mktemp -d)
chmod 755 "$work"
trap 'if sudo test -f /run/clamav/polyversal-ci.pid; then sudo kill "$(sudo cat /run/clamav/polyversal-ci.pid)" 2>/dev/null || true; fi; rm -rf "$work"' EXIT
printf 'Clean synthetic legal fixture\n' > "$work/clean.txt"
printf '%s\n' "$marker" > "$work/reject.txt"
chmod 644 "$work"/*.txt
sudo clamd --config-file=/etc/clamav/clamd.conf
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
sudo kill "$(sudo cat /run/clamav/polyversal-ci.pid)"
for i in $(seq 1 15); do
 if ! sudo test -S /run/clamav/clamd.ctl; then break; fi
 sleep 1
done
sudo -u www-data php8.3 "$work/check.php" "$work/clean.txt" unavailable
echo 'PASS: actual scanner clean, synthetic-signature rejection and fail-closed daemon outage.'
