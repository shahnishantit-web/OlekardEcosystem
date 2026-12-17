import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_payment/shared_payment.dart';
import 'package:uuid/uuid.dart';

String _funeralAgentCaseStatusLine(Map<String, dynamic> row) {
  final status = (row['status'] ?? 'unknown').toString().replaceAll('_', ' ');
  final payout = row['payout_status'];
  final payoutLabel = payout == 'settlement_pending'
      ? ' · Settlement pending'
      : payout == 'settlement_follow_up'
          ? ' · Settlement needs follow-up'
          : payout == 'settled'
              ? ' · Settlement completed'
              : '';
  final reason = row['decision_reason'];
  return '$status$payoutLabel${reason == null ? '' : ' · $reason'}';
}

class AgentFuneralCasesScreen extends ConsumerStatefulWidget {
  const AgentFuneralCasesScreen({super.key});
  @override
  ConsumerState<AgentFuneralCasesScreen> createState() =>
      _AgentFuneralCasesScreenState();
}

class _AgentFuneralCasesScreenState
    extends ConsumerState<AgentFuneralCasesScreen> {
  List<Map<String, dynamic>> _communities = [];
  List<Map<String, dynamic>> _cases = [];
  List<Map<String, dynamic>> _customerCandidates = [];
  String? _communityId;
  String? _applicantId;
  Timer? _candidateTimer;
  String? _error;
  bool _loading = true;
  bool _saving = false;
  final _applicant = TextEditingController(),
      _summary = TextEditingController(),
      _description = TextEditingController(),
      _contact = TextEditingController(),
      _evidence = TextEditingController();
  bool _consent = false;
  String? _resubmitId;
  Dio get _dio => ref.read(httpClientProvider);
  final _uuid = const Uuid();
  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _applicant.dispose();
    _summary.dispose();
    _description.dispose();
    _contact.dispose();
    _evidence.dispose();
    _candidateTimer?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final responses = await Future.wait([
        _dio.get<Object?>('/api/v1/community/funeral/agent/communities'),
        _dio.get<Object?>('/api/v1/community/funeral/agent/my-cases')
      ]);
      final comm = (responses[0].data as Map)['data'] as List? ?? const [];
      final cases = (responses[1].data as Map)['data'] as List? ?? const [];
      if (!mounted) return;
      setState(() {
        _communities = comm
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _cases = cases
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _communityId ??= comm.isEmpty ? null : comm.first['id']?.toString();
        _error = null;
      });
    } on DioException catch (e) {
      if (mounted) {
        setState(() => _error = e.response?.data is Map
            ? (e.response?.data as Map)['message']?.toString() ??
                'Unable to load assigned Funeral Assistance cases.'
            : 'Unable to load assigned Funeral Assistance cases.');
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _submit() async {
    if (_communityId == null ||
        (_resubmitId == null && _applicantId == null) ||
        _summary.text.trim().isEmpty ||
        _description.text.trim().isEmpty ||
        _contact.text.trim().isEmpty ||
        _evidence.text.trim().isEmpty ||
        !_consent) {
      setState(() => _error =
          'Select the community, enter the customer applicant and complete all case details and consent.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final body = {
        'community_id': _communityId,
        'applicant_id': _applicantId,
        'beneficiary_id': _applicantId,
        'summary': _summary.text.trim(),
        'public_description': _description.text.trim(),
        'family_contact': _contact.text.trim(),
        'evidence_reference': _evidence.text.trim(),
        'consent': true,
        'currency_code': 'BWP'
      };
      final path = _resubmitId == null
          ? '/api/v1/community/funeral/cases/agent'
          : '/api/v1/community/funeral/cases/$_resubmitId/resubmit';
      if (_resubmitId == null) {
        await _dio.post<Object?>(path,
            data: body,
            options: Options(headers: {'Idempotency-Key': _uuid.v4()}));
      } else {
        body.remove('community_id');
        body.remove('applicant_id');
        body.remove('beneficiary_id');
        await _dio.patch<Object?>(path,
            data: body,
            options: Options(headers: {'Idempotency-Key': _uuid.v4()}));
      }
      if (!mounted) return;
      _applicant.clear();
      _candidateTimer?.cancel();
      _summary.clear();
      _description.clear();
      _contact.clear();
      _evidence.clear();
      setState(() {
        _consent = false;
        _resubmitId = null;
        _applicantId = null;
        _customerCandidates = [];
      });
      await _load();
    } on DioException catch (e) {
      if (mounted) {
        setState(() => _error = e.response?.data is Map
            ? (e.response?.data as Map)['message']?.toString() ??
                'Could not submit this case. Verify the customer location and your community assignment.'
            : 'Could not submit this case.');
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  void _searchApplicants(String query) {
    _candidateTimer?.cancel();
    setState(() {
      _applicantId = null;
      _customerCandidates = [];
    });
    if (_communityId == null || query.trim().length < 2) return;
    final communityId = _communityId!;
    final search = query.trim();
    _candidateTimer = Timer(const Duration(milliseconds: 300), () async {
      try {
        final response = await _dio.get<Object?>(
          '/api/v1/community/funeral/agent/communities/${Uri.encodeComponent(communityId)}/customer-candidates',
          queryParameters: {'q': search},
        );
        final rows = (response.data as Map)['data'] as List? ?? const [];
        if (!mounted ||
            _communityId != communityId ||
            _applicant.text.trim() != search) {
          return;
        }
        setState(() => _customerCandidates = rows
            .whereType<Map>()
            .map((row) => Map<String, dynamic>.from(row))
            .toList());
      } on DioException {
        if (mounted) setState(() => _customerCandidates = []);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
        appBar: AppBar(title: const Text('Funeral Assistance')),
        body: _loading
            ? const Center(child: CircularProgressIndicator())
            : RefreshIndicator(
                onRefresh: _load,
                child: ListView(padding: const EdgeInsets.all(16), children: [
                  Text('Assigned community cases',
                      style: Theme.of(context).textTheme.titleLarge),
                  const SizedBox(height: 8),
                  DropdownButtonFormField<String>(
                      initialValue: _communityId,
                      decoration: const InputDecoration(labelText: 'Community'),
                      items: _communities
                          .map((c) => DropdownMenuItem(
                              value: c['id'].toString(),
                              child: Text(c['display_name']?.toString() ??
                                  'Community')))
                          .toList(),
                      onChanged: (id) => setState(() {
                            _candidateTimer?.cancel();
                            _communityId = id;
                            _applicantId = null;
                            _applicant.clear();
                            _customerCandidates = [];
                          })),
                  const SizedBox(height: 12),
                  if (_error != null)
                    Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: Text(_error!,
                            style: TextStyle(
                                color: Theme.of(context).colorScheme.error))),
                  if (_resubmitId == null) ...[
                    TextField(
                        controller: _applicant,
                        onChanged: _searchApplicants,
                        decoration: const InputDecoration(
                            labelText:
                                'Find customer by name, email, or phone')),
                    DropdownButtonFormField<String>(
                        key: ValueKey<String>(
                            'community-$_communityId-query-${_applicant.text}'),
                        initialValue: _applicantId,
                        decoration: const InputDecoration(
                            labelText: 'Select verified City/Town customer'),
                        items: _customerCandidates
                            .map((customer) => DropdownMenuItem(
                                value: customer['id']?.toString(),
                                child: Text(
                                    '${customer['display_name']} · ${customer['phone_masked']}')))
                            .toList(),
                        onChanged: (id) => setState(() => _applicantId = id)),
                  ],
                  TextField(
                      controller: _summary,
                      decoration:
                          const InputDecoration(labelText: 'Case summary')),
                  TextField(
                      controller: _description,
                      maxLines: 3,
                      decoration: const InputDecoration(
                          labelText: 'Public case description')),
                  TextField(
                      controller: _contact,
                      decoration: const InputDecoration(
                          labelText: 'Private family contact')),
                  TextField(
                      controller: _evidence,
                      decoration: const InputDecoration(
                          labelText: 'Evidence reference')),
                  CheckboxListTile(
                      value: _consent,
                      onChanged: (v) => setState(() => _consent = v ?? false),
                      title: const Text(
                          'Family consented to share this case information')),
                  FilledButton(
                      onPressed: _saving ? null : _submit,
                      child: Text(_saving
                          ? 'Submitting…'
                          : _resubmitId == null
                              ? 'Submit case for review'
                              : 'Resubmit corrected case')),
                  const SizedBox(height: 20),
                  Text('Cases you submitted',
                      style: Theme.of(context).textTheme.titleMedium),
                  for (final item in _cases)
                    Card(
                        child: ListTile(
                            title: Text(item['summary']?.toString() ??
                                'Funeral Assistance case'),
                            subtitle: Text(
                                _funeralAgentCaseStatusLine(item)),
                            trailing: item['status'] == 'returned_for_changes'
                                ? TextButton(
                                    onPressed: () {
                                      setState(() =>
                                          _resubmitId = item['id']?.toString());
                                      _summary.text =
                                          item['summary']?.toString() ?? '';
                                      _description.text =
                                          item['public_description']
                                                  ?.toString() ??
                                              '';
                                      _contact.text =
                                          item['family_contact']?.toString() ??
                                              '';
                                      _evidence.text =
                                          item['evidence_reference']
                                                  ?.toString() ??
                                              '';
                                      _applicant.clear();
                                      _applicantId = item['applicant_actor_id']
                                          ?.toString();
                                    },
                                    child: const Text('Correct'))
                                : null))
                ])));
  }
}
