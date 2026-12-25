# Security Assessment

## Findings
- **High SEC-01:** Admin bearer token is JS-readable via `document.cookie` (`apps/admin/lib/auth/context.tsx:104-118`). Direct control mapping: ASVS 5.0.0 V3.3.4 requires HttpOnly and server `Set-Cookie` delivery for session tokens not intended for scripts. Review CSP separately; not compliance evidence. [OWASP ASVS 5.0 V3](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x12-V3-Web-Frontend-Security.md)
- **Medium SEC-02:** hard-coded Admin test credential and bearer storage state (`playwright/global-setup.ts:14,59-84`). Credential’s validity outside test was not established.
- **Medium SEC-03, conditional:** Flutter web browser persistent storage fallback; map to MASVS 2.1 MASVS-STORAGE-1 and ASVS V3 if web is supported.
- **Unverified exposure risk:** private-key-named file `docs/aws/Olekard-Previons.pem` (1,678 bytes) was not opened. Git status did not show it tracked; Gitleaks said access denied. No validity/compromise/history conclusion.

Gitleaks was run with redaction but skipped the file. Trivy could not obtain its DB; Semgrep wrapper failed path canonicalization. Offline npm audit returned zero findings from its offline context (not a current registry attestation); Composer audit could not reach Packagist and its manifest contains 20 ignored advisory IDs. No penetration test completed. Manual route-to-policy, org isolation, financial replay/concurrency, webhook signatures, rate limits, revocation, native storage and audit-trail review is incomplete. Automated checks cannot establish ASVS/MASVS compliance.

