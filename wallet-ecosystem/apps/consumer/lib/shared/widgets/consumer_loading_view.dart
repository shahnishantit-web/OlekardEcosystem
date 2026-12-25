import 'package:flutter/material.dart';

import '../../core/theme/design_tokens.dart';

/// Branded full-page wait state. Lists should continue to use skeletons.
class ConsumerLoadingView extends StatelessWidget {
  const ConsumerLoadingView({
    super.key,
    this.title = 'Please wait…',
    this.message = 'We’re processing your request.',
  });

  final String title;
  final String message;

  @override
  Widget build(BuildContext context) => Semantics(
        liveRegion: true,
        label: '$title $message',
        child: Stack(
          fit: StackFit.expand,
          children: [
            Align(
              alignment: const Alignment(0, -.08),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const SizedBox(
                    width: 54,
                    height: 54,
                    child: CircularProgressIndicator(
                      strokeWidth: 4,
                      color: AppColors.loadingIndicator,
                      backgroundColor: AppColors.loadingTrack,
                    ),
                  ),
                  const SizedBox(height: 18),
                  Text(title,
                      style: Theme.of(context).textTheme.titleLarge,
                      textAlign: TextAlign.center),
                  const SizedBox(height: 6),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 28),
                    child: Text(
                      message,
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                          color:
                              AppColors.textSecondary),
                      textAlign: TextAlign.center,
                    ),
                  ),
                ],
              ),
            ),
            const Positioned(
              left: 0,
              right: 0,
              bottom: 0,
              height: 78,
              child: IgnorePointer(
                child: CustomPaint(painter: _LoadingWavePainter()),
              ),
            ),
          ],
        ),
      );
}

class _LoadingWavePainter extends CustomPainter {
  const _LoadingWavePainter();

  @override
  void paint(Canvas canvas, Size size) {
    final pale = Paint()
      ..color =
          AppColors.primaryLight.withValues(alpha: .14);
    final lighter = Paint()
      ..color =
          AppColors.primaryLight.withValues(alpha: .08);
    final first = Path()
      ..moveTo(0, size.height * .4)
      ..cubicTo(size.width * .28, size.height * .05, size.width * .48,
          size.height * .82, size.width * .72, size.height * .42)
      ..cubicTo(size.width * .84, size.height * .22, size.width * .92,
          size.height * .28, size.width, size.height * .38)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();
    final second = Path()
      ..moveTo(0, size.height * .68)
      ..cubicTo(size.width * .22, size.height * .4, size.width * .48,
          size.height * .96, size.width * .72, size.height * .65)
      ..cubicTo(size.width * .84, size.height * .47, size.width * .92,
          size.height * .54, size.width, size.height * .62)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();
    canvas.drawPath(first, lighter);
    canvas.drawPath(second, pale);
  }

  @override
  bool shouldRepaint(covariant _LoadingWavePainter oldDelegate) => false;
}
