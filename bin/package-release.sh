#!/usr/bin/env bash
# Produces an unsigned alpha test package, not an approved install/update release.
set -euo pipefail
cd "$(dirname "$0")/.."
test -f composer.lock && test -f package-lock.json
test -f vendor/autoload.php && test -f public/build/manifest.json
test -f VERSION
version=$(tr -d '\r\n' < VERSION)
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[a-zA-Z0-9.]+)?$ ]]
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT
for path in index.php artisan composer.json composer.lock package.json package-lock.json VERSION README.md .env.example .htaccess app bootstrap config database resources routes public vendor bin deploy docs; do
    cp -a "$path" "$stage/"
done
rm -f "$stage/public/hot"
find "$stage/bootstrap/cache" -type f ! -name '.gitignore' -delete
mkdir -p "$stage/data" "$stage/storage/framework/cache/data" "$stage/storage/framework/sessions" "$stage/storage/framework/views" "$stage/storage/logs"
touch "$stage/data/.gitignore" "$stage/storage/logs/.gitignore"
# Exclude any build-time application data, keys or logs: all such paths are newly created.
out="$PWD/PolyversalMusicCMS-$version-test.zip"
rm -f "$out" "$out.sha256"
(cd "$stage" && zip -q -r "$out" .)
(cd "$(dirname "$out")" && sha256sum "$(basename "$out")") > "$out.sha256"
printf '%s\n' "$out"
