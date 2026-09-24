# Release artifacts

Version 1.0.0 release packages are generated manually from the validated source tree.

Run:

```bash
scripts/verify-release.sh
scripts/build-release.sh
```

The generated archive must be named:

`sms-otp-login-pro-for-whmcs-v1.0.0.zip`

Its top-level directory must be:

`otp_login_pro/`

This allows the archive to be extracted directly inside the WHMCS `modules/addons/` directory.

Before publishing the archive, always verify it with:

```bash
unzip -t dist/sms-otp-login-pro-for-whmcs-v1.0.0.zip
sha256sum dist/sms-otp-login-pro-for-whmcs-v1.0.0.zip
```

No CI/CD or automatic deployment process is used for version 1.0.0.
