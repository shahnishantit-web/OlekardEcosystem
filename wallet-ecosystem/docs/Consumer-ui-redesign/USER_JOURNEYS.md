# Consumer User Journeys

The existing route and API behavior remains authoritative. These are navigation maps for current Consumer capabilities, not new business rules.

## Authentication

Splash/session restore → phone step → PIN step → Home. If policy requires a PIN change, the router redirects to first-login PIN setup. Forgot PIN remains phone/account initiation → verification route → reset route → sign-in. Registration remains registration → OTP → profile completion or authenticated state according to the current API response.

## Wallet and activity

Home/Wallet → existing money action or currency wallet → Activity → transaction detail → authorized receipt. Balance values and transaction status are provider/API data; no cross-currency summing is introduced.

## Events

Home or Services → event catalogue → current filters/details/ticket selection → existing free-registration or paid checkout flow → authoritative registration/payment result → My Tickets/invitations → ticket detail/authorized QR. Agent scanning remains outside this Consumer scope and is not changed.

## Funeral Assistance and community support

Services → Funeral Assistance → authorized collection/case → current contribution and payment flow → authoritative payment/obligation result → contribution history/receipt. Beneficiary privacy, household scoping, configured amounts and statuses remain server-controlled.

## Profile

Profile → account, tickets, contributions, security, support or authorized event-team entry → sign-out confirmation → existing auth notifier logout. Sign-out/session revocation behavior is unchanged.

## Unsupported features

Biometric login, customer event favorites, arbitrary donation amounts, new payment providers and consumer case creation must not be inferred from the collage. They remain unavailable/proposed unless an approved existing capability is confirmed.
