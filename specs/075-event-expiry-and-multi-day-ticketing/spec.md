# Event Expiry and Multi-day Ticketing

**Feature ID:** 075  
**Status:** Implemented; feature-schema deployment and database-backed acceptance testing remain pending

## Requirements

### Expiry visibility
- Every new or edited event requires a local-calendar expiry date in the event timezone. Persist the exclusive cutoff instant at midnight at the start of the following local day.
- Expiry must be on or after the final explicitly scheduled event day.
- After cutoff, exclude events from all customer discovery and registration/hold/order entry points. Keep organizer/Admin records and already issued customer tickets.
- Backfill only schedules with a reliable final local date; flag unresolved rows for review and prevent publication until valid expiry exists.

### Explicit event days and ticketing modes
- Represent scheduled days explicitly, including non-consecutive local dates.
- Single-day events preserve their current behavior.
- Multi-day events require `full_event` or `separate_days` ticketing mode before publication.
- `full_event` issues one credential authorized once per scheduled day; default re-entry is one admission per ticket per event day because no explicit re-entry policy is present.
- `separate_days` requires attendee day selection and issues one unique credential per selected day. Each ticket is valid only on its assigned day.
- Validate event day and gate at scan time; preserve issuer, authorization, category, payment and admission policies. Ticket mode/schedule cannot change after any issued ticket/order without an existing approved event-change policy; absent one, block the change.
- Capacity and idempotent issuance must be checked atomically at day level where separate-day capacity is configured.

## Acceptance scenarios
1. Expiry remains discoverable through its configured local date and disappears at the exclusive next-midnight cutoff.
2. Expired events cannot be found or registered for by older clients; issued tickets remain in My Tickets.
3. Full-event credential admits on two scheduled dates; a same-day repeat is rejected as already admitted.
4. A day-specific ticket is admitted only on its assigned day and authorized gate.
5. Non-consecutive event days are represented exactly, not inferred by filling date ranges.
6. Existing single-day, invitation-only, complimentary, free and enabled paid journeys retain eligibility and financial checks.

## Policy assumption
No explicit re-entry policy was found. Default is one admission per ticket per event day. Gate admission remains independent of event discovery expiry and follows ticket validity and existing gate assignments.
