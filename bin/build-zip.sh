#!/usr/bin/env bash
# Builds an installable WordPress plugin archive: build/steam-calendar-<version>.zip
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(sed -n 's/^ \* Version: *//p' steam-calendar.php | head -1)
rm -rf build && mkdir -p build/steam-calendar
cp -r steam-calendar.php uninstall.php readme.txt includes assets languages build/steam-calendar/
(cd build && zip -qr "steam-calendar-${version}.zip" steam-calendar)
echo "build/steam-calendar-${version}.zip"
