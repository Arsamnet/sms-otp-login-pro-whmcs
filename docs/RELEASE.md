# Release process

1. Update `Product::VERSION`, language labels, README and CHANGELOG.
2. Run `scripts/verify-release.sh`.
3. Run `scripts/build-release.sh`.
4. Install the generated ZIP in staging and verify login, provider calls, delivery status, balance, support mail, localization, and responsive layouts.
5. Tag the source repository only after staging acceptance.

The public package is a production PHP package, not a binary compiler output. Tests, source-only agent context, development scripts, and PHPUnit configuration are excluded from the public ZIP.
