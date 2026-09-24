# Stable update channel

`stable.json` is the machine-readable manifest consumed by installed copies of SMS OTP Login Pro for WHMCS.

The GitHub repository hosting this manifest **must be public** because installed WHMCS instances fetch it without GitHub credentials. Runtime code intentionally hard-codes:

`https://raw.githubusercontent.com/Arsamnet/sms-otp-login-pro-whmcs/main/updates/stable.json`

Release packages referenced by the manifest must live under:

`https://raw.githubusercontent.com/Arsamnet/sms-otp-login-pro-whmcs/main/dist/`

## Publishing rule

1. Build and fully validate the deployment ZIP.
2. Calculate its SHA-256.
3. Commit the exact ZIP to `dist/`.
4. Set `stable.json` to the same version, exact package URL, and exact SHA-256.
5. Never point the manifest to a package that has not completed staging validation.

The runtime updater validates HTTPS, approved GitHub host/path, manifest schema/channel, semantic version, runtime requirements, package size, SHA-256, archive entry count/uncompressed size, traversal paths, symlinks, required runtime files, and the package's embedded `Product::VERSION` before swapping files.
