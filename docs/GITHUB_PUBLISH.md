# Publish v1.0.0 to GitHub

Target repository: `Arsamnet/sms-otp-login-pro-whmcs`

Create an empty repository in the Arsamnet organization first, then from this source directory run:

```bash
git init
git branch -M main
git add .
git commit -m "Release SMS OTP Login Pro for WHMCS v1.0.0"
git remote add origin git@github.com:Arsamnet/sms-otp-login-pro-whmcs.git
git push -u origin main

git tag -a v1.0.0 -m "SMS OTP Login Pro for WHMCS v1.0.0"
git push origin v1.0.0
```

For HTTPS:

```bash
git remote set-url origin https://github.com/Arsamnet/sms-otp-login-pro-whmcs.git
```

Recommended repository settings: private until commercial release review is complete; protect `main`; require pull-request review for subsequent versions; publish the file from `dist/` as the v1.0.0 release asset.
