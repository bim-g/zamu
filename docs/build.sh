#!/usr/bin/env bash
# Builds the documentation site into _site/ (or the folder given as $1).
# Needs PHP 8 with pdo_sqlite, and `composer install` to have been run.
#
#   bash docs/build.sh               # build into _site/
#   php -S 127.0.0.1:8000 -t _site   # preview at http://127.0.0.1:8000
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out="${1:-$root/_site}"

rm -rf "$out"
mkdir -p "$out"
cp "$root"/docs/*.html "$root"/docs/*.css "$root"/docs/*.js "$root/docs/favicon.svg" "$out"/

# The live demo: the real dashboard and trace page, with sample traces.
php "$root/docs/demo/build.php" "$out/demo"

grep -q 'Payment gateway timeout' "$out/demo/api.js" || { echo "The demo has no sample traces" >&2; exit 1; }

echo "Site built in $out"
