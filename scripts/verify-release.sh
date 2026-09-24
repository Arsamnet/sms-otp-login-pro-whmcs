#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
MOD="$ROOT/modules/addons/otp_login_pro"

find "$MOD" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
php "$MOD/tests/smoke.php"
php "$MOD/tests/security_1_2_smoke.php"
node --check "$MOD/assets/js/admin.js"
node --check "$MOD/assets/js/login.js"
node --check "$MOD/assets/js/profile-completion.js"
python3 -m json.tool "$MOD/whmcs.json" >/dev/null

grep -q "const VERSION = '1.2.0'" "$MOD/lib/Support/Product.php"
grep -q "main/updates/stable.json" "$MOD/lib/Support/Product.php"
grep -q "support@arsamnet.com" "$MOD/lib/Support/Product.php"
if grep -R "fonts.googleapis.com\|fonts.gstatic.com" "$MOD/assets"; then echo "Unexpected Google Fonts dependency found" >&2; exit 1; fi
if grep -E "Vazirmatn|Vazir" "$MOD/assets/css/login.css" "$MOD/assets/css/client.css"; then echo "Client area must inherit the active WHMCS theme font" >&2; exit 1; fi
if ! grep -q "cdn.jsdelivr.net/gh/rastikerdar/vazirmatn@v33.003/Vazirmatn-font-face.css" "$MOD/lib/Support/Product.php"; then echo "Admin Vazirmatn stylesheet is not configured" >&2; exit 1; fi
if find "$MOD" -type f -name '*.svg' | grep -q .; then echo "Bundled SVG icon dependency found" >&2; exit 1; fi
if grep -R "assets/icons\|mask:url" "$MOD" --exclude='smoke.php' --exclude='release_1_1_smoke.php'; then echo "Legacy SVG icon reference found" >&2; exit 1; fi
if [ -d "$MOD/templates" ]; then echo "Unused templates directory present" >&2; exit 1; fi

if grep -RInE '(^|[^[:alnum:]_])(eval|exec|shell_exec|system|passthru|proc_open|popen|unserialize|extract)[[:space:]]*\(' "$MOD" --include='*.php'; then echo "Dangerous PHP primitive found" >&2; exit 1; fi
if grep -RInE 'localStorage|sessionStorage|document\.cookie|innerHTML|outerHTML|insertAdjacentHTML|document\.write|eval\(' "$MOD/assets/js"; then echo "Unsafe browser storage or DOM sink found" >&2; exit 1; fi

echo "Release verification passed."
