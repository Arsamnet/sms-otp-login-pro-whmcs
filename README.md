# SMS OTP Login Pro for WHMCS

**Version:** 1.0.0  
**Author:** Arsam Net  
**Module ID:** `otp_login_pro`

SMS OTP Login Pro is a production-ready WHMCS addon that adds mobile SMS OTP authentication alongside the native email/password login flow without modifying WHMCS core or active theme files.

## Version 1.0.0 features

- Unified responsive login page with SMS OTP and native WHMCS email/password authentication.
- Mobile-number-only OTP flow with Iranian mobile normalization and duplicate-client protection.
- Six-digit OTP AutoFill support for iOS Safari, Android Chrome, and PWA environments.
- Paste normalization, resend timer, request locking, retry with backoff, idempotency, and diagnostic error codes.
- Secure auto-registration only after successful mobile ownership verification.
- New-client profile completion flow with authenticated redirect back to the WHMCS dashboard.
- IPPanel Edge, Kavenegar, and Generic HTTPS SMS providers.
- Pattern/VerifyLookup and ordinary SMS modes.
- Kavenegar `token`, `token2`, `token3`, `token10`, and `token20` support.
- SMS archive, per-message delivery checks, cached provider balance, manual refresh, filtering, search, and pagination.
- Activity history, rate limiting, OTP hashing, challenge tokens, and WHMCS SSO handoff.
- WHMCS Module Log diagnostics for provider API calls, authentication, administration, registration, SSO, profile completion, and support-mail operations.
- Sensitive log redaction for OTP values, API credentials, full mobile numbers, passwords, and email addresses.
- Persian and English language catalogs. Persian is used only when WHMCS is running in Persian; all other languages fall back to English.
- Full RTL administration and client UI in Persian, including Persian display digits while preserving ASCII-safe data values.
- Administrator support-request interface with validated file attachments and delivery through the active WHMCS Mail Provider to `support@arsamnet.com`.
- Local SVG icon assets and responsive admin/client layouts with no remote icon dependency.

## Logging

`ModuleLogger` uses WHMCS `logModuleCall()` for operational diagnostics. When Module Log is enabled in WHMCS, provider operations such as `send`, `balance`, and `delivery_status`, as well as important authentication, administration, SSO, registration, profile-completion, and support-mail events, are written to the module log.

Sensitive values are masked or removed before logging. A logging failure is fail-safe and must never interrupt the authentication flow.

## Language and display digits

The addon includes dedicated Persian and English language catalogs. Persian UI is enabled only when WHMCS uses Persian. Any non-Persian language uses the English catalog.

Persian UI may display localized Persian digits, but OTP values, mobile numbers submitted to APIs, database identifiers, URLs, request payloads, and persisted numeric values remain ASCII-safe.

## Theme integration

The addon does not overwrite WHMCS theme templates. The unified login is implemented through WHMCS hooks and progressive enhancement of the active theme's native login form.

The obsolete `templates/` directory was removed in 1.0.0 because no standalone Smarty template is required at runtime.

## Support mail

Support requests use `WHMCS\Mail\Message` and the active WHMCS Mail Provider. Validated attachments are added directly to the message, and runtime compatibility handling is used for supported WHMCS mail wrapper signatures.

Support-mail success/failure information is recorded in the WHMCS Module Log when module logging is enabled.

## Installation

Copy `modules/addons/otp_login_pro/` into the same path in your WHMCS installation, then enable the addon from **System Settings → Addon Modules** and assign administrator access permissions as required.

## Source and public release

The source repository contains tests, development documentation, and release scripts. The distributable package is stored in:

`dist/sms-otp-login-pro-for-whmcs-v1.0.0.zip`

The public ZIP is deployment-ready and contains a single top-level `otp_login_pro/` directory. It can be extracted directly inside the WHMCS `modules/addons/` directory. Development-only files and repository documentation are excluded from the ZIP.

## Repository workflow

Version 1.0.0 is the baseline release. All functionality developed before public versioning is included in 1.0.0. There is no automatic deployment or CI/CD process after source code is pushed to GitHub. Release validation and packaging are performed manually with the repository scripts.

## Font packaging note

The runtime does not request fonts from external CDNs. It uses locally available `Vazirmatn`/`Vazir` or the active WHMCS theme/system fallback fonts. Licensed local Vazirmatn files may be bundled under `assets/fonts/` during the organization's packaging process when required.
