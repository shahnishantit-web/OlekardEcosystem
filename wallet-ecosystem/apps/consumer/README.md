# OleKard Consumer

OleKard consumer Flutter application.

This is an independent Consumer app copy of the Customer app. It keeps the
existing API contracts and shared design/payment packages, but uses a distinct
Dart package name, Android application ID, iOS bundle ID, payment return scheme,
and app display name.

## API endpoint configuration

The app does not select an API host in Dart code. Supply `API_BASE_URL` at build/run time with a Flutter config file or `--dart-define`.

Run the Flutter Web preview against the POC API:

```powershell
flutter run -d chrome --dart-define-from-file=config/local.web.json
```

Run on an Android emulator or build a debug APK for that emulator:

```powershell
flutter run --dart-define-from-file=config/local.android-emulator.json
flutter build apk --debug --dart-define-from-file=config/local.android-emulator.json
```

The Android device and emulator config files also point to the POC API. For another environment, provide a config file with a reachable API origin, or pass `--dart-define=API_BASE_URL=<api-origin>`. Do not put credentials in these config files.

Firebase and push notifications are disabled by default in this copy because
Consumer-specific Firebase app configuration has not been provisioned. Add the
Consumer app to the Firebase project and install its platform configuration
files before enabling Firebase with `--dart-define=ENABLE_FIREBASE=true`.

## Getting Started

This project is a starting point for a Flutter application.

A few resources to get you started if this is your first Flutter project:

- [Learn Flutter](https://docs.flutter.dev/get-started/learn-flutter)
- [Write your first Flutter app](https://docs.flutter.dev/get-started/codelab)
- [Flutter learning resources](https://docs.flutter.dev/reference/learning-resources)

For help getting started with Flutter development, view the
[online documentation](https://docs.flutter.dev/), which offers tutorials,
samples, guidance on mobile development, and a full API reference.
