import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:wallet_consumer/shared/widgets/consumer_back_button.dart';

Widget _page(String title, {String? fallback}) => Scaffold(
      appBar: AppBar(
        leading: fallback == null
            ? null
            : ConsumerBackButton(fallbackLocation: fallback),
        title: Text(title),
      ),
      body: Center(child: Text(title)),
    );

void main() {
  testWidgets('pops to the prior screen when a route can be popped',
      (tester) async {
    final router = GoRouter(
      initialLocation: '/parent/child',
      routes: [
        GoRoute(
          path: '/parent',
          builder: (_, __) => _page('Parent'),
          routes: [
            GoRoute(
              path: 'child',
              builder: (_, __) => _page('Child', fallback: '/fallback'),
            ),
          ],
        ),
        GoRoute(path: '/fallback', builder: (_, __) => _page('Fallback')),
      ],
    );
    addTearDown(router.dispose);
    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();

    await tester.tap(find.byTooltip('Back'));
    await tester.pumpAndSettle();

    expect(find.text('Parent'), findsWidgets);
    expect(find.text('Child'), findsNothing);
  });

  testWidgets('uses the safe parent when opened as a root route',
      (tester) async {
    final router = GoRouter(
      initialLocation: '/detail',
      routes: [
        GoRoute(
          path: '/detail',
          builder: (_, __) => _page('Detail', fallback: '/home'),
        ),
        GoRoute(path: '/home', builder: (_, __) => _page('Home')),
      ],
    );
    addTearDown(router.dispose);
    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();

    await tester.tap(find.byTooltip('Back'));
    await tester.pumpAndSettle();

    expect(find.text('Home'), findsWidgets);
    expect(find.text('Detail'), findsNothing);
  });
}
