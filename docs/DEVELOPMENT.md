# Development

Runtime module: `modules/addons/otp_login_pro/`.

## Local checks

```bash
find modules/addons/otp_login_pro -name '*.php' -print0 | xargs -0 -n1 php -l
php modules/addons/otp_login_pro/tests/smoke.php
node --check modules/addons/otp_login_pro/assets/js/admin.js
node --check modules/addons/otp_login_pro/assets/js/login.js
node --check modules/addons/otp_login_pro/assets/js/profile-completion.js
```

`templates/` was removed in 1.0.0 because the addon does not render a standalone Smarty login template. The unified login uses WHMCS hooks and progressive enhancement of the active theme's native login form, so keeping an unused template directory implied a false runtime dependency.

The UI contains no remote icon dependency; runtime icons are local SVG assets. Font CSS is local/system-first and performs no remote font request.
