# AGENTS.md — source-development context

This file is source-only and MUST NOT be included in public release ZIPs.

## Product
SMS OTP Login Pro for WHMCS, module id `otp_login_pro`, current release line `1.3.x`.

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

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

When the user types `/graphify`, use the installed graphify skill or instructions before doing anything else.

Rules:
- For codebase questions, first run `graphify query "<question>"` when graphify-out/graph.json exists. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- Dirty graphify-out/ files are expected after hooks or incremental updates; dirty graph files are not a reason to skip graphify. Only skip graphify if the task is about stale or incorrect graph output, or the user explicitly says not to use it.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
