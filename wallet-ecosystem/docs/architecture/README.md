# OleKard End-to-End Architecture Diagrams

This directory contains one document per end-to-end workflow. Each document has a **user-flow diagram** and a **sequence diagram** and identifies which applications and actors participate. Diagrams describe the current repository POC, not a production integration contract.

## Status conventions

- **Implemented path** means the repository has the corresponding UI/API workflow; it does not claim production readiness or successful deployment verification.
- **POC/demo** means a stub, simulated provider, seeded identity or local-only behavior is used.
- **Approval-gated** means the request is recorded but requires a separate authorized actor to approve it.
- **Integration pending** means a real external service, credentials, operating policy or acceptance evidence is still required.
- Optional fields, permissions, feature flags, payment methods and eligibility are authoritative from the API. Error, pending, rejected and unavailable outcomes are shown as branches rather than being treated as success.

## Contents

### Cross-application journeys

| Document | End-to-end functionality |
|---|---|
| [Event creation to gate admission](event-end-to-end.md) | Admin authoring/review/approval/publication → Customer registration/payment/ticket → Agent gate scan |
| [Funeral assistance collection to support payout](funeral-assistance-end-to-end.md) | Admin/community setup and review → Customer contributions → collection reporting and beneficiary disbursement |
| [Customer and Agent onboarding to active account](onboarding-end-to-end.md) | Agent registration → Customer first login/PIN/KYC → Admin review and activation |

### Admin Panel

| Document | End-to-end functionality |
|---|---|
| [Admin sign-in and access](admin-access.md) | Login, session/permission loading, MFA where configured, permission-scoped navigation and sign-out |
| [Organisation and membership governance](admin-organisations.md) | Organisation requests, review/approval, membership requests and activation |
| [Customer/Agent KYC review](admin-kyc-review.md) | Queue, optional demo identity verification, manual review, approve/reject/request information |
| [Payment modules and provider setup](admin-payment-setup.md) | Provider/account/module setup and maker-checker approval |
| [Payments, refunds and reconciliation](admin-payment-operations.md) | Payment inspection, reconciliation, refund request/approval/execution and payout controls |
| [Event governance](admin-events.md) | Creator submission, reviewer decision, pricing approval, publication and sales controls |
| [Event admission and settlement reporting](admin-event-operations.md) | Gate assignment, attendance, cancellation, settlement request and approval (POC statuses distinguished) |
| [Funeral assistance administration](admin-funeral-assistance.md) | Community/household/collection review, reports, offline contributions and payout governance |
| [Notification templates and delivery records](admin-notifications.md) | Template/rule setup, event-triggered delivery, audit log, permitted detail view and retry |
| [Reports and schedules](admin-reporting.md) | Report request, generation, download and scheduled delivery where configured |
| [Risk, support and operational controls](admin-risk-ops.md) | Risk alerts, support/disputes, audit, monitoring and controlled operations |
| [Configuration approvals](admin-configuration.md) | Policy/configuration proposal, independent approval and activation |

### Customer App

| Document | End-to-end functionality |
|---|---|
| [Customer registration and PIN lifecycle](customer-onboarding.md) | Registration, phone verification, profile completion, first-login PIN reset, forgot/reset PIN and sessions |
| [Wallet, activity and receipts](customer-wallet.md) | Wallet overview, balances, transaction history/detail and authorized receipts |
| [Funding, transfers and withdrawals](customer-money-movement.md) | Add money, send/receive and withdrawal requests, with provider and status branches |
| [Event discovery and free registration](customer-free-events.md) | Discover, filter, event detail, free registration and ticket access |
| [Paid event ticket checkout](customer-paid-events.md) | Ticket quantities/holds, payment choice, redirects/callbacks, pending/reconciliation, ticket issuance and release |
| [Event invitations](customer-invitations.md) | Eligible invitation discovery, accept/decline and resulting ticket/registration state |
| [Funeral assistance contributions](customer-funeral-assistance.md) | Obligations/cases, purpose review, payment method, contribution status, history and receipt |
| [Customer profile and notifications](customer-profile-notifications.md) | Profile/security/preferences, inbox and sign-out |

### Agent App

| Document | End-to-end functionality |
|---|---|
| [Agent sign-in and session](agent-access.md) | Phone/PIN sign-in, device/session handling and sign-out |
| [Agent-assisted customer onboarding](agent-customer-onboarding.md) | Customer capture, duplicate-phone handling, temporary PIN handoff and customer completion/review |
| [Agent customer services and float](agent-services-float.md) | Authorized customer lookup/service operations, cash-in/out and float/history where enabled |
| [Event gate admission](agent-event-admission.md) | Select assigned event/gate, online scan/manual credential entry and admission outcomes |

## Scope and evidence

The diagrams were prepared from repository documentation, app route inventories and Laravel module routes. They are architecture references, not API specifications. Use the OpenAPI files and route/controller contracts for exact payloads and permissions. Current POC-specific limitations are called out in each diagram. A diagram does not certify a flow against a live database, device, external provider or production deployment.
