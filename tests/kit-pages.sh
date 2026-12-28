#!/bin/bash
# Prints the release kit's screens, the Works list with its Release buttons and the guide's "Release it" step as whole pages, from the
# real code with made-up works. Run: tests/kit-pages.sh <folder>
set -euo pipefail
OUT=$(mkdir -p "$1" && cd "$1" && pwd)
cd "$(dirname "$0")/.."
SP_KIT_PAGES="$OUT" php tests/versions.php > "$OUT/log" || { tail -5 "$OUT/log"; exit 1; }
for p in ready missing choose guide; do
  SP_BODY="$OUT/$p.body" php tests/works-pager.php "?sp_page=$([ $p = guide ] && echo guide || echo release)" > "$OUT/$p.html"
done
php tests/works-pager.php '?sp_pg=1' > "$OUT/works.html"
rm "$OUT"/{ready,missing,choose,guide}.body
