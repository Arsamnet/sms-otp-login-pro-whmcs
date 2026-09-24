#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
MOD="$ROOT/modules/addons/otp_login_pro"
find "$MOD" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
php "$MOD/tests/smoke.php"
node --check "$MOD/assets/js/admin.js"
node --check "$MOD/assets/js/login.js"
node --check "$MOD/assets/js/profile-completion.js"
python3 -m json.tool "$MOD/whmcs.json" >/dev/null
if grep -R "fonts.googleapis.com\|fonts.gstatic.com" "$MOD/assets"; then echo "Remote font dependency found" >&2; exit 1; fi
if [ -d "$MOD/templates" ]; then echo "Unused templates directory present" >&2; exit 1; fi
echo "Release verification passed."
