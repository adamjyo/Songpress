#!/bin/bash
# Prints the registration files' screens as whole pages, and two filled forms, from the real code with made-up works. Run: tests/reg-pages.sh <folder>
set -euo pipefail
OUT=$(mkdir -p "$1" && cd "$1" && pwd)
cd "$(dirname "$0")/.."
SP_REG_PAGES="$OUT" php tests/versions.php > "$OUT/log" || { tail -60 "$OUT/log"; exit 1; }
for p in mlc soundexchange ascap ascap-song uploads; do
  SP_BODY="$OUT/$p.body" php tests/works-pager.php "?sp_page=uploads" > "$OUT/$p.html"
done
