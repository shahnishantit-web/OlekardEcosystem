import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/di/providers.dart';
import '../../../../core/security/screenshot_guard.dart';
import '../../../../core/security/secure_storage_service.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../auth/presentation/auth_providers.dart';
import '../../../../shared/widgets/pin_pad_widget.dart';

enum _Step { current, newPin }

class ChangePinScreen extends ConsumerStatefulWidget {
  final bool forceChange;

  const ChangePinScreen({super.key, this.forceChange = false});

  @override
  ConsumerState<ChangePinScreen> createState() => _ChangePinScreenState();
}

class _ChangePinScreenState extends ConsumerState<ChangePinScreen> {
  _Step _step = _Step.current;
  String? _currentPin;
  String? _newPin;
  final _newPinController = TextEditingController();
  final _confirmPinController = TextEditingController();
  bool _obscureNewPin = true;
  bool _obscureConfirmPin = true;
  bool _isLoading = false;
  String? _error;
  final _guard = ScreenshotGuard();

  @override
  void initState() {
    super.initState();
    _guard.enable();
  }

  @override
  void dispose() {
    _guard.disable();
    _newPinController.dispose();
    _confirmPinController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final (title, subtitle) = switch (_step) {
      _Step.current => (
          widget.forceChange ? 'Temporary PIN' : 'Current PIN',
          widget.forceChange
              ? 'Enter the temporary PIN provided for your account setup.'
              : 'Enter your current 6-digit PIN'
        ),
      _Step.newPin => ('Set a new PIN', 'Create a private 6-digit PIN.'),
    };

    return PopScope(
      canPop: !widget.forceChange,
      child: Scaffold(
        appBar: AppBar(
            title: Text(
                widget.forceChange ? 'Secure your account' : 'Change PIN')),
        body: SafeArea(
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: ListView(
                padding: const EdgeInsets.fromLTRB(24, 20, 24, 28),
                children: [
                  CircleAvatar(
                    radius: 34,
                    backgroundColor:
                        AppColors.primaryLight,
                    child: Icon(
                      widget.forceChange
                          ? Icons.shield_outlined
                          : Icons.lock_reset_rounded,
                      color: AppColors.primary,
                      size: 32,
                    ),
                  ),
                  const SizedBox(height: 22),
                  Text(title,
                      style: Theme.of(context).textTheme.headlineSmall,
                      textAlign: TextAlign.center),
                  const SizedBox(height: 8),
                  Text(subtitle,
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                            color:
                                AppColors.textSecondary,
                          ),
                      textAlign: TextAlign.center),
                  const SizedBox(height: 24),
                  if (_step == _Step.current)
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(12, 20, 12, 18),
                        child: _isLoading
                            ? const Padding(
                                padding: EdgeInsets.all(40),
                                child:
                                    Center(child: CircularProgressIndicator()),
                              )
                            : PinPadWidget(onCompleted: _handlePin),
                      ),
                    )
                  else ...[
                    TextField(
                      controller: _newPinController,
                      enabled: !_isLoading,
                      keyboardType: TextInputType.number,
                      textInputAction: TextInputAction.next,
                      obscureText: _obscureNewPin,
                      maxLength: 6,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                      decoration: InputDecoration(
                        labelText: 'New PIN',
                        hintText: 'Enter 6-digit PIN',
                        prefixIcon: const Icon(Icons.lock_outline_rounded),
                        suffixIcon: IconButton(
                          tooltip: _obscureNewPin ? 'Show PIN' : 'Hide PIN',
                          onPressed: () =>
                              setState(() => _obscureNewPin = !_obscureNewPin),
                          icon: Icon(_obscureNewPin
                              ? Icons.visibility_outlined
                              : Icons.visibility_off_outlined),
                        ),
                        counterText: '',
                      ),
                      onChanged: (_) => setState(() => _error = null),
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: _confirmPinController,
                      enabled: !_isLoading,
                      keyboardType: TextInputType.number,
                      textInputAction: TextInputAction.done,
                      obscureText: _obscureConfirmPin,
                      maxLength: 6,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                      decoration: InputDecoration(
                        labelText: 'Confirm new PIN',
                        hintText: 'Enter PIN again',
                        prefixIcon: const Icon(Icons.lock_outline_rounded),
                        suffixIcon: IconButton(
                          tooltip: _obscureConfirmPin ? 'Show PIN' : 'Hide PIN',
                          onPressed: () => setState(
                              () => _obscureConfirmPin = !_obscureConfirmPin),
                          icon: Icon(_obscureConfirmPin
                              ? Icons.visibility_outlined
                              : Icons.visibility_off_outlined),
                        ),
                        counterText: '',
                      ),
                      onChanged: (_) => setState(() => _error = null),
                      onSubmitted: (_) => _submitChange(),
                    ),
                    const SizedBox(height: 12),
                    _requirement(
                      'Use exactly 6 digits',
                      _newPinController.text.length == 6,
                    ),
                    const SizedBox(height: 8),
                    _requirement(
                      'PIN entries match',
                      _newPinController.text.isNotEmpty &&
                          _newPinController.text == _confirmPinController.text,
                    ),
                    const SizedBox(height: 20),
                    FilledButton(
                      onPressed: _isLoading ? null : _submitChange,
                      child: _isLoading
                          ? const SizedBox(
                              width: 22,
                              height: 22,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: Colors.white,
                              ),
                            )
                          : Text(widget.forceChange ? 'Set PIN' : 'Update PIN'),
                    ),
                  ],
                  if (_error != null) ...[
                    const SizedBox(height: AppSpacing.md),
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: AppColors.errorBg,
                        borderRadius: BorderRadius.circular(AppRadii.tile),
                      ),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Icon(Icons.error_outline_rounded,
                              size: 20, color: AppColors.error),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(_error!,
                                style: const TextStyle(color: AppColors.error)),
                          ),
                        ],
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _handlePin(String pin) async {
    if (_step != _Step.current) return;
    setState(() {
      _currentPin = pin;
      _error = null;
      _step = _Step.newPin;
    });
  }

  Future<void> _submitChange() async {
    final newPin = _newPinController.text;
    if (newPin.length != 6) {
      setState(() => _error = 'Your new PIN must contain exactly 6 digits.');
      return;
    }
    if (newPin != _confirmPinController.text) {
      setState(() => _error = 'PINs do not match. Check both entries.');
      return;
    }
    _newPin = newPin;
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final dio = ref.read(apiClientProvider).dio;
      await dio.post('/v1/auth/pin/change', data: {
        'current_pin': _currentPin,
        'new_pin': _newPin,
      });
      final localPinHash = await ref.read(pinServiceProvider).hashPin(_newPin!);
      const storage = SecureStorageService();
      await storage.writePinHash(localPinHash);
      if (widget.forceChange) {
        await ref.read(authProvider.notifier).completeRequiredPinChange();
      }
      if (mounted) {
        if (widget.forceChange) {
          context.go('/home');
        } else {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('PIN changed successfully.')),
          );
          Navigator.of(context).pop();
        }
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _currentPin = null;
          _newPin = null;
          _error = e.toString();
          _step = _Step.current;
        });
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Widget _requirement(String label, bool met) => Row(
        children: [
          Icon(
            met ? Icons.check_circle_rounded : Icons.circle_outlined,
            size: 18,
            color: met
                ? AppColors.success
                : AppColors.textSecondary,
          ),
          const SizedBox(width: 8),
          Text(label,
              style: Theme.of(context).textTheme.bodySmall?.copyWith(
                    color: met
                        ? AppColors.success
                        : AppColors.textSecondary,
                  )),
        ],
      );
}
