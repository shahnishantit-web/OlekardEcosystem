# Implementation Plan: Geographic Onboarding and Membership Rules

## Summary

Use one canonical `identity.geographic_locations` hierarchy and `identity.user_addresses` record for customer addresses. Keep the KYC text snapshot for compatibility and add canonical IDs alongside it. Admin imports approved geography data, selects an organisation city, previews active customer matches, and confirms a persisted rule. Address changes and Customer activation apply active rules idempotently. Existing membership status is preserved on geography changes and a review record is opened.

## Architecture and boundaries

- Laravel Identity owns canonical locations, user addresses, membership rules, review cases and membership provenance.
- KYC retains its personal-information snapshot and calls the Identity geography service to validate/store canonical addresses.
- Agent-assisted onboarding calls the same Identity service for new Customer addresses; enrollment waits until that Customer is active.
- Customer Flutter uses the existing configured API client and current registration/profile routes.
- Agent Flutter uses its existing configured API client and customer-registration operation.
- Admin uses current organisation membership page and existing permission model.
- Funeral Assistance continues to authorize against existing active organisation membership records; no Funeral API contract changes are required.

## Storage model

- `identity.geographic_locations`: UUID, parent, level, stable source code, display name, active flag.
- `identity.user_addresses`: one current address per user, canonical country/state/district/city IDs, address lines, optional postal code, source and captured-by metadata.
- `identity.organisation_membership_rules`: one active city rule per organisation, full hierarchy, configurator/updater and last counts.
- `identity.organisation_memberships`: retain existing unique organisation/user and add source plus rule reference.
- `identity.organisation_membership_rule_reviews`: open cases for address or rule city changes; no automatic membership revocation.
- `kyc.kyc_personal_info`: nullable canonical IDs added alongside existing address strings for rollout compatibility.

## API/UI contract

See [contracts/api.md](contracts/api.md). Admin location import accepts a parent-first approved snapshot. Customer and Agent location selection fetch children by parent ID. Membership preview does not mutate; configuration is an idempotent upsert and returns result counts.

## Deployment sequence

1. Take a database backup and deploy API code with the additive multi-connection migration.
2. Apply the migration in the identity and KYC connections using the project migration runner; verify all new tables/columns and unique indexes.
3. Populate the bundled Botswana PHC 2022 snapshot from the API directory with `php artisan db:seed --class='Database\Seeders\BotswanaCensus2022LocationSeeder' --database=identity --force`. This seeder is idempotent and preserves IDs, administrator-edited display names, and active states. Review any conflict report at `storage/app/location-import-reports/botswana-phc-2022-conflicts.json` before using entries operationally.
4. Deploy Admin and Flutter clients. Existing API clients remain compatible because the new registration address is optional at the API boundary.
5. Complete legacy addresses through the authenticated profile endpoint; do not infer their canonical location.
6. Configure organisation city rules and review the preview before confirming.
7. Monitor rule enrollment results and open city-change review cases.

## Botswana source and hierarchy mapping

- Source: [Statistics Botswana PHC 2022 locality tables](https://www.statsbots.org.bw/population-housing-census-2022-population-cities-towns-villages-associated-localities), released 22 December 2022. This is the latest Botswana cities/towns/villages/associated-localities dataset bundled here; it is a census snapshot, not a live address register.
- Country: Botswana (`BW`, `BWA`). The publication defines 28 census districts for census operations and includes urban authorities. These are stored as the district-level parent under Botswana.
- No state/province tier is published in this locality table. The cascading selector skips that level for Botswana. The final selectable entries retain the source classification (urban locality, village, associated locality, farm/ranch, cattle post, lands area, or camp). Village-group source codes are retained as metadata, not inserted as an invented administrative tier.
- The Statistics Botswana notes say its 28 census districts are for census operations; some correspond to administrative districts, sub-districts or townships, and the seven cities/towns are census districts in their own right. The Government of Botswana's current Ministry page reports 31 local authorities and maintains a [Local Authorities directory](https://gov.bw/local-authorities-view), checked 5 December 2026. These systems are not one-to-one. The Admin and onboarding selectors therefore label the Botswana parent tier as “Census district / urban authority (2022)” rather than imply it is the current legal district/council hierarchy.
- Seed contents: 1 country, 28 census district/urban-authority parents, 7,976 final localities. Breakdown: urban locality 258, village 495, associated locality 5,861, farm/ranch 806, cattle post 105, lands area 236, camp 215.
- Other countries are not preloaded. Add approved records through the Admin Location Catalogue. Postal codes remain optional because no country-specific validation source is approved.
- Production membership assignment requiring current statutory district boundaries remains conditional on an approved ministry-aligned location register. The bundled census snapshot is an initial, source-documented POC catalogue; it is not represented as a current legal boundary directory.

## Verification strategy

- Laravel: focused service/API tests for hierarchy, actor eligibility, permissions, enrollment idempotency and legacy behavior.
- Flutter: analyze and registration/profile widget tests for dependent selection, resets, and address submission.
- Admin: type/lint and component tests for country-scoped cascade, preview, confirmation and empty catalogue states.
- End-to-end: use an isolated migrated test DB and approved geography fixtures; no live DB or production records are modified.
- Focused service tests previously passed using an isolated migrated test database and synthetic geography. Current local database at port 5432 has no Identity migration table; the latest attempt cannot provide a fresh database-backed verification result. See `traceability.md`.
- Full cross-app UI verification remains pending against the migrated local schema and a running Admin/API/Flutter environment.
