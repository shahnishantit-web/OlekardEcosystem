import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../profile_providers.dart';
import '../../domain/entities/profile.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/primary_button.dart';
import '../../../../shared/widgets/geographic_address_fields.dart';
import '../../../../core/di/providers.dart';

class EditProfileScreen extends ConsumerStatefulWidget {
  const EditProfileScreen({super.key});

  @override
  ConsumerState<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends ConsumerState<EditProfileScreen> {
  final _firstNameCtrl = TextEditingController();
  final _lastNameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _formKey = GlobalKey<FormState>();
  final _addressFormKey = GlobalKey<FormState>();
  final _addressKey = GlobalKey<GeographicAddressFieldsState>();
  Map<String, dynamic>? _existingAddress;
  bool _isLoading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final profile = await ref.read(profileProvider.future);
      try {
        _existingAddress =
            await ref.read(profileRepositoryProvider).getAddress();
      } catch (_) {
        // Keep older API deployments editable when they do not expose address reads.
      }
      if (!mounted) return;
      _firstNameCtrl.text = profile.firstName;
      _lastNameCtrl.text = profile.lastName;
      _phoneCtrl.text = profile.phoneNumber ?? '';
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  void dispose() {
    _firstNameCtrl.dispose();
    _lastNameCtrl.dispose();
    _phoneCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Edit Profile')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Form(
              key: _formKey,
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    TextFormField(
                      controller: _firstNameCtrl,
                      validator: _requiredName,
                      decoration:
                          const InputDecoration(labelText: 'First Name'),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    TextFormField(
                      controller: _lastNameCtrl,
                      validator: _requiredName,
                      decoration: const InputDecoration(labelText: 'Last Name'),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    TextFormField(
                      controller: _phoneCtrl,
                      readOnly: true,
                      keyboardType: TextInputType.phone,
                      decoration: const InputDecoration(
                          labelText: 'Phone Number',
                          helperText: 'Phone changes require verification.'),
                    ),
                  ]),
            ),
            const SizedBox(height: AppSpacing.lg),
            const Text('Address', style: AppTypography.headline),
            const SizedBox(height: AppSpacing.md),
            Form(
              key: _addressFormKey,
              child: GeographicAddressFields(
                key: _addressKey,
                dio: ref.read(apiClientProvider).dio,
                initialAddress: _existingAddress,
              ),
            ),
            if (_error != null) ...[
              const SizedBox(height: AppSpacing.sm),
              Text(_error!, style: const TextStyle(color: AppColors.error)),
            ],
            const SizedBox(height: AppSpacing.lg),
            PrimaryButton(
              label: 'Save Changes',
              isLoading: _isLoading,
              onPressed: _save,
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _save() async {
    if (_isLoading) return;
    final profileValid = _formKey.currentState?.validate() ?? false;
    final addressFormValid = _addressFormKey.currentState?.validate() ?? false;
    final addressState = _addressKey.currentState;
    final addressValid = addressState?.validate() ?? false;
    final address = addressState?.address;
    if (!profileValid ||
        !addressFormValid ||
        !addressValid ||
        address == null) {
      setState(
          () => _error = 'Complete your profile and address before saving.');
      return;
    }
    setState(() {
      _isLoading = true;
      _error = null;
    });
    String? profileMessage;
    try {
      profileMessage = await ref.read(profileRepositoryProvider).updateProfile(
            UpdateProfileRequest(
              firstName: _firstNameCtrl.text.trim(),
              lastName: _lastNameCtrl.text.trim(),
            ),
          );
      final addressMessage =
          await ref.read(profileRepositoryProvider).updateAddress(address);
      ref.invalidate(profileProvider);
      if (mounted) {
        final messenger = ScaffoldMessenger.of(context);
        Navigator.of(context).pop();
        messenger.showSnackBar(SnackBar(
          content: Text('$profileMessage $addressMessage'),
        ));
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = profileMessage == null
            ? e.toString()
            : '$profileMessage Address could not be saved: $e');
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  String? _requiredName(String? value) =>
      value == null || value.trim().isEmpty ? 'Name is required' : null;
}
