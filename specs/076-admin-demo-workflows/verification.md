# Verification: Admin Demo Workflows

## Completed checks

| Check | Command or method | Result |
|---|---|---|
| PHP syntax | `php -l` on the changed Event and Funeral Assistance services, controllers, permissions and migrations | Passed; no syntax errors. PHP emitted a local Xdebug log-path warning. |
| Admin TypeScript | `npm.cmd run typecheck -- --pretty false` in `wallet-ecosystem/apps/admin` | Passed; exit code 0. |
| Admin targeted lint | Targeted ESLint for the two changed Admin pages | No lint errors. Existing warnings may remain. |
| Flutter Customer analyzer | `flutter analyze lib/modules/services/presentation/screens/funeral_assistance_screen.dart` in Customer app | No analyzer errors; command exited non-zero due to existing info/warning diagnostics in the file. |
| Flutter Consumer analyzer | Same targeted command in Consumer app | No analyzer errors; command exited non-zero due to existing info/warning diagnostics in the file. |
| Patch whitespace | `git diff --check` | No whitespace errors in this feature’s files. Repository-wide output includes unrelated existing line-ending and trailing-blank-line notices. |

## Blocked checks

API feature tests and migration execution were not run. `wallet-ecosystem/services/api/.env.testing` currently resolves to `DB_CONNECTION=platform`, host `127.0.0.1`, port `5433`, database `wallet_ecosystem`. This is not confirmed as an isolated disposable database. Running Laravel feature tests or migrations against it could change application data.

No Admin browser session or mobile device rendering check was performed for this workflow. The mobile changes were analyzer-checked only; no visual claims are made.

## Manual local setup

After confirming the intended local database is disposable, apply the API migrations in the normal local migration workflow, then sign out and back in to refresh Admin permissions. Use the existing `admin@olekard.local` account with its normal Events and Funeral Assistance screen permissions plus the new demo permissions:

- `events.demo.workflow.manage`
- `community.funeral.demo.workflow.manage`

Both demo paths are rejected by the API outside `local` and `testing` environments. Existing records default to `is_demo=false`.
