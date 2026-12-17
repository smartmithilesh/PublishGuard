# Security and privacy requirements
Threat model: malicious author/unauthenticated visitor, compromised API credential, malicious attachment/metadata, webhook spoof/replay, abusive buyer, supply-chain dependency, CSV formula injection, offload path traversal, accidental publishing, cron abuse. Admin/other code with write access can bypass policies; this is editorial QA not an adversarial access-control system.

| Control | Requirement |
|---|---|
| Authorization | manage_options/custom capability for settings, edit_post for previews, explicit override capability and reason; no role-name checks; multisite scope |
| CSRF | WordPress nonce and capability for admin mutation; REST cookie nonce; credentials for server clients; nonce not authentication |
| XSS | escape late by output context; WP i18n escaped; no raw HTML from rule messages; test script/attribute payloads |
| Input | schema/allowlist, strict enum/range, wp_unslash appropriate input, absint only where semantically valid, reject malformed/nested payloads |
| SQL | WP options/APIs; wpdb->prepare for values and trusted prefixed table names; platform PDO prepared statements |
| Uploads | use valid WP attachment ID and metadata; no arbitrary paths/URLs; resolve local file carefully; missing/offloaded is unknown; never fetch untrusted URLs |
| Secrets | .env ignored, no default prod credentials, API keys never in JS/logs, private backups; rotate/revoke; do not email raw passwords |
| Remote requests | Free none; Pro known HTTPS origin allowlist, timeouts, safe failure, rate limit, redacted errors; never block publication on remote I/O |
| Billing | raw webhook signature + replay protection + event unique constraint; authoritative payment status, order amount and currency; transaction/idempotency, no client success trust |
| Export | CSV quote fields and neutralize formula prefixes (=,+,-,@, tabs/CR); authorization and time-limited files; no public log exports |
| Privacy | minimal logs, no content copied offsite, retention and deletion, document external service data before opt-in; privacy exporter/eraser where appropriate |
| Supply chain | review dependencies, commit lockfiles, audit, approved version refs and pin CI actions to verified SHAs before production; least-privilege CI; no secrets on PR |
| Availability | avoid recursive saves, bounded rules/report jobs, rate limiting, no network in save path, tested backups and restore |
| Release | critical/high findings block release; document medium/low risk owner and mitigation; no untested compatibility claim |

Incident procedure: stop rollout, preserve redacted evidence, revoke credentials, patch and test, notify affected users when necessary; contact policy before launch. No production access from Codex without explicit approval. No legal/tax/compliance claims without professional/authoritative verification. Development credentials are examples only.
