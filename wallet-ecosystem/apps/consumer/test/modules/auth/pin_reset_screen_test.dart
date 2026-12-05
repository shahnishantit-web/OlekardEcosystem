import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:wallet_consumer/modules/auth/presentation/screens/pin_reset_screen.dart';

void main() {
  testWidgets('shows PIN pattern guidance before new PIN entry',
      (tester) async {
    final router = GoRouter(
      routes: [
        GoRoute(
          path: '/',
          builder: (_, __) => const PinResetScreen(
            challengeId: 'demo-challenge',
            phone: '+26770000000',
          ),
        ),
      ],
    );

    await tester.pumpWidget(
      ProviderScope(
        child: MaterialApp.router(routerConfig: router),
      ),
    );
    await tester.pump();

    await tester.enterText(find.byType(TextField).first, '123456');
    await tester.tap(find.text('Continue'));
    await tester.pump();

    expect(find.text('Create a new PIN'), findsOneWidget);
    expect(find.textContaining('Choose a hard-to-guess 6-digit PIN'),
        findsOneWidget);
    expect(find.textContaining('000000 or 111111'), findsOneWidget);
    expect(find.textContaining('123456 or 654321'), findsOneWidget);
    expect(find.textContaining('112233, 121212, 123123 and 010203'),
        findsOneWidget);
    expect(find.textContaining('try a different, less predictable'),
        findsOneWidget);
  });
}
