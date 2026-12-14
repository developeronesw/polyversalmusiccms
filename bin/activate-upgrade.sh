#!/usr/bin/env bash
# Ubuntu 24.04 offline operator path. Do NOT expose through PHP, sudoers, or web endpoints.
set -Eeuo pipefail
umask 077
if [[ $# != 7 || $EUID != 0 || $7 != --offline-confirmed ]]; then
    echo "Usage (root, offline): activate-upgrade.sh ROOT ZIP MANIFEST SIGNATURE TRUSTED_PUBLIC_KEY EMPTY_DATABASE --offline-confirmed" >&2
    exit 2
fi
root=$(realpath -e -- "$1")
archive=$(realpath -e -- "$2")
manifest=$(realpath -e -- "$3")
signature=$(realpath -e -- "$4")
key=$(realpath -e -- "$5")
db=$6
php=/usr/bin/php8.3
service_user=${POLYVERSAL_SERVICE_USER:-www-data}
service_group=${POLYVERSAL_SERVICE_GROUP:-www-data}
fpm_service=${POLYVERSAL_FPM_SERVICE:-php8.3-fpm}
[[ "$service_user" =~ ^[a-z_][a-z0-9_-]*$ && "$service_group" =~ ^[a-z_][a-z0-9_-]*$ && "$fpm_service" =~ ^[a-zA-Z0-9_.@-]+$ && "$service_user" != root && "$service_group" != root ]]
[[ "$root" =~ ^(/var/www/[A-Za-z0-9_-]+|/srv/polyversal/[A-Za-z0-9_-]+)$ && "$db" =~ ^[a-z][a-z0-9_]{0,62}$ ]]
[[ "$1" == "$root" && ! -L "$1" && -d "$root" && -f "$root/VERSION" ]]
# All ancestors must be root-owned and not writable by the web account.
for directory in "$root" "$(dirname "$root")" "$(dirname "$(dirname "$root")")"; do
    [[ $(stat -c %u "$directory") == 0 && $((8#$(stat -c %a "$directory") & 022)) == 0 ]]
done
if [[ "$root" == /srv/polyversal/* && "$fpm_service" != polyversal-music-fpm.service ]]; then
    echo 'The /srv deployment requires the isolated Polyversal PHP-FPM service.' >&2; exit 1
fi
[[ $(stat -c %u "$root") == 0 && $(stat -c %u "$root/bin/verify-upgrade.php") == 0 ]]
[[ $(stat -c %u "$key") == 0 && $((8#$(stat -c %a "$key") & 022)) == 0 ]]
# The operator must stop this installation's workers and schedulers and drain requests.
# For the supported default FPM service, refuse activation while it is running.
if systemctl is-active --quiet "$fpm_service"; then echo 'Stop PHP-FPM and drain all application workers before activation.' >&2; exit 1; fi
[[ -f "$root/storage/framework/down" ]]
cd "$root"
parent=$(dirname "$root")
name=$(basename "$root")
exec 9>"$parent/.$name-upgrade.lock"
flock -n 9
work=$(mktemp -d "$parent/.$name-upgrade.XXXXXXXX")
chmod 711 "$work"
candidate="$work/candidate"
swapped=0
done_ok=0
cleanup() {
    local rc=$?
    trap - EXIT
    if (( swapped && !done_ok )); then
        if ! python3 "$work/exchange.py" "$root" "$candidate"; then
            echo "CRITICAL: automatic directory rollback failed. Keep services stopped; inspect $work." >&2
            exit 1
        fi
        echo 'Previous application and original database restored as active installation.' >&2
    fi
    # Never delete original data, candidate, or databases automatically.
    echo "Private upgrade workspace retained: $work" >&2
    exit "$rc"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
# Freeze untrusted staging inputs in a root-only directory before verification.
mkdir "$work/input"
cp -- "$archive" "$work/input/release.zip"
cp -- "$manifest" "$work/input/manifest.json"
cp -- "$signature" "$work/input/manifest.sig"
cp -- "$key" "$work/input/public.pem"
cp -- "$root/bin/exchange-directories.py" "$work/exchange.py"
current=$(tr -d '\r\n' < "$root/VERSION")
version=$("$php" "$root/bin/verify-upgrade.php" "$work/input/release.zip" "$work/input/manifest.json" "$work/input/manifest.sig" "$work/input/public.pem" "$current")
mkdir "$candidate"
unzip -q "$work/input/release.zip" -d "$candidate"
chown -R root:root "$candidate"
find "$candidate" -type d -exec chmod 755 {} +
find "$candidate" -type f -exec chmod 644 {} +
# The source remains offline and unchanged. Preserve configuration and private state.
for path in data storage; do
    [[ -d "$root/$path" && ! -L "$root/$path" ]]
    # Reject non-regular special files or symlinks rather than copying references outside the installation.
    if find "$root/$path" ! -type f ! -type d -print -quit | grep -q .; then echo "Unsupported special file in $path" >&2; exit 1; fi
done
runuser -u "$service_user" -- "$php" "$root/artisan" polyversal:clone-upgrade-db "$db"
cp -a "$root/data/." "$candidate/data/"
cp -a "$root/storage/." "$candidate/storage/"
if [[ -f "$root/.env" ]]; then [[ ! -L "$root/.env" ]]; install -m 600 -o "$service_user" -g "$service_group" "$root/.env" "$candidate/.env"; fi
chown -R "$service_user:$service_group" "$candidate/data" "$candidate/storage" "$candidate/bootstrap/cache"
chmod 700 "$candidate/data" "$candidate/storage" "$candidate/bootstrap/cache"
# Avoid stale application/container caches and sessions across the upgrade.
find "$candidate/bootstrap/cache" -maxdepth 1 -type f ! -name .gitignore -delete
find "$candidate/storage/framework/views" -type f -delete
# Use a fresh Redis namespace for the upgraded copy. Operator must drain outstanding jobs first.
envfile="$candidate/data/.env"
[[ ! -f "$candidate/.env" ]] || envfile="$candidate/.env"
sed -i '/^REDIS_PREFIX=/d' "$envfile"
printf '\nREDIS_PREFIX=pv_upgrade_%s_\n' "$(openssl rand -hex 12)" >> "$envfile"
chown "$service_user:$service_group" "$envfile"
chmod 600 "$envfile"
# Obtain the configured site origin without exposing credentials.
origin=$(runuser -u "$service_user" -- "$php" "$root/artisan" polyversal:upgrade-origin)
runuser -u "$service_user" -- "$php" "$candidate/artisan" polyversal:rebind-restored --database="$db" --url="$origin"
runuser -u "$service_user" -- "$php" "$candidate/artisan" migrate --force
runuser -u "$service_user" -- "$php" "$candidate/artisan" polyversal:upgrade-health "$version" "$db"
# Both roots are offline. An atomic exchange keeps the original directory intact.
cd "$parent"
python3 "$work/exchange.py" "$root" "$candidate"
swapped=1
runuser -u "$service_user" -- "$php" "$root/artisan" polyversal:upgrade-health "$version" "$db"
done_ok=1
echo "Upgrade activated offline: $version. Previous root retained at $candidate."
echo 'Keep traffic stopped until external health checks are accepted. Resume with artisan up, restart PHP-FPM and workers.'
