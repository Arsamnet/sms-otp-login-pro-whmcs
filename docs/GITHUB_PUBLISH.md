# GitHub publishing for v1.0.0

Repository: `Arsamnet/sms-otp-login-pro-whmcs`

Version 1.0.0 is the baseline production version. The repository uses `main` as the canonical branch. The `release/1.0.0` branch may be retained as a frozen reference for this baseline release.

There is intentionally no GitHub Actions CI/CD or post-push deployment workflow for version 1.0.0. Source changes are reviewed and pushed manually. Release verification and packaging are also performed manually.

## Initial local setup

```bash
git clone git@github.com:Arsamnet/sms-otp-login-pro-whmcs.git
cd sms-otp-login-pro-whmcs
git checkout main
```

For HTTPS:

```bash
git remote set-url origin https://github.com/Arsamnet/sms-otp-login-pro-whmcs.git
```

## Publishing baseline version 1.0.0

After validating the source and release ZIP:

```bash
git checkout main
git pull origin main
git tag -a v1.0.0 -m "SMS OTP Login Pro for WHMCS v1.0.0"
git push origin v1.0.0
```

The distributable file is:

`dist/sms-otp-login-pro-for-whmcs-v1.0.0.zip`

Recommended repository settings: keep the repository private until commercial release review is complete, protect `main`, and require pull-request review for versions after 1.0.0.
