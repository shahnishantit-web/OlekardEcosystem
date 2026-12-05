import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/consumer_back_button.dart';

class EventRegistrationConfirmationScreen extends StatelessWidget {
  const EventRegistrationConfirmationScreen(
      {super.key, this.details = const {}});

  final Map<String, String> details;

  bool get _pending => const {
        'pending',
        'processing',
        'under_review',
        'reconciling',
        'awaiting_payment',
      }.contains(details['status']?.toLowerCase());

  bool get _failed => const {'failed', 'declined', 'cancelled', 'canceled'}
      .contains(details['status']?.toLowerCase());

  @override
  Widget build(BuildContext context) {
    final succeeded = !_pending && !_failed;
    final color = _pending
        ? AppColors.warning
        : _failed
            ? AppColors.error
            : AppColors.success;
    final heading = _pending
        ? 'Registration pending'
        : _failed
            ? 'Registration not completed'
            : 'Registration successful';
    final description = _pending
        ? 'Your registration is still being processed. Check My Tickets later for an update.'
        : _failed
            ? 'Your registration could not be confirmed. You can return to Events and try again.'
            : _eventTitle.isNotEmpty
                ? 'You are registered for $_eventTitle.'
                : 'Your event registration is confirmed.';

    return Scaffold(
      appBar: AppBar(
          leading:
              const ConsumerBackButton(fallbackLocation: '/events/catalogue'),
          title: Text(
              succeeded ? 'Registration confirmed' : 'Event registration')),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 480),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(24, 24, 24, 28),
              children: [
                const SizedBox(height: 12),
                Center(
                  child: Container(
                    width: 78,
                    height: 78,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      color: color.withValues(alpha: .12),
                      shape: BoxShape.circle,
                    ),
                    child: Icon(
                      _pending
                          ? Icons.hourglass_top_rounded
                          : _failed
                              ? Icons.error_outline_rounded
                              : Icons.check_rounded,
                      color: color,
                      size: 44,
                    ),
                  ),
                ),
                const SizedBox(height: 22),
                Text(heading,
                    textAlign: TextAlign.center,
                    style: Theme.of(context).textTheme.headlineSmall),
                const SizedBox(height: 8),
                Text(description,
                    textAlign: TextAlign.center,
                    style: Theme.of(context)
                        .textTheme
                        .bodyLarge
                        ?.copyWith(color: AppColors.textSecondary)),
                if (_hasSummary) ...[
                  const SizedBox(height: 22),
                  Card(
                    margin: EdgeInsets.zero,
                    elevation: 0,
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(18),
                      side: const BorderSide(color: AppColors.outline),
                    ),
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        children: [
                          if (_eventDate.isNotEmpty)
                            _SummaryRow(
                                icon: Icons.calendar_today_outlined,
                                text: _eventDate),
                          if (_eventVenue.isNotEmpty)
                            _SummaryRow(
                                icon: Icons.place_outlined, text: _eventVenue),
                          if (_category.isNotEmpty)
                            _SummaryRow(
                                icon: Icons.confirmation_number_outlined,
                                text: _category),
                          if (_quantity.isNotEmpty)
                            _SummaryRow(
                                icon: Icons.people_outline_rounded,
                                text:
                                    '$_quantity ${_quantity == '1' ? 'ticket' : 'tickets'}'),
                          if (_reference.isNotEmpty)
                            _SummaryRow(
                                icon: Icons.tag_rounded,
                                text: 'Reference $_reference'),
                        ],
                      ),
                    ),
                  ),
                ],
                const SizedBox(height: 28),
                if (succeeded)
                  FilledButton.icon(
                    onPressed: () => context.go('/events/tickets'),
                    icon: const Icon(Icons.confirmation_number_outlined),
                    label: const Text('View my tickets'),
                    style: FilledButton.styleFrom(
                        minimumSize: const Size.fromHeight(52)),
                  ),
                if (succeeded) const SizedBox(height: 10),
                OutlinedButton(
                  onPressed: () => context.go('/events/catalogue'),
                  style: OutlinedButton.styleFrom(
                      minimumSize: const Size.fromHeight(50)),
                  child: const Text('Back to Events'),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  String get _eventTitle => details['event_title']?.trim() ?? '';
  String get _eventDate => details['event_date']?.trim() ?? '';
  String get _eventVenue => details['event_venue']?.trim() ?? '';
  String get _category => details['category']?.trim() ?? '';
  String get _quantity => details['quantity']?.trim() ?? '';
  String get _reference => details['reference']?.trim() ?? '';

  bool get _hasSummary =>
      _eventDate.isNotEmpty ||
      _eventVenue.isNotEmpty ||
      _category.isNotEmpty ||
      _quantity.isNotEmpty ||
      _reference.isNotEmpty;
}

class _SummaryRow extends StatelessWidget {
  const _SummaryRow({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 6),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Icon(icon, color: AppColors.primary, size: 19),
          const SizedBox(width: 10),
          Expanded(
            child: Text(text, style: Theme.of(context).textTheme.bodyMedium),
          ),
        ]),
      );
}
