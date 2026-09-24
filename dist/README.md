# Release artifacts

Deployment archives are generated manually from the validated source tree.

```bash
scripts/verify-release.sh
scripts/build-release.sh
unzip -t dist/sms-otp-login-pro-for-whmcs-v1.1.0.zip
sha256sum dist/sms-otp-login-pro-for-whmcs-v1.1.0.zip
```

The archive root must be `otp_login_pro/`, allowing direct extraction inside WHMCS `modules/addons/`.

The SHA-256 in `dist/SHA256SUMS.txt` must match `updates/stable.json` before the stable manifest is published.
