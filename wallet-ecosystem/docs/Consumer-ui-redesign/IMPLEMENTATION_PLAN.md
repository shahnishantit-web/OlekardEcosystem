# Implementation Plan

This plan follows existing Spec Kit artifacts under `specs/073-consumer-super-app-ui-redesign/` and the repository constitution. It is an active work plan, not a completion claim.

1. **Audit/baseline:** inspect governance, source, routes, provider/API flows and the 40-panel image; record existing failures and safe screenshot constraints.
2. **Foundation:** refine Consumer-local tokens/theme, shell navigation and common components without changing shared packages.
3. **High traffic:** improve sign-in, Home and Services while preserving actual provider state and route contracts.
4. **Money:** review Wallet, currency wallet, Activity, transaction details and receipts.
5. **Events:** review discovery, filters, details, ticket selection, checkout, invitations, tickets and QR display.
6. **Community:** review Funeral Assistance, contribution history and authorized receipts.
7. **Profile/common states:** align profile/security/support and reusable loading/empty/error/success states.
8. **Accessibility/responsive:** test text scaling, keyboard/safe-area behavior, touch targets, semantics and narrow layouts.
9. **Regression/build:** analyze, run existing tests, build supported targets, exercise safe journeys and capture real rendered screenshots.
10. **Report:** complete tracker and report any baseline issue, blocked verification or unsupported reference proposal.

Do not add backend work, new business features or deployment. Treat outstanding test environment access as a blocker to verification, not a reason to claim a pass.
