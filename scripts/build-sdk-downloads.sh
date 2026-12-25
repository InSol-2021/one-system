#!/bin/sh
#
# Packs every client SDK in packages/ into public/downloads, where the
# documentation links to. The image build runs this, so the downloads always
# match the source. Without Docker, run it on every deployment.

set -eu
cd "$(dirname "$0")/.."
mkdir -p public/downloads

cd packages
for sdk in *-cas-client*/; do
    sdk=${sdk%/}
    archive="../public/downloads/$sdk.zip"
    rm -f "$archive"
    # Source only: nothing that was installed or built, no hidden files.
    zip -qr "$archive" "$sdk" -x \
        '*/node_modules/*' '*/vendor/*' '*/dist/*' '*/build/*' '*/target/*' \
        '*/bin/*' '*/obj/*' '*/__pycache__/*' '*.egg-info/*' \
        '*/composer.lock' '*/package-lock.json' '*/.*'
done
