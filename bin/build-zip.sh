#!/usr/bin/env bash
# Builds the release: only what WordPress runs (the plugin files, the built
# assets and Composer's autoloader) plus readme.txt, and its zip. Anything not
# listed here stays out. Run `pnpm build` first.
#
# Usage: bin/build-zip.sh [output dir]   (default: dist)
# Writes <output dir>/clavis/ and <output dir>/clavis.zip.

set -euo pipefail

cd "$(dirname "$0")/.."

files=( clavis.php uninstall.php readme.txt composer.json includes build )
out="${1:-dist}"
plugin="$out/clavis"

if [ ! -f build/admin.js ]; then
	echo "build/ is missing: run pnpm build first." >&2
	exit 1
fi

rm -rf "$plugin" "$out/clavis.zip"
mkdir -p "$plugin"
cp -R "${files[@]}" composer.lock "$plugin/"

find "$plugin" -name .DS_Store -delete

composer install --working-dir="$plugin" --no-dev --optimize-autoloader \
	--no-scripts --no-interaction --no-progress --quiet
rm "$plugin/composer.lock"
(cd "$out" && zip -qr clavis.zip clavis)

echo "$out/clavis.zip"
