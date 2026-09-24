# AGENTS.md — source-development context

This file is source-only and MUST NOT be included in public release ZIPs.

## Product
SMS OTP Login Pro for WHMCS, module id `otp_login_pro`, current release line `1.1.x`.

## Engineering rules
- Preserve WHMCS native password authentication; OTP is an additive authentication path.
- Keep provider integrations behind interfaces.
- Never log OTPs, API keys, full mobile numbers, credentials, or unmasked email addresses.
- Use `ModuleLogger` for operational diagnostics; logging failure must never break authentication.
- Persian UI may localize display digits, but request payloads, OTP values, identifiers, URLs, and persisted numeric values remain ASCII-safe.
- Do not edit WHMCS core or active theme files.
- Keep update source/host/path verification, TLS verification, checksum validation, archive safety checks, and update locking strict.
- Keep database migrations additive/backward-tolerant because file rollback never performs destructive schema downgrades.
- Public releases are built from `scripts/build-release.sh` and exclude tests/source-only docs.
- Add every user-visible change to `CHANGELOG.md` under the appropriate semantic version.
