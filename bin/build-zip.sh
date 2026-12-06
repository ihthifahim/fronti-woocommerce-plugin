#!/usr/bin/env bash
# Builds build/fronti-tracking.zip: the plugin in a fronti-tracking/ folder, as WordPress expects,
# without what .distignore lists. Checks the version in the plugin matches the tag being released.
set -euo pipefail
cd "$(dirname "$0")/.."

version=$(sed -n "s/^ \* Version: *//p" fronti-tracking.php | tr -d '[:space:]')
constant=$(sed -n "s/.*define( 'FRONTI_TRACKING_VERSION', '\([^']*\)' );.*/\1/p" fronti-tracking.php)
stable=$(sed -n "s/^Stable tag: *//p" readme.txt | tr -d '[:space:]')
if [ "$version" != "$constant" ] || [ "$version" != "$stable" ]; then
  echo "Versions don't match: header $version, FRONTI_TRACKING_VERSION $constant, readme Stable tag $stable" >&2
  exit 1
fi
if [ -n "${1:-}" ] && [ "${1#v}" != "$version" ]; then
  echo "Tag $1 doesn't match the plugin's version $version" >&2
  exit 1
fi

rm -rf build && mkdir -p build/fronti-tracking
tar --exclude-from=.distignore --exclude=./build -cf - . | tar -xf - -C build/fronti-tracking
(cd build && zip -qr fronti-tracking.zip fronti-tracking)
echo "Built build/fronti-tracking.zip (version $version)"
