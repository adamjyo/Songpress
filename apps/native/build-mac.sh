#!/bin/bash
# Builds SongPress.app for Mac (Apple silicon and Intel) with only the Xcode command line tools, signs it ad hoc
# (no Apple Developer account needed) and zips it. Run on a Mac: apps/native/build-mac.sh
# Output: apps/native/build/SongPress.app and apps/native/build/SongPress-mac-<version>.zip
set -euo pipefail
cd "$(dirname "$0")"
VERSION=$(tr -d '[:space:]' < VERSION)
BUILD=${BUILD_NUMBER:-$(date +%Y%m%d%H%M)}
APP=build/SongPress.app
SDK=$(xcrun --sdk macosx --show-sdk-path)
rm -rf build
mkdir -p "$APP/Contents/MacOS" "$APP/Contents/Resources"

for ARCH in arm64 x86_64; do
  xcrun swiftc -O -swift-version 5 -sdk "$SDK" -target "$ARCH-apple-macos12.0" \
    Sources/Shared/*.swift Sources/macOS/*.swift -o "build/SongPress-$ARCH"
done
lipo -create build/SongPress-arm64 build/SongPress-x86_64 -output "$APP/Contents/MacOS/SongPress"
rm build/SongPress-arm64 build/SongPress-x86_64

sed -e "s/__VERSION__/$VERSION/" -e "s/__BUILD__/$BUILD/" Resources/Info.plist > "$APP/Contents/Info.plist"
printf 'APPL????' > "$APP/Contents/PkgInfo"

# The app icon, from the plugin's own 512 px icon
ICONSET=build/AppIcon.iconset
mkdir -p "$ICONSET"
for S in 16 32 128 256 512; do
  sips -z $S $S ../../assets/icon-512.png --out "$ICONSET/icon_${S}x${S}.png" > /dev/null
  D=$((S * 2)); [ $D -le 512 ] && sips -z $D $D ../../assets/icon-512.png --out "$ICONSET/icon_${S}x${S}@2x.png" > /dev/null
done
iconutil -c icns "$ICONSET" -o "$APP/Contents/Resources/AppIcon.icns"
rm -rf "$ICONSET"

# Ad hoc signature: Apple silicon will not run an unsigned app at all.
codesign --force --deep --sign - "$APP"
codesign --verify --verbose "$APP"

ditto -c -k --keepParent "$APP" "build/SongPress-mac-$VERSION.zip"
echo "Built build/SongPress-mac-$VERSION.zip"
