import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

/// Back affordance for Consumer routes that can also be opened as a root URL.
/// It pops the current route when possible and otherwise opens its safe parent.
class ConsumerBackButton extends StatelessWidget {
  const ConsumerBackButton({super.key, required this.fallbackLocation});

  final String fallbackLocation;

  @override
  Widget build(BuildContext context) => IconButton(
        tooltip: MaterialLocalizations.of(context).backButtonTooltip,
        onPressed: () {
          // Check the nearest Navigator, not the global GoRouter match list:
          // a shell route itself can make that list appear poppable even when
          // the current tab is the only page in its Navigator.
          if (Navigator.of(context).canPop()) {
            Navigator.of(context).pop();
          } else {
            context.go(fallbackLocation);
          }
        },
        icon: const BackButtonIcon(),
      );
}
