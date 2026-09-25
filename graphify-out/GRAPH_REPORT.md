# Graph Report - sms-otp-login-pro-whmcs  (2026-09-25)

## Corpus Check
- 79 files · ~44,258 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 6 file(s) not represented in the graph (top: (none) 3, .css 3)

## Summary
- 587 nodes · 1273 edges · 35 communities (14 shown, 21 thin omitted)
- Extraction: 96% EXTRACTED · 4% INFERRED · 0% AMBIGUOUS · INFERRED: 50 edges (avg confidence: 0.86)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `5d9b72bc`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- Container
- OtpService.php
- AdminController
- Installer
- Security Audit 1.2.0
- SupportDiagnostics
- .count
- UpdateManager
- ChallengeRepository
- login.js
- ModuleLogger
- SmsMessage
- HttpClient
- composer.json
- BalanceResult
- admin.js
- MessageRepository
- SettingsRepositoryInterface
- GenericHttpProvider
- build-release.sh
- verify-release.sh
- Graph-First Codebase Workflow
- Container.php
- WHMCS\Database\Capsule
- ProfileRepository
- AuditRepository
- KavenegarProvider

## God Nodes (most connected - your core abstractions)
1. `ModuleLogger` - 78 edges
2. `AdminController` - 52 edges
3. `Container` - 44 edges
4. `Lang` - 36 edges
5. `UpdateManager` - 33 edges
6. `Input` - 25 edges
7. `Csrf` - 21 edges
8. `ChallengeRepository` - 20 edges
9. `SettingsRepositoryInterface` - 18 edges
10. `SmsMessage` - 18 edges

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

## Communities (35 total, 21 thin omitted)

### Community 0 - "Container"
Cohesion: 0.07
Nodes (17): {closure#1}(), {closure#10}(), {closure#11}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#7}(), {closure#9}() (+9 more)

### Community 1 - "OtpService.php"
Cohesion: 0.07
Nodes (8): {closure#1}(), ClientResolver, OtpService, ClientIdentity, Digits, PatternVariables, Phone, Template

### Community 3 - "Installer"
Cohesion: 0.10
Nodes (9): ClientController, SettingsRepository, Crypto, Installer, otp_login_pro_activate(), otp_login_pro_clientarea(), otp_login_pro_config(), otp_login_pro_deactivate() (+1 more)

### Community 4 - "Security Audit 1.2.0"
Cohesion: 0.06
Nodes (40): OTP as Additive Authentication, Source and Public Release Separation, Secure Update Invariants, SMS OTP Login Pro for WHMCS, Source Development Context, SMS OTP Login Pro Release History, Version 1.1.0 Secure Updater, Version 1.1.1 Support and Update UX (+32 more)

### Community 9 - "login.js"
Cohesion: 0.16
Nodes (22): clearMessage(), codedMessage(), createCard(), createField(), createHeading(), createSubmit(), el(), label() (+14 more)

### Community 11 - "ModuleLogger"
Cohesion: 0.15
Nodes (3): AuthService, ModuleLogger, logModuleCall()

### Community 12 - "SmsMessage"
Cohesion: 0.18
Nodes (5): DeliveryStatusProviderInterface, SmsProviderInterface, SmsMessage, SmsResult, IpPanelProvider

### Community 13 - "HttpClient"
Cohesion: 0.11
Nodes (4): HttpClient, SmsProviderFactory, UrlSecurity, OtpLoginProSecurityFakeHttpClient

### Community 14 - "composer.json"
Cohesion: 0.13
Nodes (14): authors, autoload-dev, psr-4, description, license, name, OtpLoginPro\\WhmcsOtp\\Tests\\, require (+6 more)

### Community 15 - "BalanceResult"
Cohesion: 0.17
Nodes (3): BalanceService, BalanceProviderInterface, BalanceResult

### Community 16 - "admin.js"
Cohesion: 0.26
Nodes (11): localizeDisplayDigits(), matchesList(), patternRows(), postAjax(), refreshBalance(), refreshConditionalFields(), refreshDelivery(), serializePatternRows() (+3 more)

### Community 17 - "MessageRepository"
Cohesion: 0.12
Nodes (3): DeliveryStatusService, DeliveryStatusResult, MessageRepository

### Community 18 - "SettingsRepositoryInterface"
Cohesion: 0.13
Nodes (3): RegistrationService, SettingsRepositoryInterface, SecurityHasher

### Community 30 - "WHMCS\Database\Capsule"
Cohesion: 0.12
Nodes (4): {closure#12}(), RateLimiterRepository, DatabaseLock, WHMCS\Database\Capsule

## Knowledge Gaps
- **16 isolated node(s):** `name`, `description`, `type`, `license`, `authors` (+11 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 181 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **21 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `ModuleLogger` connect `ModuleLogger` to `Container`, `OtpService.php`, `AdminController`, `Installer`, `AuditRepository`, `SupportDiagnostics`, `.count`, `UpdateManager`, `KavenegarProvider`, `ModuleLogger.php`, `SmsMessage`, `HttpClient`, `BalanceResult`, `MessageRepository`, `SettingsRepositoryInterface`, `GenericHttpProvider`, `WHMCS\Database\Capsule`, `ProfileRepository`?**
  _High betweenness centrality (0.230) - this node is a cross-community bridge._
- **Why does `Container` connect `Container` to `AuditRepository`, `OtpService.php`, `AdminController`, `Installer`, `SupportDiagnostics`, `.count`, `HttpClient`, `BalanceResult`, `MessageRepository`, `SettingsRepositoryInterface`, `Container.php`, `WHMCS\Database\Capsule`, `ProfileRepository`?**
  _High betweenness centrality (0.086) - this node is a cross-community bridge._
- **Why does `UpdateManager` connect `UpdateManager` to `Container`, `Container.php`, `SupportDiagnostics`?**
  _High betweenness centrality (0.052) - this node is a cross-community bridge._
- **Are the 3 inferred relationships involving `ModuleLogger` (e.g. with `.activate()` and `.ensureIndex()`) actually correct?**
  _`ModuleLogger` has 3 INFERRED edges - model-reasoned connections that need verification._
- **Are the 2 inferred relationships involving `Lang` (e.g. with `.activate()` and `.deactivate()`) actually correct?**
  _`Lang` has 2 INFERRED edges - model-reasoned connections that need verification._
- **What connects `name`, `description`, `type` to the rest of the system?**
  _16 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `Container` be split into smaller, more focused modules?**
  _Cohesion score 0.07164404223227752 - nodes in this community are weakly interconnected._