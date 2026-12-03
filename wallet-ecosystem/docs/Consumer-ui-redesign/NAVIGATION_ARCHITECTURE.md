# Navigation Architecture

## Primary shell

The authenticated main shell now exposes five destinations in order: Home (`/home`), Wallet (`/wallet`), Services (`/services`), Activity (`/activity`) and Profile (`/profile`). The existing route paths are retained. Wallet and receive-money destinations select Wallet in the shell; `/services/*` selects Services; activity records select Activity; profile/security/support/dispute routes select Profile.

Focused authentication, first-login PIN, step-up, payment return and other routes outside the `ShellRoute` continue to omit bottom navigation. Event operations retains its separate admin actor session and its existing redirect exemption.

## Entry points

- Events remain reachable from Home, Services, event ticket lists and existing deep links.
- My Event Tickets and invitations remain under the existing tickets route and are linked from Events and Profile.
- Funeral Assistance remains in Services and the existing direct route.
- My Contributions is reachable through Profile and the existing contributions route.
- Wallet actions continue using `/add-money`, `/send`, `/withdraw` and `/receive` without changing their API flow.

## Guardrails

`app_router.dart` route names and auth redirect logic are not changed as part of the shell restyle. Do not add a tab or shortcut that bypasses authorization, required PIN change, event invitation eligibility, payment confirmation or ticket ownership.

## Verification

Route compilation and real navigation tests are pending post-edit analyze and runtime validation. The web server baseline did not become reachable in the initial attempt, so no browser navigation verification is claimed yet.
