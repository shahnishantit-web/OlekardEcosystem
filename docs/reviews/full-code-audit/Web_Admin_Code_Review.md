# Web Admin Code Review

- **SEC-01 High:** `apps/admin/lib/auth/context.tsx:104-118` writes `admin_token` using `document.cookie` without HttpOnly. Middleware reads it. An XSS could exfiltrate/replay a privileged bearer token. Move custody to server-set HttpOnly/Secure/SameSite cookie or BFF; add revocation and XSS/session tests. OWASP ASVS 5 V3 session management.
- **OPS-01 High:** Compose `docker-compose.yml:73-76` sets Admin context to `apps/admin`; `apps/admin/Dockerfile:10,22-23` copies `apps/admin/...` and `packages/design-system/...`, paths not present inside that context. Build is expected to fail. Align paths/context, then build isolated image.
- **SEC-02 Medium:** `playwright/global-setup.ts:14,59-84` contains default admin credential and writes bearer storage state with `httpOnly:false`. Use disposable identity/CI-injected secret and protect ephemeral state.
- **QA-02 Medium:** Jest config references `__tests__/support/setup.ts`; existing 2026-12-22 report records this missing and Jest discovery fails.
- **CI-01 Medium:** workflow under `apps/admin/.github/workflows` is outside recognized root GitHub Actions directory; root workflow does not establish Admin suite execution.

Admin has React Query and declared ESLint/TypeScript/Prettier/Vitest/Playwright/axe/Lighthouse. Test discovery is not a pass. No live accessibility, bundle, rendering or API baseline was measured.

