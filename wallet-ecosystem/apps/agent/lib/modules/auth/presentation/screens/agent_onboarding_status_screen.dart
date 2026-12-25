import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:uuid/uuid.dart';
import 'package:wallet_agent/core/api/api_client.dart';
import 'package:wallet_agent/core/theme/design_tokens.dart';
import 'package:wallet_agent/modules/auth/presentation/auth_providers.dart';

/// Restricted applicant landing page. It exposes only the existing application
/// document and verification actions until an Admin reviewer approves access.
class AgentOnboardingStatusScreen extends ConsumerStatefulWidget {
  const AgentOnboardingStatusScreen({super.key});

  @override
  ConsumerState<AgentOnboardingStatusScreen> createState() =>
      _AgentOnboardingStatusScreenState();
}

class _AgentOnboardingStatusScreenState
    extends ConsumerState<AgentOnboardingStatusScreen> {
  final _dio = createDio(null);
  final _picker = ImagePicker();
  Map<String, dynamic>? _application;
  String? _error;
  bool _loading = true;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _dio.close();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final response =
          await _dio.get<Map<String, dynamic>>('/v1/agent-applications/me');
      final data = response.data?['data'] as Map<String, dynamic>?;
      if (data == null) {
        throw const FormatException('Application details are unavailable.');
      }
      if (mounted) setState(() => _application = data);
    } on DioException catch (e) {
      if (mounted) setState(() => _error = _message(e));
    } on FormatException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _uploadNationalId() async {
    final applicationId = _application?['id'] as String?;
    if (applicationId == null) return;
    final file =
        await _picker.pickImage(source: ImageSource.gallery, imageQuality: 85);
    if (file == null) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final bytes = await file.readAsBytes();
      final form = FormData.fromMap({
        'document_type': 'national_id',
        'file': MultipartFile.fromBytes(bytes, filename: file.name),
      });
      await _dio.post<void>(
        '/v1/agent-applications/$applicationId/documents',
        data: form,
        options: Options(headers: {'Idempotency-Key': const Uuid().v4()}),
      );
      await _load();
    } on DioException catch (e) {
      setState(() => _error = _message(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _submitForVerification() async {
    final applicationId = _application?['id'] as String?;
    if (applicationId == null) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await _dio.post<void>(
        '/v1/agent-applications/$applicationId/kyc',
        options: Options(headers: {'Idempotency-Key': const Uuid().v4()}),
      );
      await _load();
    } on DioException catch (e) {
      setState(() => _error = _message(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  String _message(DioException exception) {
    final body = exception.response?.data;
    final error = body is Map<String, dynamic>
        ? body['error'] as Map<String, dynamic>?
        : null;
    return error?['message'] as String? ??
        'Application status could not be loaded. Please retry.';
  }

  String _humanize(String value) => value
      .split('_')
      .map((part) =>
          part.isEmpty ? part : '${part[0].toUpperCase()}${part.substring(1)}')
      .join(' ');

  bool get _hasNationalId =>
      ((_application?['documents'] as List<dynamic>?) ?? [])
          .whereType<Map<String, dynamic>>()
          .any((item) =>
              item['document_type'] == 'national_id' &&
              ['pending_review', 'accepted'].contains(item['status']));

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(authNotifierProvider);
    final status = (_application?['status'] as String?) ?? 'in_progress';
    final kyc = _application?['kyc_result'] as String? ?? 'pending';
    final canSubmit = ['draft', 'in_progress', 'submitted'].contains(status);
    return Scaffold(
      appBar: AppBar(
        automaticallyImplyLeading: false,
        title: const Text('Agent application'),
        actions: [
          IconButton(
              tooltip: 'Refresh status',
              onPressed: _loading ? null : _load,
              icon: const Icon(Icons.refresh)),
          TextButton(
              onPressed: () => ref.read(authNotifierProvider.notifier).logout(),
              child: const Text('Sign out')),
        ],
      ),
      body: SafeArea(
        child: _loading
            ? const Center(
                child: CircularProgressIndicator(
                    semanticsLabel: 'Loading application status'))
            : RefreshIndicator(
                onRefresh: _load,
                child: ListView(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  children: [
                    const CircleAvatar(
                      radius: 32,
                      backgroundColor: AppColors.secondary,
                      child: Icon(Icons.badge_outlined,
                          color: AppColors.primaryLight,
                          size: 32),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    Text('Your Agent application',
                        style: Theme.of(context).textTheme.headlineLarge),
                    const SizedBox(height: AppSpacing.sm),
                    Text('Signed in as ${state.agent?.fullName ?? 'Applicant'}',
                        style: AppTypography.bodyMedium.copyWith(
                            color: Theme.of(context)
                                .colorScheme
                                .onSurfaceVariant)),
                    const SizedBox(height: AppSpacing.lg),
                    Card(
                      child: ListTile(
                        leading: const Icon(Icons.pending_actions_outlined,
                            color: AppColors.warning),
                        title: const Text('Application status'),
                        subtitle: Text(_humanize(status)),
                        trailing: Text(_humanize(kyc),
                            style: Theme.of(context).textTheme.labelMedium),
                      ),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    Text(
                      status == 'approved'
                          ? 'Your application is approved. Sign in again to open Agent services.'
                          : 'Your operational Agent access stays restricted until identity checks and an authorised reviewer complete approval.',
                      style: AppTypography.bodyMedium,
                    ),
                    if (canSubmit) ...[
                      const SizedBox(height: AppSpacing.xl),
                      Text('Identity document',
                          style: Theme.of(context).textTheme.titleMedium),
                      const SizedBox(height: AppSpacing.xs),
                      Text(
                          _hasNationalId
                              ? 'Identity document received.'
                              : 'Upload a clear image of the identity document provided to your administrator.',
                          style: AppTypography.bodyMedium.copyWith(
                              color: Theme.of(context)
                                  .colorScheme
                                  .onSurfaceVariant)),
                      const SizedBox(height: AppSpacing.md),
                      OutlinedButton.icon(
                        onPressed: _busy ? null : _uploadNationalId,
                        icon: const Icon(Icons.upload_file_outlined),
                        label: Text(_hasNationalId
                            ? 'Replace identity document'
                            : 'Upload identity document'),
                      ),
                      const SizedBox(height: AppSpacing.md),
                      FilledButton.icon(
                        onPressed: _busy || !_hasNationalId
                            ? null
                            : _submitForVerification,
                        icon: const Icon(Icons.verified_user_outlined),
                        label: Text(_busy
                            ? 'Submitting…'
                            : 'Submit for identity review'),
                      ),
                    ],
                    if (status == 'kyc_passed' || status == 'under_review') ...[
                      const SizedBox(height: AppSpacing.lg),
                      const ListTile(
                        contentPadding: EdgeInsets.zero,
                        leading:
                            Icon(Icons.hourglass_top, color: AppColors.info),
                        title: Text('Awaiting authorised approval'),
                        subtitle: Text(
                            'You will be able to use Agent services after the review decision.'),
                      ),
                    ],
                    if (status == 'rejected' || status == 'kyc_failed') ...[
                      const SizedBox(height: AppSpacing.lg),
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        leading: const Icon(Icons.info_outline,
                            color: AppColors.error),
                        title: const Text('Action required'),
                        subtitle: Text(
                            (_application?['rejection_reason'] as String?) ??
                                'Contact the support team for next steps.'),
                      ),
                    ],
                    if (_error != null) ...[
                      const SizedBox(height: AppSpacing.md),
                      Semantics(
                          liveRegion: true,
                          child: Text(_error!,
                              style: const TextStyle(color: AppColors.error))),
                      TextButton(
                          onPressed: _load, child: const Text('Try again')),
                    ],
                    if (_busy)
                      const Padding(
                          padding: EdgeInsets.only(top: AppSpacing.md),
                          child: LinearProgressIndicator()),
                  ],
                ),
              ),
      ),
    );
  }
}
