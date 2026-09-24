# Security Audit — SMS OTP Login Pro for WHMCS 1.2.0

Audit date: 2026-09-24
Scope: runtime code at the v1.1.1 baseline plus the complete v1.2.0 security diff.
Method: source-level architecture extraction, abuse-case review, static scans, dependency review, targeted security smoke tests, and a second-pass regression review.

## Architecture and trust boundaries

The native WHMCS email/password form remains owned by WHMCS. The addon adds a separate OTP path through WHMCS hooks and a module AJAX endpoint. The server-side OTP flow is:

`request -> normalize/validate -> resolve mobile -> rate-limit -> generate OTP -> send SMS -> persist keyed challenge -> verify -> atomically claim challenge -> re-resolve mobile ownership -> WHMCS CreateSsoToken -> finalize challenge`.

The browser never selects a WHMCS client ID for OTP authentication. Account mapping is derived again on the server from the verified mobile. The addon does not create a parallel authenticated client session; it hands off to WHMCS SSO.

Primary trust boundaries are: anonymous browser to WHMCS, addon to WHMCS database/session, addon to SMS providers, addon to WHMCS Local API, admin browser to addon admin endpoints, and updater to the hard-coded release repository.

## Threat model

### Anonymous attacker / bot
Targets OTP request, resend, verify, account enumeration, brute force, SMS bombing, malformed inputs, Unicode variants, parameter pollution, and resource exhaustion. Mitigations include strict scalar input parsing, canonical mobile/OTP validation, server-side multi-dimensional rate limiting, generic external errors, timing floor, bounded logs/data, and fail-closed challenge state.

### Legitimate or compromised client browser
Targets challenge replay, cross-session challenge use, redirect manipulation, and account mapping manipulation. Challenges are bound to a server session hash, are single-use, and cannot carry a browser-supplied client selection.

### Limited/malicious administrator
Targets provider SSRF, arbitrary update/download paths, CSRF, support-file access, secret disclosure, and unsafe configuration. Admin actions require WHMCS authentication, addon permission, POST for state changes, module CSRF, strict validation, and safe fixed update hosts/paths.

### Compromised SMS provider
May return malformed, misleading, oversized, or malicious response data. Provider responses are bounded, schema-checked where a provider contract exists, fail closed for required message identifiers, and sanitized before logging/display.

### Concurrent attacker
Targets duplicate OTP issuance and concurrent verification/replay. Identity operations use MySQL/MariaDB advisory locks and verification additionally uses a conditional `pending -> verifying -> verified` transition.

## Findings and remediation

### Critical
No Critical vulnerability was confirmed in the reviewed v1.1.1 codebase.

### High — fixed
1. Old OTP remained usable after a successful resend. Root cause: multiple pending challenges for one mobile could coexist. Fix: successful new issuance supersedes all live prior challenges while holding the identity lock.
2. Concurrent verify/replay race. Root cause: verification read state before an unconditional final state update. Fix: conditional atomic claim to `verifying`, session binding, and conditional finalization; only one request can own a challenge.
3. Ambiguous/Closed-account mapping could make an unsafe account decision or appear unregistered. Root cause: candidate filtering/status priority happened before a full unique-client decision. Fix: resolve all candidates, deduplicate by client primary key, fail closed for more than one client, and block Closed accounts. Mobile ownership is resolved again immediately before SSO/registration.

### Medium — fixed/hardened
- Non-atomic and incomplete rate limits: replaced with atomic buckets for IP, mobile identity, session, client, resend, verify and global request/send dimensions.
- Low-entropy OTP database exposure: new OTP records use per-install keyed HMAC; pre-1.2 pending challenges are invalidated on upgrade rather than retaining a weaker verification path.
- Generic HTTPS SSRF: HTTPS endpoints now require public routable DNS/IPs, reject local/private/reserved destinations, disable redirects, and pin the validated DNS result with cURL resolve.
- Unicode/parameter pollution: Persian/Arabic digits are intentionally normalized; invisible/control/unknown characters and array injection are rejected rather than stripped/coerced.
- Authentication caching: login/OTP/admin-sensitive responses use private no-store/no-cache headers and no-referrer where applicable.
- Support attachment download CSRF/token leakage: changed to authenticated POST plus CSRF; tokens are not placed in query strings. Archived files use random `.bin` storage names and download as `application/octet-stream`.
- SSO destination hardening: only the known profile-completion destination is accepted and the returned WHMCS redirect must be same-origin with SystemURL.
- Debug/log exposure: secret-key matching, exact-secret replacement, PII masking, control-character cleanup and second-pass support-diagnostic redaction were strengthened.
- Provider malformed-response handling: dedicated providers require documented success plus a message identifier; a configured Generic response ID path must resolve before send is considered successful.
- Weak random fallbacks were removed from support/update identifiers.

### Low / hardening
- Direct-access guards added to runtime library PHP files.
- Daily cleanup added for expired challenges, stale rate buckets and bounded audit history.
- Security/performance indexes are added idempotently by indexed column; challenge expiry is indexed.
- Admin settings are clamped to secure OTP/retry/cooldown ranges without resetting stricter existing settings.
- Registration/profile mobile fingerprints use the per-install HMAC key rather than plain SHA-256 for new records.

## Security regression checks

Automated dependency-free security smoke tests cover strict Persian/Arabic/ASCII digit normalization, invisible Unicode rejection, array injection, CSRF validation, private-IP rejection, old-OTP invalidation, atomic claim/single-use state, session binding, duplicate/Closed account fail-closed behavior, ownership re-resolution, multi-dimensional rate-limit presence, no-store behavior, redirect allowlisting/same-origin checks, TLS/no-redirect/DNS pinning, POST-only protected downloads, cleanup hooks, dangerous PHP primitive scans, and browser storage/DOM-sink scans.

Dynamic staging scenarios still required against a real WHMCS/MySQL installation before production rollout:
1. Send OTP, resend, prove the first code is rejected and the new code succeeds.
2. Fire multiple concurrent verify requests for one correct OTP; exactly one may advance the challenge.
3. Exhaust wrong attempts and confirm the challenge is no longer usable.
4. Confirm expiry is enforced server-side after TTL.
5. Bind the same mobile to two clients and confirm no account is selected.
6. Test a Closed client and confirm no OTP login or auto-registration can authenticate it.
7. Attempt verify from a different pre-auth session and confirm rejection.
8. Attempt Generic provider URLs for loopback, RFC1918, link-local/cloud metadata and DNS rebinding; all must be rejected.
9. Stub a WHMCS SSO response to an external origin and confirm it is rejected.
10. Confirm native WHMCS email/password login remains unchanged.

## Dependency review

Runtime PHP has no third-party Composer dependency and login JavaScript is framework-free/local. No remote JavaScript is loaded on the authentication path. The admin-only Vazirmatn stylesheet remains a remote jsDelivr dependency by product-design requirement; it is not required for OTP authentication and is loaded with `referrerpolicy=no-referrer`.

## Remaining risks

- WHMCS core/session-cookie policy, PHP configuration, database/TLS configuration, reverse proxies/CDNs, web-server rules and SMS-provider security remain external controls.
- The stable updater currently trusts HTTPS plus a SHA-256 value delivered by the same GitHub repository. A compromise of the release repository could replace both package and checksum; detached offline signing would further improve supply-chain assurance.
- The configured GitHub update repository must be publicly readable for tokenless customer updates. If it remains private, the updater will fail closed/unavailable rather than bypassing verification.
- Support storage includes Apache/IIS deny files and random inert filenames; Nginx deployments should also deny direct access to `modules/addons/.otp_login_pro-data/` at the server layer.
- Response-time equalization reduces simple account-enumeration timing signals but cannot guarantee constant network timing across external SMS-provider calls.

No claim of absolute or “unhackable” security is made. The goal of 1.2.0 is layered risk reduction, fail-closed authentication decisions, server-side enforcement and minimized exposure while preserving the native WHMCS authentication path.