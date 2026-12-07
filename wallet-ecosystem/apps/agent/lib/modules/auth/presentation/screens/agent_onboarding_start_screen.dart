import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:wallet_agent/core/api/api_client.dart';
import 'package:wallet_agent/core/theme/design_tokens.dart';
import 'package:wallet_agent/shared/widgets/offline_banner.dart';
import 'package:wallet_agent/shared/widgets/primary_button.dart';

/// Verification and PIN setup for an Agent applicant initiated by an
/// administrator. The Admin captures profile/address data; the applicant
/// proves control of their phone and creates their own PIN here.
class AgentOnboardingStartScreen extends ConsumerStatefulWidget {
  const AgentOnboardingStartScreen({super.key});

  @override
  ConsumerState<AgentOnboardingStartScreen> createState() =>
      _AgentOnboardingStartScreenState();
}

class _AgentOnboardingStartScreenState
    extends ConsumerState<AgentOnboardingStartScreen> {
  final _phone = TextEditingController();
  final _otp = TextEditingController();
  final _pin = TextEditingController();
  final _confirmPin = TextEditingController();
  final _dio = createDio(null);
  String? _challengeId;
  String? _error;
  bool _busy = false;
  int _step = 0;

  @override
  void dispose() {
    _phone.dispose();
    _otp.dispose();
    _pin.dispose();
    _confirmPin.dispose();
    _dio.close();
    super.dispose();
  }

  String? get _normalizedPhone {
    var digits = _phone.text.replaceAll(RegExp(r'\D'), '');
    if (digits.startsWith('267')) digits = digits.substring(3);
    if (digits.length != 8) return null;
    return '+267$digits';
  }

  Future<void> _requestCode() async {
    if (_normalizedPhone == null) {
      setState(() => _error = 'Enter the 8-digit phone number used by Admin.');
      return;
    }
    await _run(() async {
      final response = await _dio.post<Map<String, dynamic>>(
        '/v1/agent/auth/onboarding/initiate',
        data: {'phone': _normalizedPhone},
      );
      final payload = response.data?['data'] as Map<String, dynamic>?;
      final id = payload?['otp_reference'] as String?;
      if (id == null || id.isEmpty) {
        throw const FormatException('Verification could not be started.');
      }
      _challengeId = id;
      _otp.clear();
      _step = 1;
    });
  }

  Future<void> _verifyCode() async {
    if (_pin.text.length != 6 || _pin.text != _confirmPin.text) {
      setState(() => _error = 'Enter and confirm the same 6-digit PIN.');
      return;
    }
    if (_challengeId == null || _otp.text.trim().length != 6) {
      setState(() =>
          _error = 'Enter the 6-digit verification code sent to your phone.');
      return;
    }
    await _run(() async {
      final response = await _dio.post<Map<String, dynamic>>(
        '/v1/auth/otp/verify',
        data: {'challenge_id': _challengeId, 'otp': _otp.text.trim()},
      );
      final body = response.data?['data'] as Map<String, dynamic>?;
      final token = body?['setup_token'] as String?;
      if (token == null || token.isEmpty) {
        throw const FormatException(
            'Verification did not return a PIN setup session.');
      }
      await _dio.post<void>(
        '/v1/auth/pin/set',
        data: {'pin': _pin.text},
        options: Options(headers: {'X-Setup-Token': token}),
      );
      _step = 2;
    });
  }

  Future<void> _run(Future<void> Function() action) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
    } on DioException catch (e) {
      final response = e.response?.data;
      final envelope = response is Map<String, dynamic>
          ? response['error'] as Map<String, dynamic>?
          : null;
      setState(() => _error = envelope?['message'] as String? ??
          'We could not complete this step. Check the details and try again.');
    } on FormatException catch (e) {
      setState(() => _error = e.message);
    } catch (_) {
      setState(
          () => _error = 'We could not complete this step. Please try again.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        leading: IconButton(
          tooltip: 'Back to sign in',
          onPressed: () => context.go('/login'),
          icon: const Icon(Icons.arrow_back),
        ),
        title: const Text('Complete Agent onboarding'),
      ),
      body: SafeArea(
        child: Column(
          children: [
            const OfflineBanner(),
            Expanded(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(AppSpacing.lg),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      _step == 0
                          ? 'Verify your phone'
                          : _step == 1
                              ? 'Create your PIN'
                              : 'PIN created',
                      style: Theme.of(context).textTheme.headlineLarge,
                    ),
                    const SizedBox(height: AppSpacing.sm),
                    Text(
                      _step == 0
                          ? 'Enter the phone number registered by your administrator. We will send a one-time verification code.'
                          : _step == 1
                              ? 'Your PIN protects your Agent account. Keep it private.'
                              : 'Your account setup is complete. Sign in with your phone number and new PIN to check your application status.',
                      style: AppTypography.bodyMedium.copyWith(
                        color: AppColors.onSurfaceVariant,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xl),
                    if (_step == 0) ...[
                      TextField(
                        controller: _phone,
                        keyboardType: TextInputType.phone,
                        decoration: const InputDecoration(
                          labelText: 'Phone number',
                          prefixText: '+267 ',
                          hintText: '71000002',
                          prefixIcon: Icon(Icons.phone_outlined),
                        ),
                      ),
                    ] else if (_step == 1) ...[
                      Text('Code sent to ${_normalizedPhone ?? ''}',
                          style: AppTypography.bodyMedium),
                      const SizedBox(height: AppSpacing.md),
                      TextField(
                        controller: _otp,
                        keyboardType: TextInputType.number,
                        maxLength: 6,
                        decoration: const InputDecoration(
                          labelText: 'Verification code',
                          prefixIcon: Icon(Icons.verified_user_outlined),
                        ),
                      ),
                      Align(
                        alignment: Alignment.centerRight,
                        child: TextButton(
                          onPressed: _busy ? null : _requestCode,
                          child: const Text('Resend code'),
                        ),
                      ),
                      const SizedBox(height: AppSpacing.md),
                      TextField(
                        controller: _pin,
                        keyboardType: TextInputType.number,
                        obscureText: true,
                        maxLength: 6,
                        decoration: const InputDecoration(
                          labelText: 'Create 6-digit PIN',
                          prefixIcon: Icon(Icons.lock_outline),
                        ),
                      ),
                      const SizedBox(height: AppSpacing.md),
                      TextField(
                        controller: _confirmPin,
                        keyboardType: TextInputType.number,
                        obscureText: true,
                        maxLength: 6,
                        decoration: const InputDecoration(
                          labelText: 'Confirm PIN',
                          prefixIcon: Icon(Icons.lock_reset_outlined),
                        ),
                      ),
                    ],
                    if (_error != null) ...[
                      const SizedBox(height: AppSpacing.sm),
                      Semantics(
                        liveRegion: true,
                        child: Text(_error!,
                            style: const TextStyle(color: AppColors.error)),
                      ),
                    ],
                    const SizedBox(height: AppSpacing.xl),
                    if (_step < 2)
                      PrimaryButton(
                        label: _step == 0
                            ? 'Send verification code'
                            : 'Verify and create PIN',
                        isLoading: _busy,
                        onPressed: _step == 0 ? _requestCode : _verifyCode,
                      )
                    else
                      PrimaryButton(
                        label: 'Go to Agent sign in',
                        isLoading: false,
                        onPressed: () => context.go('/login'),
                      ),
                    if (_step == 1)
                      Center(
                        child: TextButton(
                          onPressed:
                              _busy ? null : () => setState(() => _step = 0),
                          child: const Text('Use a different phone number'),
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
