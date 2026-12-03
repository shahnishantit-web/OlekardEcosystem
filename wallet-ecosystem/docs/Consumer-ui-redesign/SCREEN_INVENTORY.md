# Consumer Screen Inventory

Inventory is based on the Consumer router and current module sources. “Existing” does not mean redesigned or verified. Pages with inline states are not counted as separate routes. Unsupported reference ideas remain proposals.

## Existing primary and functional screens

| Area | Existing entry points/screens | Status |
|---|---|---|
| Startup/auth | Splash, phone/PIN login, registration, OTP, profile completion, forgot PIN, reset PIN, forced first-login PIN, step-up PIN, payment return | Existing; login branding updated; remaining visual review pending |
| Main shell | Home, Wallet, Services, Activity, Profile | Existing routes; 5-item navigation updated |
| Home | Wallet state, quick actions, upcoming events, recent transactions, notifications | Existing; service shortcuts and profile/unread affordance updated |
| Wallet/money | Wallet overview, receive money, funding, transfer, withdrawal, FX conversion, currency wallet list/add | Existing; visual audit pending |
| Activity | Transaction list, transaction detail, receipt, service history | Existing; visual audit pending |
| Services | Service catalogue, providers, service purchase, service history, Funeral Assistance, Funeral contributions and receipt components | Existing; catalogue tile/search refinement done; remaining screens pending |
| Events | Catalogue/search/filter/card-list state, event detail/ticket selection, checkout, registration confirmation, tickets/QR, invitations | Existing; visual audit pending |
| Event operations | Operations login and workspace | Existing separate admin actor session; must keep own auth boundary |
| Account/security | Profile, profile edit, security settings/change PIN, device list/detail/register/block/unblock | Existing; profile entry points updated; remaining review pending |
| Communications/support | Notification inbox, support home/new/detail, disputes list/new/detail | Existing; visual audit pending |

## Candidate screen IDs 41–80 from the request

| ID | Screen/state | Classification and current route/state |
|---:|---|---|
| 41 | PIN reset success | Existing reset/auth result state; dedicated visual verification pending |
| 42 | Account locked | Existing only if returned by auth/security policy; no dedicated route |
| 43 | Session expired | Existing auth redirect; no separate route |
| 44 | Device verification | Existing device/security module, route/state; visual review pending |
| 45 | Notification list | Existing `/home/notifications` |
| 46 | Notification details | Existing notification selection/detail state if returned by API |
| 47 | Currency wallet details | Existing wallet/multi-currency module |
| 48 | Transaction search/filters | Existing list capability only where supported by current screen/API |
| 49 | Transaction receipt | Existing receipt route under transaction detail |
| 50 | Free event registration | Existing free registration route |
| 51 | Ticket order review | Existing checkout flow |
| 52 | Payment processing | Existing payment state/return handling |
| 53 | Payment pending | Existing payment status handling where API returns pending |
| 54 | Payment failed | Existing checkout error/retry states |
| 55 | Insufficient wallet funds | Existing wallet/payment validation state where supported |
| 56 | Ticket unavailable/sold out | Existing event availability state |
| 57 | Ticket hold expired | Existing only where payment/hold API supplies it |
| 58 | Invitation details | Existing invitations tab/details state |
| 59 | Invitation accepted | Existing acceptance confirmation state |
| 60 | Invitation expired/unavailable | Existing status handling where API supplies it |
| 61 | Funeral case list | Existing Funeral Assistance screen state |
| 62 | My Funeral Cases | Existing household-scoped case state where returned by API |
| 63 | Create Funeral Case | Not identified as a Consumer capability; organizer/admin side remains outside this UI scope |
| 64 | Community Support overview | Existing community contribution data/UI where enabled |
| 65 | Community initiatives list | Existing only as provided by existing service/API |
| 66 | Community initiative detail | Existing data-driven detail state where provided |
| 67 | Contribution review | Existing contribution confirmation/payment state |
| 68 | Contribution pending | Existing API-driven pending payment state |
| 69 | Contribution failed | Existing API-driven failure/retry state |
| 70 | Contribution details | Existing contributions history detail state |
| 71 | Edit profile | Existing `/profile/edit` |
| 72 | Change PIN | Existing `/security/change-pin` |
| 73 | Security settings | Existing `/security` and device routes |
| 74 | Notification preferences | Only where current API/screen exposes preferences |
| 75 | Help and Support | Existing `/support` |
| 76 | Terms and Privacy | Existing content/routes only if configured; no new policy content to invent |
| 77 | Network unavailable | Shared offline banner/state |
| 78 | Service maintenance | Generic API error only unless an existing maintenance response is supplied |
| 79 | Access denied | Existing permission/error presentation where guarded |
| 80 | No search results | Inline empty state on searchable existing lists |

## Classification totals

The source has more than 40 route states because several routes contain tabs, modals and lifecycle outcomes. This tracker does not claim all states have been redesigned. See `SCREEN_MAPPING.md` and `IMPLEMENTATION_PROGRESS.md` for work status and constraints.
