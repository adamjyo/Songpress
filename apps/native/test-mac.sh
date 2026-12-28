#!/bin/bash
# Tries the app itself on a Mac: builds it with Tests/main.swift in place of its own start, opens a pretend site and
# checks that new tabs, files, unsaved-work questions, Find and quitting work as in a browser. Run: apps/native/test-mac.sh
# With KIT_PAGES=<the folder tests/kit-pages.sh wrote to> it also makes a release kit on the real page; KIT_SHOTS=<folder> keeps pictures.
set -uo pipefail
cd "$(dirname "$0")"
OUT=$(mktemp -d)
APP="$OUT/SongPressTest.app"
PORT=${PORT:-8765}
mkdir -p "$APP/Contents/MacOS"
xcrun swiftc -swift-version 5 -target "$(uname -m)-apple-macos12.0" Sources/Shared/*.swift \
  $(ls Sources/macOS/*.swift | grep -v '/main.swift$') Tests/main.swift -o "$APP/Contents/MacOS/SongPress" || exit 1
# its own bundle id, so a real SongPress on this Mac is left alone; version 99 so it is never offered an update;
# plain http allowed for the app's own requests, because the pretend site has no certificate
sed -e 's/__VERSION__/99.0.0/' -e 's/__BUILD__/1/' -e 's/com.adamjyo.songpress/com.adamjyo.songpress.test/' -e 's/NSAllowsArbitraryLoadsInWebContent/NSAllowsArbitraryLoads/' Resources/Info.plist > "$APP/Contents/Info.plist"
codesign --force --sign - "$APP"
python3 Tests/server.py "$PORT" "$OUT/received" "${KIT_PAGES:-}" &
SERVER=$!
trap 'kill $SERVER 2>/dev/null; rm -rf "$OUT"' EXIT
sleep 1
"$APP/Contents/MacOS/SongPress" "$PORT" 2>"$OUT/err" | tee "$OUT/out"
BAD=0
grep -q '^all passed' "$OUT/out" || { echo "FAIL  the run did not reach its end with everything passed"; BAD=1; }
sleep 1
if grep -q 'saved-on-quit' "$OUT/received" 2>/dev/null; then echo "ok    work a page saves as it closes reaches the site on quitting"
else echo "FAIL  work a page saves as it closes reaches the site on quitting"; BAD=1; fi
[ $BAD = 0 ] || { echo "--- messages:"; tail -30 "$OUT/err"; }
exit $BAD
