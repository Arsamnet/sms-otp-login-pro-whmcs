#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VERSION="1.0.0"
NAME="sms-otp-login-pro-for-whmcs-v${VERSION}"
STAGE="$(mktemp -d)"

trap 'rm -rf "$STAGE"' EXIT

mkdir -p "$STAGE/otp_login_pro" "$ROOT/dist"

rsync -a \
  --exclude tests \
  --exclude phpunit.xml.dist \
  --exclude composer.json \
  "$ROOT/modules/addons/otp_login_pro/" \
  "$STAGE/otp_login_pro/"

rm -f "$ROOT/dist/$NAME.zip"

(
  cd "$STAGE"
  zip -qr -9 "$ROOT/dist/$NAME.zip" otp_login_pro
)

unzip -t "$ROOT/dist/$NAME.zip" >/dev/null
sha256sum "$ROOT/dist/$NAME.zip" | sed "s#  .*#  $NAME.zip#" > "$ROOT/dist/SHA256SUMS.txt"

echo "Release archive: $ROOT/dist/$NAME.zip"
echo "Archive root: otp_login_pro/"
cat "$ROOT/dist/SHA256SUMS.txt"
