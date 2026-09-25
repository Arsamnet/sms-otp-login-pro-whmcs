# Release process

1. Update `Product::VERSION`, `Product::ASSET_VERSION`, language labels, README, CHANGELOG, build scripts, and release tests.
2. Run `scripts/verify-release.sh`, including the v1.3.0 release smoke entry point and static forbidden-primitive/DOM-sink scans.
3. Run `scripts/build-release.sh` and validate the generated ZIP with `unzip -t` and SHA-256.
4. Install the ZIP in staging and verify OTP/password login, resend/old-code rejection, expiration, wrong-attempt lockout, concurrent single-use verification, duplicate/Closed mobile fail-closed mapping, cross-session rejection, registration/profile completion, providers, SSRF rejection, delivery status, balance, archive/history clearing, support SMTP/PHP Mail, attachment downloads, diagnostics, updater/rollback UI, localization, and responsive layouts.
5. Commit the validated source and exact ZIP to `main` and create/update the release branch.
6. Only after the package checksum is final, update `updates/stable.json` to that exact version/package/checksum and commit it atomically with the release when possible.
7. Verify the public raw manifest and package paths after push. The updater must report no update when the installed version equals the stable manifest version.
8. Create a release tag manually after staging/public-path acceptance when desired.

The repository intentionally has no automatic deployment to WHMCS installations. Installed addons initiate updates only after an authenticated administrator explicitly clicks the update action.

The public package contains one top-level `otp_login_pro/` directory. Tests, source-only agent context, development scripts, PHPUnit configuration, Composer development metadata, and internal documentation are excluded from the deployment ZIP.

Rollback snapshots are local to each WHMCS installation and live under the protected shared data directory. Database migrations are additive; file rollback does not perform destructive schema downgrade operations.
