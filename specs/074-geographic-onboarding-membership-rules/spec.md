# Geographic Onboarding and Organisation Membership Rules

**Feature ID:** 074  
**Status:** Implemented; database-backed rollout and end-to-end verification remain pending
**Related specifications:** `specs/001-central-identity-authentication`, `specs/005-kyc-identity-verification`, `specs/012-agent-management`, `specs/071-funeral-assistance`

## Problem

Customer and Agent onboarding collect or display address data as free text. Funeral Assistance organisation membership is currently requested for individual email addresses, requiring repeated manual work and leaving location-based eligibility unsupported. The system needs stable geographic IDs shared by onboarding and membership matching, while preserving existing memberships and historical Funeral Assistance records.

## Scope

- Customer self-service registration and profile address completion.
- Agent-assisted customer registration and existing Agent applicant personal-information API.
- Existing KYC capture and Admin KYC read views.
- Admin Funeral Assistance organisation membership management.
- Existing Laravel identity, KYC, Agent and Funeral Assistance integrations.

This feature does not add a geography provider or fabricate country subdivisions. It adds a parent-first, audited import boundary for an approved location dataset. Address fields remain optional to older API clients; the current onboarding forms collect the complete hierarchy. Postal code remains optional unless an approved country-specific rule requires it.

## User stories and acceptance criteria

### US1 — Capture canonical onboarding addresses (P1)

Customers completing self-registration or profile completion, and Agents assisting a new Customer, can capture address line, country, state/province, district, city and optional postal code. Location choices are dependent and reset descendants after a parent change.

- A complete canonical address stores canonical IDs and its capture provenance.
- Invalid or partial parent/child selections are rejected by the API before onboarding side effects are committed.
- Legacy clients and records without canonical IDs continue to work; missing data is not inferred.
- An authorised Customer can read and complete their own previously missing address.
- KYC and Agent applicant capture preserve the same canonical IDs and retain existing text fields for compatibility.

### US2 — Configure city-based organisation membership (P1)

An Administrator with organisation-request permission selects an active Funeral Assistance organisation, confirms its country and selects State/Province → District → City.

- Preview reports active matching Customer count, existing memberships and eligible new enrollments.
- Preview and configuration validate each ID’s level and parent chain; same-name cities under different parents remain distinct.
- Confirmation persists one active rule per organisation, its location, configurator and last enrollment result.
- Only active CUSTOMER actors with the exact full address hierarchy are enrolled. Agents and Admins are excluded.
- Existing memberships and historical obligations, contributions, claims and payouts are retained.
- Replays and concurrent submissions cannot create duplicate memberships.
- Memberships identify `geographic_city` provenance and rule reference in the directory and audit trail.

### US3 — Apply rules to new or updated customer addresses (P1)

An eligible Customer completing onboarding or an authorised address update is automatically enrolled when the saved complete hierarchy matches an active organisation rule. Agent-assisted pending-KYC customers are enrolled after activation/approval.

- Incomplete legacy addresses remain eligible for existing service flows but do not match a geographic rule.
- When an existing geographically enrolled member or organisation changes city, membership status is preserved and an open review case is recorded. No automatic revocation occurs until a community lifecycle policy is approved.
- Existing contribution, claim and payout authorization checks remain authoritative.

## Security and governance

- Location catalogue import requires an active Admin with `configuration.policy.update`.
- Rule preview/configuration requires an active Admin with `organisation.registry.request`; reads and review queue require existing registry permissions.
- Customer address read/write is scoped to the authenticated actor.
- Membership writes are API-owned, idempotent, and audit who configured a rule, the selected location and enrollment counts.
- Location IDs are not accepted as trusted hierarchy unless server validation confirms their canonical parent chain.
- No contact data is derived from email, free text, or inferred geography.

## Data and rollout assumptions

- Location records use stable generated UUIDv7 identifiers and source codes; import is parent-first and retry-safe. Existing IDs, display-name edits and active flags are retained on rerun; source mismatches are reported for review.
- Botswana is prepopulated from Statistics Botswana, *Population & Housing Census 2022: Population of Cities, Towns, Villages & Associated Localities*, released 22 December 2022: https://www.statsbots.org.bw/population-housing-census-2022-population-cities-towns-villages-associated-localities. The release describes 28 census districts, including urban authorities. This is a 2022 census locality snapshot, not a current gazetted boundary register.
- The source does not provide a state/province tier. For Botswana, census districts/urban authorities are direct children of Botswana; source-listed localities are the final selectable entries. The source's village-group codes are retained as metadata and are not misrepresented as an extra administrative district level.
- The Government of Botswana's current [Ministry of Local Government and Traditional Affairs](https://www.gov.bw/ministries/ministry-local-government-and-traditional-affairs) page reports 31 local authorities, and its [Local Authorities directory](https://gov.bw/local-authorities-view) is the current authority directory (checked 5 December 2026). Those local authority boundaries are not interchangeable with Statistics Botswana's census districts. The Admin and onboarding flows label Botswana parents as “Census district / urban authority (2022)” and identify the dataset as a census snapshot.
- Seed coverage is 1 country (BW/BWA), 28 census-district/urban-authority nodes, and 7,976 localities: 258 urban localities, 495 villages, 5,861 associated localities, 806 farms/ranches, 105 cattle posts, 236 lands areas, and 215 camps. The final selector is labelled City / Town / Village / Locality, and source locality type is retained.
- Other countries have no bundled catalogue yet. Their entries can be added in Admin, but production matching requires the relevant approved source to be populated.
- Production use that depends on current statutory district/council boundaries still requires a reconciled location register from the responsible Botswana ministry; the PHC locality snapshot is a useful initial POC catalogue, not a complete current legal boundary dataset.
- The current repository has no country postal-validation rules. Postal code is optional with length validation only until approved rules are supplied.
- Existing active memberships are not removed when a rule is configured or changed. Changed-city cases remain open for an explicit policy decision.

## Acceptance test scenarios

1. Capture valid Customer and Agent-assisted Customer addresses and verify values persist.
2. Reject a city whose district/state/country chain differs from submitted IDs.
3. Distinguish duplicate city names by canonical ID and hierarchy.
4. Enroll matching active Customers only; exclude other cities, Agents and Admins.
5. Enroll an eligible Customer on later address completion or Customer activation.
6. Replay a rule and race concurrent requests without duplicate membership rows.
7. Preserve incomplete legacy customers and prior memberships/history.
8. Record review cases when a member moves or an organisation’s city rule changes.
9. Reject unauthorized rule create/update and location import.

## Success criteria

- Every submitted complete address either resolves to a valid canonical hierarchy or is rejected with a field-level validation error.
- A confirmed city rule reports matching and newly enrolled Customer counts, and repeated confirmation creates no duplicate memberships.
- Existing membership and Funeral Assistance records remain accessible after deployment.

## Decisions and coverage limits

- Botswana uses the Statistics Botswana PHC 2022 locality snapshot described above. A data owner still needs to define a refresh cadence and approve newer government locality sources when available.
- Other countries need an approved location source populated through Admin before exact-city matching is operational there.
- Approve country-specific postal code validation rules if required; postal remains optional until then.
- Decide whether geographic membership should be suspended/revoked after a customer moves or an organisation changes city; until then the implementation preserves status and queues review.
