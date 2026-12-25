import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/primary_button.dart';

class _Place {
  const _Place(this.id, this.name, this.level, this.code);
  final String id;
  final String name;
  final String level;
  final String code;

  factory _Place.fromJson(Map<String, dynamic> json) => _Place(
        json['id'] as String,
        json['display_name'] as String,
        json['level'] as String,
        json['code'] as String? ?? '',
      );
}

/// Captures the canonical customer locality at first use of Funeral Assistance.
class FuneralLocalityPrompt extends StatefulWidget {
  const FuneralLocalityPrompt(
      {super.key, required this.dio, required this.onSaved});
  final Dio dio;
  final VoidCallback onSaved;

  @override
  State<FuneralLocalityPrompt> createState() => _FuneralLocalityPromptState();
}

class _FuneralLocalityPromptState extends State<FuneralLocalityPrompt> {
  List<_Place> _countries = const [];
  List<_Place> _states = const [];
  List<_Place> _districts = const [];
  List<_Place> _cities = const [];
  String? _countryId;
  String? _stateId;
  String? _districtId;
  String? _cityId;
  bool _loading = true;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadCountries();
  }

  Future<List<_Place>> _children(String? parentId) async {
    final response = await widget.dio.get<Object?>(
      '/v1/identity/locations',
      queryParameters: parentId == null
          ? const {'level': 'country'}
          : {'parent_id': parentId},
    );
    final body = response.data;
    final data = body is Map ? body['data'] : null;
    if (data is! List) return const [];
    return data
        .whereType<Map>()
        .map((row) => _Place.fromJson(Map<String, dynamic>.from(row)))
        .toList();
  }

  Future<void> _loadCountries() async {
    try {
      final rows = await _children(null);
      if (mounted)
        setState(() {
          _countries = rows.where((p) => p.level == 'country').toList();
          _loading = false;
        });
    } catch (_) {
      if (mounted)
        setState(() {
          _loading = false;
          _error =
              'Could not load locations. Check your connection and try again.';
        });
    }
  }

  Future<void> _selectCountry(String? id) async {
    if (id == null) return;
    setState(() {
      _countryId = id;
      _stateId = null;
      _districtId = null;
      _cityId = null;
      _states = [];
      _districts = [];
      _cities = [];
      _loading = true;
      _error = null;
    });
    try {
      final children = await _children(id);
      if (!mounted) return;
      setState(() {
        _states = children.where((p) => p.level == 'state_province').toList();
        _districts = _states.isEmpty
            ? children.where((p) => p.level == 'district').toList()
            : [];
        _loading = false;
      });
    } catch (_) {
      if (mounted)
        setState(() {
          _loading = false;
          _error = 'Could not load divisions for that country.';
        });
    }
  }

  Future<void> _selectState(String? id) async {
    if (id == null) return;
    setState(() {
      _stateId = id;
      _districtId = null;
      _cityId = null;
      _districts = [];
      _cities = [];
      _loading = true;
      _error = null;
    });
    try {
      final children = await _children(id);
      if (mounted)
        setState(() {
          _districts = children.where((p) => p.level == 'district').toList();
          _loading = false;
        });
    } catch (_) {
      if (mounted)
        setState(() {
          _loading = false;
          _error = 'Could not load districts.';
        });
    }
  }

  Future<void> _selectDistrict(String? id) async {
    if (id == null) return;
    setState(() {
      _districtId = id;
      _cityId = null;
      _cities = [];
      _loading = true;
      _error = null;
    });
    try {
      final children = await _children(id);
      if (mounted)
        setState(() {
          _cities = children.where((p) => p.level == 'city').toList();
          _loading = false;
        });
    } catch (_) {
      if (mounted)
        setState(() {
          _loading = false;
          _error = 'Could not load localities.';
        });
    }
  }

  Future<void> _save() async {
    final country = _countries.where((p) => p.id == _countryId).firstOrNull;
    if (country == null || _districtId == null || _cityId == null) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await widget.dio.put('/v1/identity/profile/address', data: {
        'address': {
          'country_id': country.id,
          'state_province_id': _stateId,
          'district_id': _districtId,
          'city_id': _cityId,
        },
      });
      if (mounted) widget.onSaved();
    } on DioException catch (e) {
      final body = e.response?.data;
      final error = body is Map ? body['error'] : null;
      final message = error is Map ? error['message'] : null;
      if (mounted)
        setState(() {
          _saving = false;
          _error = message is String
              ? message
              : 'Could not save your locality. Please try again.';
        });
    } catch (_) {
      if (mounted)
        setState(() {
          _saving = false;
          _error = 'Could not save your locality. Please try again.';
        });
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading && _countries.isEmpty)
      return const Center(child: CircularProgressIndicator());
    return Card(
      margin: const EdgeInsets.all(AppSpacing.md),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child:
            Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          const Icon(Icons.location_on_outlined,
              color: AppColors.primary, size: 32),
          const SizedBox(height: AppSpacing.sm),
          Text('Choose your locality',
              style: Theme.of(context).textTheme.titleMedium,
              textAlign: TextAlign.center),
          const SizedBox(height: AppSpacing.xs),
          Text(
              'We use your city, town, or village to find the right community contributions. Your exact street address is not needed here.',
              style: Theme.of(context).textTheme.bodySmall,
              textAlign: TextAlign.center),
          const SizedBox(height: AppSpacing.md),
          _dropdown('Country', _countries, _countryId, _selectCountry),
          if (_states.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.sm),
            _dropdown('State / province', _states, _stateId, _selectState),
          ],
          if (_districts.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.sm),
            _dropdown(
                _countryCode == 'BW'
                    ? 'District / urban authority'
                    : 'District',
                _districts,
                _districtId,
                _selectDistrict),
          ],
          if (_cities.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.sm),
            _dropdown('City / town / village', _cities, _cityId,
                (id) => setState(() => _cityId = id)),
          ],
          if (_loading && _countries.isNotEmpty)
            const Padding(
                padding: EdgeInsets.all(8), child: LinearProgressIndicator()),
          if (_error != null)
            Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(_error!,
                    style: const TextStyle(color: AppColors.error),
                    textAlign: TextAlign.center)),
          const SizedBox(height: AppSpacing.md),
          PrimaryButton(
              label: _saving ? 'Saving…' : 'Save locality',
              isLoading: _saving,
              onPressed: _saving || _cityId == null ? null : _save),
        ]),
      ),
    );
  }

  String? get _countryCode =>
      _countries.where((p) => p.id == _countryId).firstOrNull?.code;

  Widget _dropdown(String label, List<_Place> items, String? value,
          ValueChanged<String?> onChanged) =>
      DropdownButtonFormField<String>(
        value: items.any((p) => p.id == value) ? value : null,
        decoration: InputDecoration(labelText: label),
        items: items
            .map((p) => DropdownMenuItem(
                value: p.id,
                child: Text(p.name, overflow: TextOverflow.ellipsis)))
            .toList(),
        onChanged: _saving ? null : onChanged,
      );
}
