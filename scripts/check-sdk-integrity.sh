#!/bin/sh
# Compare the recorded Maps SDK hashes with the files on the public CDN.
# Contacts js.arcgis.com.
set -eu
cd "$(dirname "$0")/.."
version=$(sed -n "s/.*const VERSION = '\([^']*\)'.*/\1/p" src/SdkSource.php)
status=0
for file in core.js map-components/index.js esri/themes/light/main.css; do
  copy=$(mktemp)
  curl -fsS --retry 3 --retry-all-errors --connect-timeout 10 "https://js.arcgis.com/$version/$file" -o "$copy"
  hash="sha384-$(openssl dgst -sha384 -binary "$copy" | openssl base64 -A)"
  rm -f "$copy"
  if grep -qF "'$hash'" src/SdkSource.php; then
    echo "ok       $file"
  else
    echo "changed  $file $hash"
    status=1
  fi
done
exit $status
