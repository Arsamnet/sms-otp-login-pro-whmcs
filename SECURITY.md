# Security Policy

Do not publish OTPs, API keys, full mobile numbers, passwords, SMTP credentials, session identifiers, CSRF tokens, SSO/access tokens, private keys, or unredacted WHMCS Module Log data in public issues.

For sensitive security reports, use the support workflow bundled with the addon or contact `support@arsamnet.com`.

## Runtime security model

- OTP values are generated with a CSPRNG and new challenges store only a per-install keyed HMAC.
- New challenges are bound to the server-side pre-authentication session, expire server-side, are attempt-limited, become single-use through atomic state transitions, and older challenges are superseded after a successful resend.
- Mobile-to-client mapping is derived server-side and fails closed for duplicate mappings or Closed accounts.
- Authentication/admin state changes are protected server-side; JavaScript timers, hidden fields and disabled controls are UX only.
- Provider and support diagnostics are sanitized before WHMCS Module Log storage and sanitized again before Help/support display.
- Generic HTTPS provider URLs are subject to SSRF controls and TLS verification.
- The updater is hard-coded to the release repository, validates runtime requirements, SHA-256 and ZIP safety, and takes rollback snapshots before swaps.

See `docs/SECURITY_AUDIT_1.2.0.md` for the threat model, findings, test coverage and remaining risks.

No claim of absolute or unhackable security is made.
