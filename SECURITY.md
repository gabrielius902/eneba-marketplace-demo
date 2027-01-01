# Pre-publication security review

This review covers the Laravel application, React storefront, PostgreSQL queries and schema, seed data, dependency locks, tests, tracked files, Docker build, CI workflow and Render configuration. The application is an internship demo. Use fictional contact information and a unique demo password. Payments and redemption codes are simulated.

## Findings and changes

| Priority | Finding and impact | Change and verification |
|---|---|---|
| High | A PostgreSQL exception can include a full row or bound values. An earlier rollback test had logged a demo key. | Laravel reports only the exception type and code for database exceptions. A regression test checks the exact log fields. Old local logs are ignored and must stay private. Database server logs have separate retention settings. |
| Medium | A submitted password that already looked like a hash could be treated as a stored value by the model cast. Bcrypt also rejects embedded null bytes. | Registration explicitly hashes the submitted password and both forms validate unsupported input. Tests cover both cases. |
| Medium | The browser shell lacked a framing and resource policy. Session-bearing HTML also needed explicit cache restrictions. | The browser middleware restricts resources to the application, denies framing, limits referrers and applies private, no-store caching to session responses. Only local Vite development skips the content policy. Browser purchase tests record policy violations. |
| Medium | Repeated simulated purchases can consume the small inventory. | Checkout allows ten attempts per minute and, separately, two completed units per offer and five overall per buyer in a rolling 24-hour window. The transaction locks the buyer before computing usage. New accounts have independent allowances. |
| Medium | Registration previously disclosed whether an email belonged to an account. | Registration generates a random login at example.test, rejects supplied addresses uniformly and never queries membership by the submitted address. The nickname cannot contain an @ sign. |
| Low | A disposable CI password was fixed in the workflow. It was never a production API key. | CI generates and masks a new database password per run, binds PostgreSQL to loopback and removes its disposable container and volume. Test passwords are generated. |
| Hardening | Persisted sessions and oversized requests needed stronger deployment defaults. | The Render configuration encrypts session payloads and requires secure cookies. Apache limits request bodies to 64 KiB and suppresses version details. Verify the actual image before release. |

## Boundaries that remain in place

- Sanctum authenticates browser sessions. Session IDs rotate on authentication. Logout invalidates the session. Web middleware protects mutations from cross-site requests.
- Public catalog queries bind search values and select public fields. The order detail query scopes purchases to the current buyer. Summaries omit keys. Checkout compares cart contents and prices with server state and assigns keys within one transaction.
- No live API key was identified in the tracked source or initial commit. The private conversation, local tools, logs and real environment file are excluded from Git and Docker. Keep credentials out of frontend variables, test fixtures and screenshots. If a real credential is ever exposed, revoke it at its provider before cleaning history.
- The supplied robots.txt refers to Eneba's own sitemaps. It directs crawlers. Authorization remains necessary for every private resource.

## Release controls

The Checks workflow runs on pull requests, pushes to main, a weekly schedule and manual dispatch. The verify job runs the test suites, builds the production image, checks it with Grype and starts it against disposable PostgreSQL. Grype reads a saved image archive without access to the Docker socket. Fixable high or critical findings block the job. Review advisories without a fix separately.

CodeQL analyzes TypeScript and GitHub Actions and sends results to GitHub code scanning. Only those jobs request security event write permission. Semgrep checks PHP source with the registry PHP rules and blocks error-level findings. Investigate failed checks before merging. Check the Security tab for CodeQL findings even when analysis succeeds.

Dependabot checks npm, Composer, Docker and GitHub Actions weekly. Review changes before merging, including immutable action and image references. For images embedded in shell commands, refresh the PostgreSQL, Semgrep and Grype digests manually from the official registries and rerun CI. Keep pull requests free of deployment credentials.

## Remaining release checks

1. Run the Linux workflow and production container checks. Verify HTTPS redirects, cookie flags, origin handling, and actual client IP behavior through the hosting proxy. The current proxy configuration trusts forwarded protocol only. Shared proxy addresses can group login attempts. Confirm the provider's forwarding rules before changing trust settings.
2. Verify the hosted database is private, check the actual connection's TLS configuration, and ensure the generated application secret stays stable after a restart. Separate migration and runtime database roles before using real customer data. The demo currently performs migrations at startup.
3. Keep the demo separate from real accounts and payments. Multiple accounts can still consume finite stock. Monitor the remaining demo inventory. No shared cooldown applies. Existing account data is unchanged. Reintroducing real registration would require an address verification and recovery design.
4. Review the scheduled checks, refresh pins and inspect open advisories. Render rebuilds the same Dockerfile from source. Packages installed by apt may differ from the CI build.
5. Inspect redirects, cookies, headers and receipt access after a cold start. Keep access logs private and check that application and provider logs omit credentials, session tokens and keys.

## Authorization and query review

The storefront exposes a single buyer role. Registration explicitly constructs the allowed fields and rejects client-supplied identity, role and verification flags. Checkout derives ownership from the authenticated session. Tests verify that another buyer cannot read the receipt or list the order, and that supplying a buyer ID cannot assign a purchase to another user. There are no administrative or seller account routes. See [OWASP authorization guidance](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html).

The catalog uses fixed column names and a closed set of sort expressions. Search and ranking use bound values, including quoted names. The purchase allowance query uses fixed aggregate SQL and binds buyer and timestamp values. Tests check the generated search query and bindings. Preserve those boundaries when adding filters, following [OWASP parameterization guidance](https://cheatsheetseries.owasp.org/cheatsheets/SQL_Injection_Prevention_Cheat_Sheet.html).

## Checks

Use the isolated database setup in [README.md](README.md). Run `php artisan test --filter=SecurityTest` first, followed by the full PHP and browser suites sequentially. Run `composer audit --locked` and `npm audit` after dependency changes. The workflow checks both dependency ecosystems.

Further guidance is available in the [OWASP logging guidance](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html), [OWASP HTTP headers guidance](https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Headers_Cheat_Sheet.html) and [Google crawler documentation](https://developers.google.com/search/docs/crawling-indexing/robots/intro).
