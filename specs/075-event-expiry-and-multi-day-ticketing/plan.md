# Implementation Plan: Event Expiry and Multi-day Ticketing

1. Add additive event expiry, explicit scheduled-day, ticket-day, and day-scoped attendance storage. Backfill safely and record ambiguous legacy schedules for review.
2. Enforce expiry in event draft validation/publication, Customer catalogue/invitations, free registration, inventory holds, quotes/orders, and relevant cache headers.
3. Add Admin expiry/date/mode/scheduled-days controls and display legacy review state.
4. Add day selection and ticket valid date in Customer discovery, selection, tickets and ticket detail.
5. Resolve the local event day server-side at gate scan; persist one admission per ticket/day and return precise denial outcomes.
6. Add regression tests for eligibility, cutoff, issuance idempotency, concurrency/capacity, and scans. Preserve existing single-day API behavior.

## Boundaries

Existing event payment and authorization services remain authoritative. No new payment API or provider is introduced. Event expiry gates discovery and registration only; it does not revoke issued tickets or independently deny gate admission. If capacity inventory cannot be partitioned by day in the current contract, day-level capacity will be explicitly reported as blocked rather than simulated.

## Deployment order

Database migration and safe backfill → Laravel API → Admin → Customer and Agent clients. Backfill unresolved events must be reviewed and set an expiry before publication. Rollback must retain additive data until clients are rolled back.
