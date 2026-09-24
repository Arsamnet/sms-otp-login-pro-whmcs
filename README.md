# SMS OTP Login Pro for WHMCS

**Version:** 1.2.0  
**Author:** Arsam Net  
**Module ID:** `otp_login_pro`

SMS OTP Login Pro is a production-ready WHMCS addon that adds mobile SMS OTP authentication alongside the native email/password login flow without modifying WHMCS core or active theme files.

## Version 1.2.0 highlights

- Unified mobile OTP and native WHMCS email/password authentication.\n- Security-hardened OTP lifecycle with keyed OTP storage, same-session binding, atomic single-use verification, old-code invalidation on resend, fail-closed account mapping, and multi-dimensional server-side abuse limits.
- IPPanel Edge, Kavenegar, and Generic HTTPS SMS providers.
- Six-digit OTP AutoFill, paste normalization, retry/backoff, request locking, rate limits, and secure verified-mobile registration.
- Searchable/paginated SMS archive and activity history, each with its own explicit clear action.
- Secure stable-channel self-update from the public Arsam Net repository with SHA-256 verification, strict archive validation, pre-update backups, operation locking, and one-click rollback.
- Support requests are sent only to `support@arsamnet.com` using either the SMTP provider configured in WHMCS or WHMCS PHP Mail.
- Support messages include sanitized technical diagnostics and recent addon Module Log context. Administrator email addresses are not displayed in the support UI or added as recipients; the submitting administrator is used as Reply-To when a valid email is available, while the authenticated WHMCS system sender remains the From address for SMTP deliverability.
- Support attachments are validated, sent with the request, archived outside the addon code directory, and downloadable only through an authenticated administrator endpoint.
- Persian/English administration with Vazirmatn in the addon admin UI, while the client area inherits the active WHMCS theme font.
- Font Awesome icons inherited from the WHMCS admin/client theme; no bundled SVG icon set.
- Consistent card spacing, LTR date/time presentation, improved support history, and streamlined Help/Diagnostics UX.
- Cached update-availability notices in the WHMCS administrator home widget and addon page header, plus a direct Changelog link in Help.

## Secure update channel

The updater is intentionally locked to the designated GitHub release repository and stable manifest defined in `Product::UPDATE_MANIFEST_URL`. That repository must have **Public** visibility; private GitHub repositories cannot be consumed by customer WHMCS installations without credentials:

`https://raw.githubusercontent.com/Arsamnet/sms-otp-login-pro-whmcs/main/updates/stable.json`

The updater accepts packages only from the repository's `main/dist/` path. Before a package is installed it verifies HTTPS, the exact approved host/path, the manifest schema/channel, runtime requirements, SHA-256, ZIP size/count limits, archive paths, symlink safety, required runtime files, and the version embedded in `Product.php`.

Before every automatic update or rollback, the currently installed addon files are snapshotted under the protected shared data directory. The five newest snapshots are retained. Database migrations remain additive; rollback restores addon files and never performs destructive schema downgrades.

Version 1.1.0 introduced the updater. Version 1.2.0 keeps the same administrator-controlled update/rollback workflow and adds authentication-focused security hardening.

## Support and diagnostics

Support requests are always addressed only to `support@arsamnet.com`. Administrators can select:

- **WHMCS SMTP** — uses the SMTP Mail Provider configured and tested in WHMCS, including the built-in `SmtpMail` provider.
- **PHP Mail** — uses WHMCS's `PhpMail` provider.

The Help page shows sanitized runtime diagnostics and recent addon Module Log entries. The same technical context is included in support email to reduce back-and-forth during troubleshooting. Secrets, OTPs, credentials, complete mobile numbers, and email addresses are scrubbed by the module logger.

Developer contact: `support@arsamnet.com` — `arsamnet.com`.

## Logging

`ModuleLogger` uses WHMCS `logModuleCall()` for operational diagnostics. Provider operations, authentication, administration, SSO, registration, profile completion, update/rollback, and support-mail events are logged when WHMCS Module Log is enabled. Logging failures are fail-safe and never interrupt authentication.

## Theme integration

The addon does not overwrite WHMCS theme templates. The client login is progressively enhanced through WHMCS hooks and inherits the active client-area font. Administrator addon pages load Vazirmatn for Persian UI and use Font Awesome already available from WHMCS rather than shipping a separate icon bundle.

## Installation

Extract the deployment ZIP inside the WHMCS `modules/addons/` directory so the final path is:

`modules/addons/otp_login_pro/`

Then enable the addon from **System Settings → Addon Modules** and assign administrator access permissions.

## Source and release package

The source repository includes tests, development documentation, release scripts, and the stable updater manifest. The deployment artifact is:

`dist/sms-otp-login-pro-for-whmcs-v1.2.0.zip`

It contains a single top-level `otp_login_pro/` directory and excludes development-only tests, Composer metadata, and source documentation.
\n## Security audit\n\nVersion 1.2.0 was reviewed against the addon-specific threat model and OWASP/WHMCS security guidance. The source repository contains `docs/SECURITY_AUDIT_1.2.0.md` and automated dependency-free security smoke checks. Security controls are server-side; browser timers and disabled buttons are treated as UX only.\n