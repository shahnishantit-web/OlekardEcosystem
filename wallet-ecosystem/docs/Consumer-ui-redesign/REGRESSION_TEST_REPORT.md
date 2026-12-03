# Regression Test Report

## Baseline

- Initial analyzer: 43 findings, including four inherited compile errors in the copied Consumer app.
- The four Consumer-local compile errors were fixed.
- Baseline Consumer widget smoke test passed.

## Post-change verification

- `flutter analyze --no-pub`: 0 errors; 38 non-error lint/info/warning findings remain.
- `flutter test --no-pub`: 185 tests passed.
- `flutter test --no-pub --update-goldens test/golden`: 7 tests passed; goldens updated for the Consumer blue theme.
- `flutter build web --no-pub --dart-define-from-file=config/local.web.json`: passed.
- Android debug build: passed; output `build/app/outputs/flutter-apk/app-debug.apk` (198,414,874 bytes).
- Android release build: failed during Java compilation because `GeneratedPluginRegistrant.java` registers dev-only `integration_test` although the plugin is absent from the release classpath.
- No Android device/emulator was detected. iOS compilation is unavailable on the current Windows host.

## Coverage limits

Automated tests do not constitute complete authenticated end-to-end verification. Event registration/payment, ticket QR admission, funeral contributions, device verification and session lifecycle were not executed against live services. No real payment was performed. Existing 38 analyzer findings remain and require review for relevance to this redesign.
