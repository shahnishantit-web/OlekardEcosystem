# OWASP ASVS gap analysis

## Scope and evidence

The repository includes `docs/security/standards/asvs/OWASP-ASVS-5.0.0.csv` and a PDF. The CSV is a requirements catalog (including verification levels); this audit found no project-specific control status, applicability decision, owner, linked implementation evidence, or test result matrix. Therefore no ASVS conformance level is claimed.

| ASVS area | Status | Evidence / gap | Recommended next step |
|---|---|---|---|
| V1 Encoding and Sanitization | UNVERIFIED | Catalog is present; no mapped findings/evidence | Map applicable controls to API/Admin endpoints and attach SAST/security test evidence |
| V2 Validation and Business Logic | UNVERIFIED | No reviewed control-by-control business-flow evidence | Map validation, authorization, lifecycle and abuse-case tests |
| V3 Web Frontend Security | UNVERIFIED | Admin lint/tests incomplete; no effective Admin CI gate | Add CSP/session/XSS/CSRF control evidence and browser tests |
| V4 API and Web Service | UNVERIFIED | API integration suite blocked by unsafe DB test target | Verify authz, rate limits, object-level access, schema validation and error handling in isolated tests |
| V5 File Handling | UNVERIFIED | No ASVS mapping found | Review uploads, object storage, file validation and malware scanning controls |
| V6 Authentication | UNVERIFIED | Auth test code exists, but no successful suite evidence | Map MFA/session/token lifecycle requirements and test evidence |
| V7 Access Control | UNVERIFIED | Role/permission code and tests exist; no successful current execution | Trace policies/middleware and demonstrate deny-by-default/API enforcement |
| V8 Data Protection | UNVERIFIED | No current encryption/key-management evidence matrix | Document data classification, encryption, key rotation and retention evidence |
| V9 Communication | UNVERIFIED | Baseline states TLS requirements; no deployed endpoint verification | Validate TLS, headers and service-to-service transport in deployment checks |
| V10 Malicious Code | UNVERIFIED | No Semgrep/Trivy/Gitleaks results | Add SAST, dependency, image and secret scans |
| V11 Business Logic | UNVERIFIED | Extensive workflows exist but tests were not run | Add abuse-case and separation-of-duties evidence per high-risk workflow |
| V12 Files and Resources | UNVERIFIED | No mapped evidence | Review secrets, resource limits, temporary files and export controls |
| V13 API and Web Service | UNVERIFIED | OpenAPI documents exist; no completed security integration run | Validate contract and authorization behavior against deployed API in isolation |
| V14 Configuration | UNVERIFIED | Docker Compose config passes; deployment configuration not inspected end-to-end | Add secure configuration and image policy gates |

## Conclusion

The presence of an ASVS catalog is useful but does not establish implementation or compliance. No control should be marked passed until an owner records applicability, implementation location, test evidence, and review date. Use the client-required ASVS version/level as the acceptance target before creating a gap closure plan.
