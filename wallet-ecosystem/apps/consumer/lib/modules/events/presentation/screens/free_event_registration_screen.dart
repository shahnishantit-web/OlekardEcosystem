import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:uuid/uuid.dart';

import '../../../../core/di/providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/consumer_back_button.dart';

final freeEventRegistrationDioProvider = Provider<Dio>(
  (ref) => ref.watch(apiClientProvider).dio,
);

/// Invite tokens are entered in the authenticated app and never placed in a URL.
class FreeEventRegistrationScreen extends ConsumerStatefulWidget {
  const FreeEventRegistrationScreen({
    super.key,
    this.eventId,
    this.categoryId,
    this.eventTitle,
    this.categoryName,
    this.eventDays = const [],
    this.ticketingMode = 'single_day',
    this.selectedEventDayIds = const [],
    this.eventDate,
    this.eventVenue,
  });

  final String? eventId;
  final String? categoryId;
  final String? eventTitle;
  final String? categoryName;
  final List<Map<String, dynamic>> eventDays;
  final String ticketingMode;
  final List<String> selectedEventDayIds;
  final String? eventDate;
  final String? eventVenue;

  @override
  ConsumerState<FreeEventRegistrationScreen> createState() =>
      _FreeEventRegistrationScreenState();
}

class _FreeEventRegistrationScreenState
    extends ConsumerState<FreeEventRegistrationScreen> {
  late final _eventId = TextEditingController(text: widget.eventId ?? '');
  late final _categoryId = TextEditingController(text: widget.categoryId ?? '');
  final _invitation = TextEditingController();
  bool _busy = false;
  String? _message;
  String? _idempotencyKey;
  late final Set<String> _selectedDays = widget.selectedEventDayIds.toSet();

  @override
  void dispose() {
    _eventId.dispose();
    _categoryId.dispose();
    _invitation.dispose();
    super.dispose();
  }

  Future<void> _register() async {
    if (_eventId.text.isEmpty || _categoryId.text.isEmpty) {
      setState(() => _message = 'Select an event and ticket category first.');
      return;
    }
    if (widget.eventId != null && _invitation.text.trim().isEmpty) {
      setState(() => _message =
          'Enter the invitation token provided by the event organiser.');
      return;
    }
    if (widget.ticketingMode == 'separate_days' && _selectedDays.isEmpty) {
      setState(() => _message = 'Select at least one event date.');
      return;
    }
    setState(() {
      _busy = true;
      _message = null;
    });
    try {
      final token = _invitation.text.trim();
      final idempotencyKey = _idempotencyKey ??= const Uuid().v4();
      final response =
          await ref.read(freeEventRegistrationDioProvider).post<Object?>(
                '/v1/events/${_eventId.text.trim()}/free-registrations',
                data: {
                  'category_id': _categoryId.text.trim(),
                  if (token.isNotEmpty) 'invitation_token': token,
                  if (widget.ticketingMode == 'separate_days')
                    'event_day_ids': _selectedDays.toList()..sort(),
                },
                options: Options(headers: {'Idempotency-Key': idempotencyKey}),
              );
      if (!mounted) return;
      context.go('/events/registration-confirmation', extra: {
        'event_title': widget.eventTitle ?? '',
        'category': widget.categoryName ?? '',
        if (widget.eventDate?.trim().isNotEmpty == true)
          'event_date': widget.eventDate!.trim(),
        if (widget.eventVenue?.trim().isNotEmpty == true)
          'event_venue': widget.eventVenue!.trim(),
        ..._confirmationResponseDetails(response.data),
      });
    } on DioException catch (error) {
      if (!mounted) return;
      final message = error.response?.data is Map<String, dynamic>
          ? (error.response!.data as Map<String, dynamic>)['message']
          : null;
      setState(() => _message = message is String
          ? message
          : 'This invitation or free allocation is unavailable.');
    } catch (_) {
      if (mounted) {
        setState(() => _message = 'Registration could not be completed.');
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Map<String, String> _confirmationResponseDetails(Object? responseBody) {
    final data = responseBody is Map && responseBody['data'] is Map
        ? responseBody['data'] as Map
        : responseBody is Map
            ? responseBody
            : const <Object?, Object?>{};
    final result = <String, String>{};
    final status = (data['registration_status'] ??
            data['payment_status'] ??
            data['status'] ??
            '')
        .toString()
        .toLowerCase();
    final quantity = data['quantity'] ?? data['ticket_count'];
    final reference = data['registration_reference'] ??
        data['ticket_reference'] ??
        data['reference'];
    if (status.isNotEmpty) result['status'] = status;
    if (quantity != null) result['quantity'] = quantity.toString();
    if (reference != null && reference.toString().trim().isNotEmpty) {
      result['reference'] = reference.toString();
    }
    return result;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(
          leading:
              const ConsumerBackButton(fallbackLocation: '/events/catalogue'),
          title: const Text('Free event registration'),
        ),
        body: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Text(widget.eventTitle == null
                ? 'An invitation token is optional for public free registration. Enter one if your organiser provided it.'
                : 'Enter the invitation token for ${widget.eventTitle} · ${widget.categoryName ?? 'Complimentary ticket'}.'),
            const SizedBox(height: 16),
            if (widget.eventId == null)
              TextField(
                controller: _eventId,
                onChanged: (_) => _idempotencyKey = null,
                decoration: const InputDecoration(labelText: 'Event ID'),
              ),
            if (widget.categoryId == null)
              TextField(
                controller: _categoryId,
                onChanged: (_) => _idempotencyKey = null,
                decoration:
                    const InputDecoration(labelText: 'Ticket category ID'),
              ),
            TextField(
              controller: _invitation,
              onChanged: (_) => _idempotencyKey = null,
              obscureText: true,
              autocorrect: false,
              enableSuggestions: false,
              decoration: const InputDecoration(
                labelText: 'Invitation token',
              ),
            ),
            if (widget.eventDays.isNotEmpty) ...[
              const SizedBox(height: 12),
              Text(
                widget.ticketingMode == 'separate_days'
                    ? 'Select event dates'
                    : 'Scheduled dates',
                style: Theme.of(context).textTheme.titleMedium,
              ),
              for (final day in widget.eventDays)
                if (widget.ticketingMode == 'separate_days')
                  CheckboxListTile(
                    contentPadding: EdgeInsets.zero,
                    value: _selectedDays.contains(day['id']?.toString()),
                    title: Text(day['local_date']?.toString() ?? ''),
                    onChanged: _busy
                        ? null
                        : (value) => setState(() {
                              final id = day['id']?.toString();
                              if (id == null) return;
                              value == true
                                  ? _selectedDays.add(id)
                                  : _selectedDays.remove(id);
                              _idempotencyKey = null;
                            }),
                  )
                else
                  ListTile(
                    dense: true,
                    leading: const Icon(Icons.event_outlined),
                    title: Text(day['local_date']?.toString() ?? ''),
                  ),
            ],
            const SizedBox(height: 16),
            FilledButton(
              onPressed: _busy ||
                      (widget.ticketingMode == 'separate_days' &&
                          _selectedDays.isEmpty)
                  ? null
                  : _register,
              child: Text(_busy
                  ? 'Registering…'
                  : widget.eventId == null
                      ? 'Register for free'
                      : 'Redeem invitation'),
            ),
            if (_message != null) ...[
              const SizedBox(height: 12),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                    color: AppColors.errorBg,
                    borderRadius: BorderRadius.circular(12)),
                child: Text(_message!,
                    style: const TextStyle(color: AppColors.error)),
              ),
            ],
          ],
        ),
      );
}
