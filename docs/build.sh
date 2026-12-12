#!/usr/bin/env bash
# Builds the website into _site/ (or the folder given as $1):
#   - the documentation pages, from docs/*.md, with VitePress
#   - the landing page and its files, from docs/public/
#   - the live demo, from docs/demo/
# Needs PHP 8 with pdo_sqlite and `composer install`, and Node.js 20 or newer.
#
#   bash docs/build.sh                      # build into _site/
#   php -S 127.0.0.1:8000 -t _site          # preview: the site lives under /zamu/,
#                                           # so build with DOCS_BASE=/ to preview at the root
#   npm run docs:dev                        # edit the documentation with live reload
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out="${1:-$root/_site}"

cd "$root"
[ -d node_modules/vitepress ] || npm ci --no-audit --no-fund
npx vitepress build docs

rm -rf "$out"
mkdir -p "$out"
cp -R docs/.vitepress/dist/. "$out"/

# The live demo: the real dashboard and trace page, with sample traces.
php "$root/docs/demo/build.php" "$out/demo"

grep -q 'Payment gateway timeout' "$out/demo/api.js" || { echo "The demo has no sample traces" >&2; exit 1; }
[ -f "$out/setup.html" ] || { echo "The documentation pages were not built" >&2; exit 1; }

echo "Site built in $out"
