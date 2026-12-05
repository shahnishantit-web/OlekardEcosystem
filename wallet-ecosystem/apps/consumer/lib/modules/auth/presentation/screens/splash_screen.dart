import 'package:flutter/material.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/theme/design_tokens.dart';
import '../auth_providers.dart';

class SplashScreen extends ConsumerStatefulWidget {
  const SplashScreen({super.key});

  @override
  ConsumerState<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends ConsumerState<SplashScreen> {
  bool _sessionCheckStarted = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_sessionCheckStarted) return;
    _sessionCheckStarted = true;
    WidgetsBinding.instance.addPostFrameCallback((_) => _restoreSession());
  }

  Future<void> _restoreSession() async {
    try {
      await ref.read(authProvider.notifier).checkAuthState();
      if (!mounted) return;

      final auth = ref.read(authProvider);
      if (auth.isAuthenticated) {
        context.go(auth.mustChangePin ? '/security/first-login-pin' : '/home');
      } else {
        context.go('/login');
      }
    } catch (_) {
      if (mounted) context.go('/login');
    } finally {
      if (!kIsWeb && defaultTargetPlatform == TargetPlatform.android) {
        WidgetsBinding.instance.allowFirstFrame();
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.sizeOf(context);

    return Scaffold(
      backgroundColor: AppColors.premiumBlue,
      body: Stack(
        fit: StackFit.expand,
        children: [
          const DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [
                  Color(0xFF1D5BA7),
                  AppColors.premiumBlue,
                  AppColors.deepBlue,
                ],
              ),
            ),
          ),
          Positioned(
            left: -size.width * .32,
            right: -size.width * .32,
            bottom: -size.height * .18,
            child: Container(
              height: size.height * .38,
              decoration: BoxDecoration(
                color: const Color(0xFF3F86D5).withValues(alpha: .52),
                borderRadius: BorderRadius.circular(size.width),
              ),
            ),
          ),
          Positioned(
            left: -size.width * .24,
            right: -size.width * .24,
            bottom: -size.height * .25,
            child: Container(
              height: size.height * .38,
              decoration: BoxDecoration(
                color: const Color(0xFF75B4F4).withValues(alpha: .24),
                borderRadius: BorderRadius.circular(size.width),
              ),
            ),
          ),
          SafeArea(
            child: Center(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 32),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Container(
                      constraints: const BoxConstraints(maxWidth: 250),
                      padding: const EdgeInsets.symmetric(
                        horizontal: 18,
                        vertical: 12,
                      ),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(16),
                        boxShadow: const [
                          BoxShadow(
                            color: Color(0x260B1F45),
                            blurRadius: 24,
                            offset: Offset(0, 10),
                          ),
                        ],
                      ),
                      child: const Image(
                        image: AssetImage('assets/branding/olekard-logo.png'),
                        semanticLabel: 'OleKard',
                        width: 214,
                        height: 66,
                        fit: BoxFit.contain,
                      ),
                    ),
                    const SizedBox(height: 22),
                    ConstrainedBox(
                      constraints: const BoxConstraints(maxWidth: 235),
                      child: Text(
                        'Your everyday wallet, events and community services.',
                        textAlign: TextAlign.center,
                        style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                              color: Colors.white,
                              fontWeight: FontWeight.w500,
                              height: 1.35,
                            ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
