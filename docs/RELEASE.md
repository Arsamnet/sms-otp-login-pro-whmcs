# Release process

Version 1.0.0 is the baseline release and includes all functionality developed before public versioning.

1. Update `Product::VERSION`, language labels, README, and CHANGELOG only when the semantic version changes.
2. Run `scripts/verify-release.sh`.
3. Run `scripts/build-release.sh`.
4. Install the generated ZIP in a staging WHMCS installation.
5. Verify OTP login, native password login, new-client registration, profile completion, provider calls, delivery status, balance, support mail with attachments, Module Log output, localization, and responsive layouts.
6. Review the contents of `dist/` and verify the SHA-256 checksum.
7. Commit and push the validated source to `main`.
8. Create the release tag manually after staging acceptance.

The repository intentionally has no GitHub Actions CI/CD or automatic deployment workflow for version 1.0.0. Pushing to GitHub does not deploy or mutate the release package.

The public package is a production PHP package, not a binary compiler output. Its ZIP root is `otp_login_pro/`, so it can be extracted directly into the WHMCS `modules/addons/` directory. Tests, source-only agent context, development scripts, PHPUnit configuration, and internal documentation are excluded from the public ZIP.
