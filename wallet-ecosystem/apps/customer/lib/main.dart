import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter/semantics.dart';
import 'package:shared_payment/shared_payment.dart';
import 'core/config/app_features.dart';
import 'core/di/providers.dart';
import 'core/notifications/deep_link_handler.dart';
import 'core/notifications/push_notification_service.dart';
import 'core/router/app_router.dart';
import 'core/security/app_lifecycle_observer.dart';
import 'core/theme/app_theme.dart';
import 'modules/payment/customer_step_up_service.dart';

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
  const enableWebSemanticsForP26E2e =
      bool.fromEnvironment('P26_E2E_ENABLE_WEB_SEMANTICS');
  if (!kIsWeb && AppFeatures.enableFirebase) {
    await Firebase.initializeApp();
    //await PushNotificationService.initialize();
  }
  runApp(ProviderScope(
    overrides: [
      httpClientProvider
          .overrideWith((ref) => ref.watch(apiClientProvider).dio),
      stepUpServiceProvider.overrideWith((ref) => CustomerStepUpService(ref)),
    ],
    child: const CustomerApp(),
  ));
  if (kIsWeb && enableWebSemanticsForP26E2e) {
    // The isolated browser journey needs Flutter's accessible DOM tree.
    // This opt-in is supplied only by the P26 E2E runner; normal app startup
    // retains Flutter's standard accessibility opt-in behaviour.
    await WidgetsBinding.instance.endOfFrame;
    SemanticsBinding.instance.ensureSemantics();
  }
}

class CustomerApp extends ConsumerStatefulWidget {
  const CustomerApp({super.key});

  @override
  ConsumerState<CustomerApp> createState() => _CustomerAppState();
}

class _CustomerAppState extends ConsumerState<CustomerApp> {
  late AppLifecycleObserver _lifecycleObserver;

  @override
  void initState() {
    super.initState();
    _lifecycleObserver = AppLifecycleObserver(ref);
    WidgetsBinding.instance.addObserver(_lifecycleObserver);
    if (!kIsWeb && AppFeatures.enableFirebase) {
      _handleInitialNotification();
      _listenForegroundMessages();
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(_lifecycleObserver);
    super.dispose();
  }

  Future<void> _handleInitialNotification() async {
    // Handles terminated-state notification deep links
    final message = await FirebaseMessaging.instance.getInitialMessage();
    if (message != null) {
      final route = DeepLinkHandler.routeForMessage(message);
      if (route != null && mounted) {
        final router = ref.read(routerProvider);
        router.go(route);
      }
    }
  }

  void _listenForegroundMessages() {
    PushNotificationService.foregroundMessages.listen((message) {
      final route = DeepLinkHandler.routeForMessage(message);
      if (route != null && mounted) {
        final router = ref.read(routerProvider);
        router.go(route);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final router = ref.watch(routerProvider);

    return MaterialApp.router(
      title: 'OleKard',
      theme: AppTheme.light,
      darkTheme: AppTheme.dark,
      themeMode: ThemeMode.light,
      routerConfig: router,
      debugShowCheckedModeBanner: false,
    );
  }
}
