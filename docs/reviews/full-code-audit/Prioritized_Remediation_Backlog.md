# Prioritized Remediation Backlog

No correction was implemented.

## P0 — before release
1. SEC-01: move Admin token out of JS-readable storage; verify revocation/XSS controls.
2. OPS-01: align Docker context and COPY paths; build/smoke exact image.
3. QA-01: enforce disposable Laravel test database and fail-closed guard; then run suites.

## P1
4. SEC-02: remove embedded test credential and secure ephemeral auth state.
5. ARC-01: align Ledger connection and batch hydration; verify grants and financial invariants.
6. CI-01: run Admin quality tests in effective root Actions workflow.
7. MOB-01: implement approved OS/user theme behavior and verify both themes.

## P2
8. SEC-03: decide Flutter web support and session threat model.
9. OPS-02: remove weak Compose password fallback.
10. UX-01/02: centralize tokens and retest fresh default/enlarged text screenshots.

Planning effort: S <=1 day; M 2–5 days; excludes review/retest.

