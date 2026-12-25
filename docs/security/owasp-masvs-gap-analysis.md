# OWASP MASVS gap analysis

## Scope and evidence

The repository includes MASVS v2.1.0 catalog material in `docs/security/standards/masvs/OWASP_MASVS.yaml`, a CycloneDX JSON representation and a PDF. No app-specific control disposition, MASTG test mapping, test evidence, owner, or review date was found. The catalog is not evidence of compliance.

| MASVS group | Apps | Status | Gap / evidence required |
|---|---|---|---|
| MASVS-STORAGE | Customer, Consumer, Agent | UNVERIFIED | Inspect token/PIN/session storage, backups, logs, screenshots, clipboard and local DB encryption; attach device test evidence |
| MASVS-CRYPTO | All mobile | UNVERIFIED | Inventory cryptographic APIs, key storage, algorithms and rotation; validate with MASTG tests |
| MASVS-AUTH | All mobile | UNVERIFIED | Verify server-bound identity/context, token expiry/revocation, biometric/PIN lifecycle and authorization failure handling |
| MASVS-NETWORK | All mobile | UNVERIFIED | Verify TLS policy, cleartext disabled, certificate validation/pinning decision and proxy behavior |
| MASVS-PLATFORM | All mobile | UNVERIFIED | Verify exported components, deep links, permissions, WebViews, intent handling and OS backup settings |
| MASVS-CODE | All mobile | UNVERIFIED | Flutter analysis/test runs incomplete; no SAST/dependency scan output |
| MASVS-RESILIENCE | All mobile | UNVERIFIED | Define threat-model applicability; test tampering, instrumentation and runtime protections where required |
| MASVS-PRIVACY | All mobile | UNVERIFIED | Map data collection/sharing, consent, retention, export/deletion and third-party SDK behavior |

## Test capability observed

Flutter 3.47.1/Dart 3.13.1 are installed. The repository has 44 Customer, 47 Consumer, and 24 Agent Dart unit/widget test files, plus 9, 9, and 7 integration test files respectively. No Flutter test or MASVS verification was completed in this audit; Analyzer attempts did not return results. Semgrep, Trivy, and Gitleaks were not installed.

## Conclusion

All control groups remain unverified. Establish an app-specific applicability matrix and map each relevant control to code, automated MASTG checks, manual device tests and evidence. Keep server-side endpoint controls in the ASVS/API assessment rather than treating client checks as server authorization.
