import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:wallet_agent/core/theme/design_tokens.dart';

class GeographicAddressFields extends StatefulWidget {
  const GeographicAddressFields({super.key, required this.dio});
  final Dio dio;
  @override
  State<GeographicAddressFields> createState() =>
      GeographicAddressFieldsState();
}

class GeographicAddressFieldsState extends State<GeographicAddressFields> {
  final _line1 = TextEditingController(),
      _line2 = TextEditingController(),
      _postal = TextEditingController();
  List<Map<String, dynamic>> countries = [],
      states = [],
      districts = [],
      cities = [];
  String? countryId, stateId, districtId, cityId, error;
  bool loading = true;

  String get districtLabel {
    final country = countries.where((item) => item['id'] == countryId);
    return country.isNotEmpty &&
            country.first['code']?.toString().toUpperCase() == 'BW'
        ? 'Census district / urban authority (2022)'
        : 'District';
  }

  Map<String, dynamic>? get address => countryId == null ||
          (states.isNotEmpty && stateId == null) ||
          districtId == null ||
          cityId == null
      ? null
      : {
          'line_1': _line1.text.trim(),
          'line_2': _line2.text.trim(),
          'postal_code': _postal.text.trim(),
          'country_id': countryId,
          'state_province_id': stateId,
          'district_id': districtId,
          'city_id': cityId,
        };
  bool validate() =>
      _line1.text.trim().isNotEmpty &&
      countryId != null &&
      (states.isEmpty || stateId != null) &&
      districtId != null &&
      cityId != null;

  @override
  void initState() {
    super.initState();
    _load(null).then((rows) {
      if (mounted)
        setState(() {
          countries = rows;
          loading = false;
        });
    }).catchError((_) {
      if (mounted)
        setState(() {
          error =
              'Location catalogue unavailable. Check the connection and retry.';
          loading = false;
        });
    });
  }

  @override
  void dispose() {
    _line1.dispose();
    _line2.dispose();
    _postal.dispose();
    super.dispose();
  }

  Future<List<Map<String, dynamic>>> _load(String? parent) async {
    final res = await widget.dio.get('/v1/identity/locations',
        queryParameters: parent == null
            ? const {'level': 'country'}
            : {'parent_id': parent});
    final values = (res.data as Map)['data'] as List? ?? const [];
    return values
        .whereType<Map>()
        .map((item) => Map<String, dynamic>.from(item))
        .toList();
  }

  Future<void> _changed(String level, String? value) async {
    setState(() {
      error = null;
      if (level == 'country') {
        countryId = value;
        stateId = districtId = cityId = null;
        states = districts = cities = [];
      }
      if (level == 'state') {
        stateId = value;
        districtId = cityId = null;
        districts = cities = [];
      }
      if (level == 'district') {
        districtId = value;
        cityId = null;
        cities = [];
      }
      if (level == 'city') cityId = value;
    });
    if (value == null || level == 'city') return;
    try {
      final rows = await _load(value);
      if (!mounted) return;
      setState(() {
        if (level == 'country') {
          states =
              rows.where((item) => item['level'] == 'state_province').toList();
          if (states.isEmpty) {
            districts =
                rows.where((item) => item['level'] == 'district').toList();
          }
        }
        if (level == 'state')
          districts =
              rows.where((item) => item['level'] == 'district').toList();
        if (level == 'district')
          cities = rows.where((item) => item['level'] == 'city').toList();
      });
    } catch (_) {
      if (mounted)
        setState(() => error =
            'Could not load dependent locations. Check the connection.');
    }
  }

  @override
  Widget build(BuildContext context) => Column(children: [
        TextFormField(
            controller: _line1,
            decoration: const InputDecoration(labelText: 'Address line'),
            validator: (v) => v == null || v.trim().isEmpty
                ? 'Address line is required'
                : null),
        const SizedBox(height: AppSpacing.md),
        TextFormField(
            controller: _line2,
            decoration:
                const InputDecoration(labelText: 'Address line 2 (optional)')),
        const SizedBox(height: AppSpacing.md),
        _select('Country', countries, countryId, (v) => _changed('country', v),
            !loading),
        const SizedBox(height: AppSpacing.md),
        if (states.isNotEmpty) ...[
          _select('State / Province', states, stateId,
              (v) => _changed('state', v), countryId != null),
          const SizedBox(height: AppSpacing.md),
        ],
        _select(
            districtLabel,
            districts,
            districtId,
            (v) => _changed('district', v),
            countryId != null && (states.isEmpty || stateId != null)),
        const SizedBox(height: AppSpacing.md),
        _select('City / Town / Village / Locality', cities, cityId,
            (v) => _changed('city', v), districtId != null),
        const SizedBox(height: AppSpacing.md),
        TextFormField(
            controller: _postal,
            decoration:
                const InputDecoration(labelText: 'Postal code (optional)')),
        if (loading) const LinearProgressIndicator(),
        if (error != null)
          Text(error!, style: const TextStyle(color: AppColors.error)),
      ]);

  Widget _select(String label, List<Map<String, dynamic>> rows, String? value,
          ValueChanged<String?> changed, bool enabled) =>
      DropdownButtonFormField<String>(
        value: rows.any((row) => row['id'] == value) ? value : null,
        decoration: InputDecoration(labelText: label),
        items: rows
            .map((row) => DropdownMenuItem(
                value: row['id'].toString(),
                child: Text(row['display_name'].toString(),
                    overflow: TextOverflow.ellipsis)))
            .toList(),
        onChanged: enabled && rows.isNotEmpty ? changed : null,
        validator: (_) => rows.isEmpty
            ? (enabled && !loading
                ? 'No approved locations are configured here'
                : null)
            : value == null
                ? 'Select $label'
                : null,
      );
}
