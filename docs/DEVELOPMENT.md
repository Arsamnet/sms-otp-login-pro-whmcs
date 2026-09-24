# Development

Runtime module: `modules/addons/otp_login_pro/`.

## Local checks

```bash
find modules/addons/otp_login_pro -name '*.php' -print0 | xargs -0 -n1 php -l
php modules/addons/otp_login_pro/tests/smoke.php
php modules/addons/otp_login_pro/tests/security_1_2_smoke.php
node --check modules/addons/otp_login_pro/assets/js/admin.js
node --check modules/addons/otp_login_pro/assets/js/login.js
node --check modules/addons/otp_login_pro/assets/js/profile-completion.js
scripts/verify-release.sh
```

The addon does not render a standalone Smarty login template. Client login is implemented through WHMCS hooks and progressive enhancement of the active theme.

Administrator/client icons use Font Awesome already supplied by WHMCS; the addon ships no SVG icon bundle. Administrator Persian typography loads the configured Vazirmatn stylesheet, while client-area controls inherit the active WHMCS theme font.

## Update development rules

The stable update manifest is `updates/stable.json`. Runtime code hard-codes its public raw GitHub URL and rejects alternative hosts or paths. Never weaken TLS verification, checksum validation, archive path/symlink checks, or the update operation lock.

Update packages remain deployment ZIPs rooted at `otp_login_pro/`. Schema changes must remain backward-tolerant/additive because rollback restores files only and deliberately avoids destructive database downgrades.

Shared runtime data is stored outside the addon code under `modules/addons/.otp_login_pro-data/`; updater swaps must never delete this directory.
\n## Security development rules\n\nAuthentication changes must preserve fail-closed server-side ownership mapping, atomic single-use challenge state, same-session challenge binding, CSRF checks, strict scalar input validation and multi-dimensional rate limiting. Never weaken TLS verification, URL/public-IP validation, log redaction or update archive validation to resolve compatibility issues.\n