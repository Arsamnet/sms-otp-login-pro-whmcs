# Graph Report - sms-otp-login-pro-whmcs  (2026-09-25)

## Corpus Check
- 79 files · ~44,258 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 6 file(s) not represented in the graph (top: (none) 3, .css 3)

## Summary
- 615 nodes · 1273 edges · 36 communities (13 shown, 23 thin omitted)
- Extraction: 88% EXTRACTED · 12% INFERRED · 0% AMBIGUOUS · INFERRED: 154 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `a2d259d4`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- Container
- SettingsRepositoryInterface
- AdminController
- PatternVariables
- Security Audit 1.2.0
- UpdateManager.php
- hooks.php
- UpdateManager
- ChallengeRepository
- login.js
- Installer.php
- ModuleLogger
- SmsMessage
- HttpClient
- composer.json
- BalanceResult
- admin.js
- MessageRepository
- UrlSecurity
- BalanceService
- build-release.sh
- verify-release.sh
- Graph-First Codebase Workflow
- WHMCS\Database\Capsule
- DatabaseLock
- Container.php
- AuditRepository
- AuthService
- RateLimiterRepository

## God Nodes (most connected - your core abstractions)
1. `ModuleLogger` - 67 edges
2. `AdminController` - 52 edges
3. `Container` - 41 edges
4. `UpdateManager` - 33 edges
5. `Lang` - 32 edges
6. `Input` - 21 edges
7. `MessageRepository` - 18 edges
8. `Installer` - 18 edges
9. `ChallengeRepository` - 18 edges
10. `AuditRepository` - 17 edges

## Surprising Connections (you probably didn't know these)
- `OTP as Additive Authentication` --semantically_similar_to--> `Hook-Based Progressive Login Enhancement`  [INFERRED] [semantically similar]
  AGENTS.md → docs/DEVELOPMENT.md
- `Keyed and Session-Bound OTP Lifecycle` --semantically_similar_to--> `Atomic Single-Use Challenge Claim`  [INFERRED] [semantically similar]
  SECURITY.md → docs/SECURITY_AUDIT_1.2.0.md
- `Generic HTTPS SSRF and TLS Controls` --semantically_similar_to--> `Generic Provider SSRF Hardening`  [INFERRED] [semantically similar]
  SECURITY.md → docs/SECURITY_AUDIT_1.2.0.md
- `Runtime Update Validation` --semantically_similar_to--> `Updater Safety Model`  [INFERRED] [semantically similar]
  updates/README.md → SECURITY.md
- `Secure Update Invariants` --semantically_similar_to--> `Runtime Update Validation`  [INFERRED] [semantically similar]
  AGENTS.md → updates/README.md

## Import Cycles
- None detected.

## Hyperedges (group relationships)
- **Secure OTP Authentication Controls** — agents_additive_authentication, security_keyed_otp_lifecycle, security_fail_closed_mapping, docs_security_audit_1_2_0_atomic_single_use, docs_security_audit_1_2_0_abuse_controls [INFERRED 0.85]
- **Stable Release Integrity Chain** — readme_secure_update_channel, docs_github_publish_atomic_release_artifacts, docs_release_validation_pipeline, updates_readme_stable_manifest_contract, updates_readme_runtime_update_validation [INFERRED 0.85]

## Communities (36 total, 23 thin omitted)

### Community 0 - "Container"
Cohesion: 0.08
Nodes (12): {closure#10}(), {closure#3}(), OtpLoginProOtpBalanceWidget, AdminBalanceController, AdminMessageController, OtpService, Container, Csrf (+4 more)

### Community 1 - "SettingsRepositoryInterface"
Cohesion: 0.05
Nodes (9): ClientResolver, RegistrationService, SettingsRepositoryInterface, ClientIdentity, SettingsRepository, Crypto, Digits, Phone (+1 more)

### Community 4 - "Security Audit 1.2.0"
Cohesion: 0.06
Nodes (40): OTP as Additive Authentication, Source and Public Release Separation, Secure Update Invariants, SMS OTP Login Pro for WHMCS, Source Development Context, SMS OTP Login Pro Release History, Version 1.1.0 Secure Updater, Version 1.1.1 Support and Update UX (+32 more)

### Community 6 - "hooks.php"
Cohesion: 0.07
Nodes (27): ClientResolver, {closure#1}(), {closure#11}(), {closure#4}(), {closure#5}(), {closure#7}(), {closure#9}(), {closure#1}() (+19 more)

### Community 9 - "login.js"
Cohesion: 0.16
Nodes (22): clearMessage(), codedMessage(), createCard(), createField(), createHeading(), createSubmit(), el(), label() (+14 more)

### Community 10 - "Installer.php"
Cohesion: 0.06
Nodes (8): ClientController, Installer, otp_login_pro_activate(), otp_login_pro_clientarea(), otp_login_pro_config(), otp_login_pro_deactivate(), otp_login_pro_output(), OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\SettingsRepository

### Community 12 - "SmsMessage"
Cohesion: 0.20
Nodes (3): SmsProviderInterface, SmsMessage, SmsResult

### Community 13 - "HttpClient"
Cohesion: 0.11
Nodes (13): HttpClient, GenericHttpProvider, KavenegarProvider, SmsProviderFactory, OtpLoginProSecurityFakeHttpClient, OtpLoginPro\WhmcsOtp\Contracts\BalanceProviderInterface, OtpLoginPro\WhmcsOtp\Contracts\DeliveryStatusProviderInterface, OtpLoginPro\WhmcsOtp\Contracts\SmsProviderInterface (+5 more)

### Community 14 - "composer.json"
Cohesion: 0.13
Nodes (14): authors, autoload-dev, psr-4, description, license, name, OtpLoginPro\\WhmcsOtp\\Tests\\, require (+6 more)

### Community 15 - "BalanceResult"
Cohesion: 0.19
Nodes (3): BalanceProviderInterface, BalanceResult, IpPanelProvider

### Community 16 - "admin.js"
Cohesion: 0.26
Nodes (11): localizeDisplayDigits(), matchesList(), patternRows(), postAjax(), refreshBalance(), refreshConditionalFields(), refreshDelivery(), serializePatternRows() (+3 more)

### Community 17 - "MessageRepository"
Cohesion: 0.09
Nodes (5): DeliveryStatusService, SupportMailer, DeliveryStatusProviderInterface, DeliveryStatusResult, MessageRepository

### Community 31 - "Container.php"
Cohesion: 0.07
Nodes (5): ProfileCompletionService, SupportDiagnostics, SupportStorage, ProfileRepository, SupportRequestRepository

## Knowledge Gaps
- **16 isolated node(s):** `name`, `description`, `type`, `license`, `authors` (+11 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 186 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **23 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `ModuleLogger` connect `ModuleLogger` to `Container`, `AuthService`, `AdminController`, `RateLimiterRepository`, `SettingsRepositoryInterface`, `UpdateManager.php`, `hooks.php`, `UpdateManager`, `AuditRepository`, `ModuleLogger.php`, `Installer.php`, `SmsMessage`, `HttpClient`, `BalanceResult`, `MessageRepository`, `BalanceService`, `Container.php`?**
  _High betweenness centrality (0.213) - this node is a cross-community bridge._
- **Why does `Container` connect `Container` to `AuditRepository`, `SettingsRepositoryInterface`, `AdminController`, `RateLimiterRepository`, `UpdateManager.php`, `hooks.php`, `Installer.php`, `HttpClient`, `MessageRepository`, `BalanceService`, `Container.php`?**
  _High betweenness centrality (0.098) - this node is a cross-community bridge._
- **Why does `UpdateManager` connect `UpdateManager` to `Container`, `UpdateManager.php`, `Container.php`?**
  _High betweenness centrality (0.055) - this node is a cross-community bridge._
- **Are the 29 inferred relationships involving `ModuleLogger` (e.g. with `{closure#1}()` and `{closure#12}()`) actually correct?**
  _`ModuleLogger` has 29 INFERRED edges - model-reasoned connections that need verification._
- **Are the 18 inferred relationships involving `Container` (e.g. with `{closure#1}()` and `{closure#3}()`) actually correct?**
  _`Container` has 18 INFERRED edges - model-reasoned connections that need verification._
- **Are the 20 inferred relationships involving `Lang` (e.g. with `{closure#11}()` and `{closure#3}()`) actually correct?**
  _`Lang` has 20 INFERRED edges - model-reasoned connections that need verification._
- **What connects `name`, `description`, `type` to the rest of the system?**
  _16 weakly-connected nodes found - possible documentation gaps or missing edges._