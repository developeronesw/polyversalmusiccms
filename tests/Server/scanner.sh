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
# Use precisely the same inert PDF bytes in the direct scanner and browser tests.
node --input-type=module - "$work" <<'JS'
import {writeFileSync} from 'node:fs'
import {cleanPdf,rejectedPdf} from '/tmp/polyversal-browser/legal-fixtures.mjs'
const dir=process.argv[2]
writeFileSync(dir+'/clean.pdf',cleanPdf())
writeFileSync(dir+'/reject.pdf',rejectedPdf())
JS
# A file hash signature makes synthetic PDF detection independent of PDF parser
# normalization changes. Keep the existing raw marker signature test too.
printf '%s:%s:Polyversal.QA.Synthetic.PDF\n' "$(sha256sum "$work/reject.pdf" | awk '{print $1}')" "$(stat -c %s "$work/reject.pdf")" | sudo tee /var/lib/clamav/qa-pdf.hsb >/dev/null
chmod 644 "$work"/*.txt "$work"/*.pdf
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
sudo -u www-data clamdscan --stream --no-summary "$work/clean.pdf"
set +e
sudo -u www-data clamdscan --stream --no-summary "$work/reject.pdf"
rc=$?
set -e
test "$rc" = 1
echo 'PASS: exact browser PDF fixture is rejected by actual scanner.'
cat > "$work/check.php" <<'PHP'
<?php
require '/var/www/polyversal/vendor/autoload.php';
$app=require '/var/www/polyversal/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['polyversal.legal_scan_required'=>true]);
$expected=$argv[2];
try{
 App\Services\LegalScan::check($argv[1]);
 if($expected!=='clean'){fwrite(STDERR,"FAIL: Scanner accepted rejected fixture.\n");exit(1);}
 echo "PASS: LegalScan accepts clean fixture.\n";
}catch(Illuminate\Validation\ValidationException $e){
 if($expected==='clean'){
    fwrite(STDERR,"FAIL: LegalScan rejected clean fixture.\n");
    // Only synthetic runner paths/output are inspected here, never real legal documents.
    try{
        $p=new Symfony\Component\Process\Process(['/usr/bin/clamdscan','--stream','--no-summary',$argv[1]],base_path());
        $p->setTimeout(30);
        fwrite(STDERR,"Direct Symfony Process exit=".$p->run()."\n".$p->getOutput().$p->getErrorOutput());
    }catch(Throwable $diagnostic){fwrite(STDERR,get_class($diagnostic).": ".$diagnostic->getMessage()."\n");}
    exit(1);
 }
 echo "PASS: LegalScan rejects ".$expected." fixture.\n";
}catch(Throwable $e){fwrite(STDERR,"FAIL: ".get_class($e)."\n");exit(1);}
PHP
chmod 644 "$work/check.php"
# Ensure the PHP subprocess does not inherit an inaccessible checkout directory.
(cd /var/www/polyversal && sudo -u www-data php8.3 "$work/check.php" "$work/clean.txt" clean)
sudo -u www-data php8.3 "$work/check.php" "$work/reject.txt" signature
sudo -u www-data php8.3 "$work/check.php" "$work/clean.pdf" clean
sudo -u www-data php8.3 "$work/check.php" "$work/reject.pdf" signature
# Enable only in this disposable installed fixture, then restore the private env.
sudo cp /var/www/polyversal/data/.env "$work/env-saved"
sudo chmod 600 "$work/env-saved"
sudo sed -i '/^POLYVERSAL_LABEL_ALPHA=/d; /^POLYVERSAL_LEGAL_SCAN_REQUIRED=/d' /var/www/polyversal/data/.env
printf '\nPOLYVERSAL_LABEL_ALPHA=true\nPOLYVERSAL_LEGAL_SCAN_REQUIRED=true\n' | sudo tee -a /var/www/polyversal/data/.env >/dev/null
sudo systemctl restart php8.3-fpm
# Fixture email verification only: real SMTP delivery is a separate gate.
PGPASSWORD=ci-disposable-password psql -h 127.0.0.1 -U polyversal -d polyversal_web_ci -v ON_ERROR_STOP=1 -c "UPDATE users SET email_verified_at=now() WHERE username IN ('browserowner','browserlistener')"
if ! node /tmp/polyversal-browser/legal-acceptance.mjs; then
  sudo grep -h 'Legal scanner rejected upload' /var/www/polyversal/storage/logs/*.log 2>/dev/null | tail -n 20 || true
  # Synthetic database only: distinguish an accepted document from a lost browser error.
  PGPASSWORD=ci-disposable-password psql -h 127.0.0.1 -U polyversal -d polyversal_web_ci -v ON_ERROR_STOP=1 -c 'SELECT kind, count(*) FROM legal_documents GROUP BY kind' || true
  exit 1
fi
sudo systemctl stop polyversal-ci-clamd.service
for i in $(seq 1 15); do
 if ! sudo test -S /run/clamav/clamd.ctl; then break; fi
 sleep 1
done
sudo -u www-data php8.3 "$work/check.php" "$work/clean.txt" unavailable
echo 'PASS: actual scanner clean, synthetic-signature rejection and fail-closed daemon outage.'
