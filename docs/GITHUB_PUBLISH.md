# GitHub publishing

Repository: `Arsamnet/sms-otp-login-pro-whmcs`

`main` is the canonical source/release branch. For the built-in updater to work without customer GitHub credentials, this repository must be set to **Public** visibility before the stable channel is enabled. Release branches such as `release/1.1.0` retain the exact validated source for a published version.

There is intentionally no GitHub Actions deployment to customer WHMCS installations. Updates are initiated explicitly by authenticated administrators from the addon and are pulled only from the hard-coded stable manifest.

## Release publication

After validation:

```bash
scripts/verify-release.sh
scripts/build-release.sh
unzip -t dist/sms-otp-login-pro-for-whmcs-v1.1.0.zip
sha256sum dist/sms-otp-login-pro-for-whmcs-v1.1.0.zip
```

Commit the source, exact deployment ZIP, checksum file, and `updates/stable.json` together. The stable manifest SHA-256 must exactly match the committed ZIP.

The updater source and package paths are intentionally restricted to this repository. A private repository will make the unauthenticated raw manifest/package URLs unavailable to installed addons. Do not move stable update packages to a different host without a reviewed updater change and new release.
