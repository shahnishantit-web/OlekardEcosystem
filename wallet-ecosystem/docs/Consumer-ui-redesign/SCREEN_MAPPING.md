# Reference Screen Mapping

Secondary pages use the AppBar's normal back affordance when pushed. Root/tab destinations that can also be opened via route replacement use `ConsumerBackButton` with a safe parent fallback. Home, Splash, and Login remain navigation roots. Behavior is tested in `test/shared/widgets/consumer_back_button_test.dart`.

The reference contains 40 numbered panels in a 10 × 4 collage. Individual crops are stored in `design-references/Consumer-app/screens/` for review. The route/widget column maps the reference to the existing Consumer implementation; several references depict states inside a shared route rather than separate pages.

| # | Reference purpose | Existing Consumer entry point | Existing implementation/state |
|---:|---|---|---|
| 01 | Splash and session restore | `/` | `SplashScreen` |
| 02 | Phone sign-in | `/login` | `LoginScreen` phone step, with a single “Get started” entry to registration |
| 03 | PIN sign-in | `/login` | `LoginScreen` PIN step / `PinPadWidget` |
| 04 | First-login PIN change | `/security/first-login-pin` | `ChangePinScreen(forceChange: true)` |
| 05 | Forgot PIN initiation | `/forgot-pin` | `ForgotPinScreen` |
| 06 | OTP verification | `/forgot-pin/otp`, `/register/otp` | `OtpVerificationScreen` |
| 07 | Reset PIN | `/forgot-pin/new-pin` | `PinResetScreen` |
| 08 | Home dashboard | `/home` | `HomeScreen`, `WalletSummaryCard` |
| 09 | Upcoming events discovery | `/home`, `/events/catalogue` | image-led Home cards push the selected event directly into the existing detail widget using the already-loaded model; no catalogue refetch on card tap |
| 10 | Services shortcuts | `/services` | `ServicesHomeScreen` |
| 11 | Wallet overview | `/wallet` | `WalletDetailScreen` |
| 12 | Transaction/activity list | `/activity` | `TransactionListScreen` |
| 13 | Transaction detail/receipt | `/activity/:id`, child `receipt` | `TransactionDetailScreen`, `ReceiptScreen` |
| 14 | Event discovery cards | `/events/catalogue` | `CustomerEventCatalogueScreen` card state |
| 15 | Event search, filters and list | `/events/catalogue` | same catalogue route, search/filter/list state |
| 16 | Event detail and ticket selection | `/events/catalogue` | catalogue detail/selection state |
| 17 | Event order review and payment | event checkout flow | `CustomerEventCheckoutScreen` lists server-provided bank/card/wallet options, displays the server-set inventory hold expiry, blocks duplicate payment while unresolved, and offers a fresh checkout after unpaid/failed hold expiry |
| 18 | Registration confirmation | `/events/registration-confirmation` | responsive, status-aware confirmation; shows only values returned or available in the successful flow; pending/failed states do not claim success |
| 19 | My tickets | `/events/tickets` | `CustomerEventTicketsScreen` ticket tab |
| 20 | Ticket details and admission QR | `/events/tickets` | authorized ticket-detail state in tickets screen |
| 21 | Invitations | `/events/tickets` | invitations tab in tickets screen |
| 22 | Services catalogue | `/services` | searchable vertical list in `ServicesHomeScreen`; Home retains its separate compact shortcut grid |
| 23 | Funeral Assistance overview | `/services/funeral` | overview links to current cases, My Contributions, and expandable guidance before the existing obligations list |
| 24 | Funeral case detail | `/services/funeral?collection_id=…` | selected collection state renders only supplied/authorized details; unavailable beneficiary and community progress are omitted and identified as unavailable |
| 25 | Contribution payment | `/services/funeral` | existing contribution checkout interaction |
| 26 | Contribution success | `/services/funeral` or return state | payment/obligation confirmation state |
| 27 | Contribution history | `/services/funeral/contributions` | `FuneralContributionsScreen` |
| 28 | Contribution receipt | receipt/authorized contribution flow | `CommunityReceipt` widgets/route state |
| 29 | Profile | `/profile` | `ProfileScreen` |
| 30 | Account information | `/profile/details` | `AccountDetailsScreen`; edit action opens `/profile/edit` |
| 31 | Sign-out confirmation | `/profile` | dedicated `/profile/sign-out` confirmation screen and existing session cleanup |
| 32 | Loading | provider-driven routes | Consumer-branded `ConsumerLoadingView`, content skeletons, and inline submission progress |
| 33 | Empty transaction history | `/activity` | transaction-list empty state |
| 34 | Empty event results | `/events/catalogue` | event catalogue empty state |
| 35 | Recoverable error | provider-driven routes | `ErrorView`, inline feature errors |
| 36 | Successful operation | operation-specific routes | `SuccessView` and confirmation screens |
| 37 | Confirm an action | operation-specific routes | existing dialogs/bottom sheets |
| 38 | Runtime permission request | platform feature only | no single dedicated consumer route identified |
| 39 | Security warning | security/auth state | no standalone warning route identified |
| 40 | Biometric sign-in | authentication | service exists, but no approved consumer biometric login screen established |

| Additional flow/state | Existing route/module | Classification |
|---|---|---|
| Customer onboarding | `/register` → `/register/otp` → `/register/profile` | `RegisterScreen` collects phone only with +267 default; OTP verifies/resends/changes number; `ProfileSetupScreen` reviews verified Admin-prefilled name or collects it, then sets PIN and accepts terms. Admin-started applications resume the same identity. |
| Funeral locality capture | `/services/funeral` | `FuneralLocalityPrompt` collects a canonical city/town/village only when the Customer has no saved city; obligations are requested after locality is confirmed. |
| Session expiry | auth redirect to `/login` | Existing guard behavior |
| Device management | `/security/devices` | Existing flow |
| Notification inbox | `/home/notifications` | Existing flow |
| Support/dispute | `/support`, `/disputes` | Existing flows |
| Receive/add/send/withdraw money | `/receive`, `/add-money`, `/send`, `/withdraw` | Existing financial flows |
| Multi-currency | existing currency wallet/convert routes | Existing feature module |
| Event team workspace | `/events/operations` | Separate authorized event-operations session |
| Biometric login, arbitrary donation, favorite events | no approved route identified | Proposed/unavailable unless existing policy changes |
