# Changelog

All notable changes to this project are documented here. The project follows Semantic Versioning.

## [Unreleased]

### Added
- Official Faraz SMS provider with pattern OTP (`POST /ws/v1/sms/pattern`) and simple SMS (`POST /ws/v1/sms/simple`) against `https://api.farazsms.com`, including account credit and delivery-status lookup. Website: `https://farazsms.com`. Documentation: `https://docs.farazsms.com`.

## [1.3.0] - 2026-09-25

### Security
- OTP-bearing Kavenegar and Generic provider sends now use HTTPS POST bodies; Generic GET delivery is rejected and API keys are forbidden in configurable endpoint URLs.
- Generic providers must return a configured message identifier before an HTTP 2xx response is accepted as a successful send.
- WHMCS SSO handoff now requires an exact same-origin HTTPS redirect, and the direct module fallback uses an internal relative redirect.
- Security audit and SMS archive write failures are fail-safe and no longer interrupt OTP delivery or authentication finalization.
- Added global hourly/daily caps for verified-mobile auto-registration to limit distributed account-creation abuse.
- Expanded SSRF defenses for special/transition IPv6 ranges and blocked authority/framing header overrides in provider requests.
- Tightened updater URL authority validation, HTTPS-only cURL protocols, duplicate/special ZIP entry rejection, and post-extraction link/path validation.
- Corrected addon-permission map handling so an explicitly false WHMCS module permission cannot be treated as access.
- Kept the browser OTP input length synchronized with the configured secure 6–8 digit server-side OTP length.

### Tests
- Added behavioral security checks for provider fail-closed responses, POST-only OTP transport, log redaction, HTTPS redirect policy, and IPv6 SSRF edge cases.

## [1.1.1] - 2026-09-24

### Fixed
- Fixed WHMCS SMTP detection by recognizing the built-in `SmtpMail` provider stored in `MailConfig`.
- Support mail now uses the selected WHMCS Mail Provider directly with its active configuration while keeping the message body free of WHMCS template/global header-footer wrappers.

### Changed
- Support emails use the authenticated WHMCS system sender as From and the submitting administrator's email as Reply-To when available.
- Activity history displays the WHMCS client name instead of the numeric client ID and supports client-name search.
- Passive update availability checks are cached and surfaced both in the WHMCS administrator home widget and at the top of addon administration pages.
- Added a direct Changelog link to the Help/About section.

## [1.1.0] - 2026-09-24

### Added
- Stable-channel self-update from the hard-coded public Arsam Net repository manifest, including runtime compatibility checks, SHA-256 verification, strict package path validation, ZIP traversal/symlink/size protections, and exclusive update locking.
- Automatic pre-update and pre-rollback file snapshots with retention of the five newest rollback points and one-click administrator rollback.
- Independent clear actions for the SMS archive and administrator activity history.
- Protected support-attachment archive outside the addon code directory with authenticated administrator downloads.
- Sanitized Help-page diagnostics and recent WHMCS Module Log context, also attached as technical context to support email.
- Developer support contact information in the final Help section.

### Changed
- Support email is now addressed only to `support@arsamnet.com`; administrator email is not displayed, used as Reply-To, or added as a recipient.
- Support transport is explicitly selectable between the SMTP provider configured in WHMCS and WHMCS PHP Mail.
- Recent support requests use taller table headers and button-style downloadable attachments with Font Awesome icons.
- Diagnostics and Module Log are presented as two consistent cards without duplicated content.
- Section/card spacing is standardized across the administrator UI and repeated explanatory content is reduced.
- Date/time values use isolated LTR presentation with date before time and inherit the normal UI font instead of monospace-style spacing.

### Security
- Update source, manifest host/path, package host/path, manifest schema/channel, archive contents, package checksum, and embedded package version are verified before installation.
- Update and rollback operations are serialized with an exclusive filesystem lock and restore the previous directory if a swap fails.
- Shared updater backups and support attachments are stored under a protected non-addon data directory with direct web access denied.

## [1.0.2] - 2026-09-24

### Changed
- Replaced addon SVG and character-based UI icons with Font Awesome icons supplied by the active WHMCS theme.
- Replaced the mobile account trigger graphic with the Font Awesome three-line bars icon.
- Removed obsolete bundled SVG icon assets from the release package.

### Fixed
- Corrected the administrator header badge version display for the current release.

## [1.0.1] - 2026-09-24

### Fixed
- Load Vazirmatn explicitly in the WHMCS administrator addon UI and admin dashboard widget so Persian administration text renders with the intended font.
- Remove addon font and OpenType typography overrides from the client area; OTP/login controls now inherit the active WHMCS theme font, including form controls and buttons.
- Bump the asset cache key so existing installations receive the corrected typography CSS immediately after upgrade.

## [1.0.0] - 2026-09-24

### Added
- Unified responsive WHMCS login with mobile SMS OTP and native email/password tabs.
- Mobile-only OTP identity flow with Iranian mobile normalization and duplicate-client protection.
- Six-digit iOS/Android/PWA OTP AutoFill, paste normalization, resend timer, request locking, retry/backoff, idempotency, and diagnostic error codes.
- Verified-mobile auto-registration after successful OTP verification and profile-completion workflow.
- IPPanel Edge, Kavenegar, and Generic HTTPS providers with extensible provider interfaces.
- Pattern/VerifyLookup and ordinary SMS modes; Kavenegar `token`, `token2`, `token3`, `token10`, and `token20` support.
- SMS archive, per-message delivery status checks, cached provider balance with manual AJAX refresh, search, filters, and pagination.
- Activity history, rate limits, OTP hashing, challenge tokens, and WHMCS SSO handoff.
- WHMCS Module Log diagnostics for provider API calls, authentication, administration, SSO, registration, profile completion, and support-mail operations.
- Safe log redaction/masking for credentials, OTPs, mobile numbers, passwords, and email addresses.
- Persian and English language catalogs; Persian RTL UI and Persian display digits while preserving ASCII-safe data values.
- Administrator support-request form with validated attachments, request references, support history, and active WHMCS Mail Provider delivery to `support@arsamnet.com`.
- Local SVG icon assets, improved dashboard/help/support UI, and responsive layouts for admin and client areas.
- Isolated mobile account-menu trigger for the Arsam Net client header without changing the primary site menu.
- Source/public-release separation, manual release build scripts, verification scripts, development documentation, and GitHub publishing instructions.

### Changed
- Promoted all pre-release functionality to the production baseline version 1.0.0.
- Reworked Help & About into task-oriented guidance plus a full-width ticket-style support workflow.
- Replaced placeholder dashboard/refresh graphics with self-contained local SVG icons.
- Removed external Google Fonts imports; runtime UI now has no remote font request.
- Standardized non-Persian language fallback to English.
- Reduced client input focus contrast for better visual consistency with the active WHMCS theme.
- Standardized all repository and release documentation to English.
- Removed the obsolete `CHANELOG.md` duplicate and retained `CHANGELOG.md` as the single canonical changelog.
- Removed the unused GitHub Actions workflow. Version 1.0.0 uses a manual source/release workflow with no post-push CI/CD or deployment process.

### Fixed
- Correct WHMCS Mail wrapper usage with `WHMCS\Mail\Message` and runtime send-signature compatibility.
- SSO destination handling, email/password fallback routing, duplicate mobile resolution, Pattern variable handling, and IPPanel delivery reporting issues found during pre-release development.
- New-client profile redirect so completing the profile returns the authenticated client to the dashboard without another OTP challenge.

### Security
- Sensitive diagnostics are scrubbed before Module Log writes.
- OTPs are stored only as hashes and API keys use WHMCS encryption.
- Support attachments enforce count, per-file/total-size, type, and sensitive-file restrictions.
- Provider/API logging failures are fail-safe and never interrupt authentication.
