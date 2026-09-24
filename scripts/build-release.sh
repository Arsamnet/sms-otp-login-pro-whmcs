#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VERSION="1.0.0"
NAME="sms-otp-login-pro-for-whmcs-v${VERSION}"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/$NAME/modules/addons" "$ROOT/dist"
rsync -a --exclude tests --exclude phpunit.xml.dist --exclude composer.json "$ROOT/modules/addons/otp_login_pro/" "$STAGE/$NAME/modules/addons/otp_login_pro/"
cp "$ROOT/README.md" "$ROOT/CHANGELOG.md" "$STAGE/$NAME/"
(cd "$STAGE" && zip -qr "$ROOT/dist/$NAME.zip" "$NAME")
unzip -t "$ROOT/dist/$NAME.zip" >/dev/null
echo "$ROOT/dist/$NAME.zip"
