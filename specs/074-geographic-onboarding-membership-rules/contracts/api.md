# API contract: Geographic Onboarding and Membership Rules

All responses use the existing versioned API envelope and correlation behavior.

## Location hierarchy

`GET /v1/identity/locations[?parent_id={uuid}]` returns active children ordered by display name. No parent returns country rows; selecting a child returns the next level. Each row contains `id`, `parent_id`, `level`, `code`, and `display_name`.

## Own address

- `GET /v1/identity/profile/address` (bearer-authenticated) returns the authenticated user’s canonical address or `data: null` for legacy records.
- `PUT /v1/identity/profile/address` accepts `{address:{line_1,line_2?,postal_code?,country_id,state_province_id,district_id,city_id}}`. Address changes are scoped to the authenticated actor and validated against the full parent chain.

## Onboarding payloads

- Customer registration initiate accepts the existing fields plus optional `address` with line fields and canonical IDs. Omitting it preserves supported older clients.
- Agent-assisted customer creation accepts the existing fields plus optional `address` with line fields and canonical IDs.
- KYC capture and Agent applicant personal-information update retain existing text fields and accept optional canonical IDs; when any hierarchy ID is supplied, the complete chain is required and validated.

## Approved geography import

`POST /v1/admin/identity/locations/import` requires Admin identity, `configuration.policy.update`, and the existing idempotency middleware. It accepts `{locations:[...]}` (max 5,000), each row containing `level`, `code`, `display_name` and either `parent_ref` or `parent_id`. Rows are parent-first. `level` is one of country, state_province, district, city. Country code uses ISO 3166-1 alpha-2. Reimport of the same parent/level/code refreshes display name and active status while preserving ID.

## Organisation city rule

- `POST /v1/identity/organisations/{id}/membership-rule/preview` requires `organisation.registry.request`, and accepts `{country_id,state_province_id,district_id,city_id}`. It returns location names and active matching, already-member, eligible-to-enroll counts without mutation.
- `PUT /v1/identity/organisations/{id}/membership-rule` requires `organisation.registry.request` plus idempotency. It persists/replaces the rule, enrolls active matching Customer actors, and returns `matching_customer_count`, `enrolled_count`, and `existing_memberships_preserved`.
- `GET /v1/identity/organisations/{id}/membership-rule` requires `organisation.registry.read`.
- `GET /v1/identity/organisations/membership-rule-reviews` requires `organisation.registry.read` and lists open changed-city cases.
- The former `POST /v1/identity/organisations/{id}/memberships` email request is retired with HTTP 410. Existing membership rows and review/revoke behavior remain.

## Address and membership guarantees

- Hierarchy is resolved server-side by IDs and parent relation, never by display names.
- Geographic enrollment applies only to active `CUSTOMER` actors with a complete exact hierarchy and active organisation/rule.
- The existing `(organisation_id,user_id)` uniqueness and `insertOrIgnore` make retries/concurrent enrollment safe.
- Membership source is `geographic_city`; its source reference is the rule ID.
- Address/rule moves retain membership status and create an open review case; no revocation policy is presumed.
