import 'package:dio/dio.dart';
import 'package:flutter/material.dart';

class GeographicAddressFields extends StatefulWidget {
  const GeographicAddressFields(
      {super.key, required this.dio, this.initialAddress});
  final Dio dio;
  final Map<String, dynamic>? initialAddress;

  @override
  State<GeographicAddressFields> createState() =>
      GeographicAddressFieldsState();
}

class GeographicAddressFieldsState extends State<GeographicAddressFields> {
  final _line1 = TextEditingController();
  final _line2 = TextEditingController();
  final _postal = TextEditingController();
  List<Map<String, dynamic>> _countries = [],
      _states = [],
      _districts = [],
      _cities = [];
  String? _country, _state, _district, _city;
  bool _loading = true;
  String? _loadError;

  String get _districtLabel {
    final country = _countries.where((item) => item['id'] == _country);
    return country.isNotEmpty &&
            country.first['code']?.toString().toUpperCase() == 'BW'
        ? 'Census district / urban authority (2022)'
        : 'District';
  }

  Map<String, dynamic>? get address => _country == null ||
          (_states.isNotEmpty && _state == null) ||
          _district == null ||
          _city == null
      ? null
      : {
          'line_1': _line1.text.trim(),
          'line_2': _line2.text.trim(),
          'postal_code': _postal.text.trim(),
          'country_id': _country,
          'state_province_id': _state,
          'district_id': _district,
          'city_id': _city
        };
  bool validate() =>
      _line1.text.trim().isNotEmpty &&
      _country != null &&
      (_states.isEmpty || _state != null) &&
      _district != null &&
      _city != null;

  @override
  void initState() {
    super.initState();
    _initialize();
  }

  @override
  void didUpdateWidget(covariant GeographicAddressFields oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.initialAddress != widget.initialAddress &&
        widget.initialAddress != null &&
        _country == null) {
      _initialize();
    }
  }

  @override
  void dispose() {
    _line1.dispose();
    _line2.dispose();
    _postal.dispose();
    super.dispose();
  }

  Future<void> _initialize() async {
    try {
      final initial = widget.initialAddress;
      // Reuse the account-scoped feature cache. If a previous response was
      // empty, the forced retry below lets newly imported locations appear.
      var items = await _load(null);
      // A cached empty response can outlive an Admin import. Retry an empty
      // catalogue against the API before telling the customer locations are
      // unavailable.
      if (items.isEmpty) items = await _load(null, forceRefresh: true);
      var states = <Map<String, dynamic>>[];
      var districts = <Map<String, dynamic>>[];
      var cities = <Map<String, dynamic>>[];
      if (initial != null && initial['country_id'] != null) {
        states =
            (await _loadWithRefreshIfEmpty(initial['country_id'].toString()))
                .where((item) => item['level'] == 'state_province')
                .toList();
        if (initial['state_province_id'] != null)
          districts = (await _loadWithRefreshIfEmpty(
                  initial['state_province_id'].toString()))
              .where((item) => item['level'] == 'district')
              .toList();
        else if (states.isEmpty)
          districts =
              (await _loadWithRefreshIfEmpty(initial['country_id'].toString()))
                  .where((item) => item['level'] == 'district')
                  .toList();
        if (initial['district_id'] != null)
          cities =
              (await _loadWithRefreshIfEmpty(initial['district_id'].toString()))
                  .where((item) => item['level'] == 'city')
                  .toList();
      }
      if (mounted) {
        setState(() {
          _countries = items;
          _states = states;
          _districts = districts;
          _cities = cities;
          _country = initial?['country_id']?.toString();
          _state = initial?['state_province_id']?.toString();
          _district = initial?['district_id']?.toString();
          _city = initial?['city_id']?.toString();
          _line1.text = initial?['line_1']?.toString() ?? '';
          _line2.text = initial?['line_2']?.toString() ?? '';
          _postal.text = initial?['postal_code']?.toString() ?? '';
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _loadError =
              'Location options are unavailable. Retry when you are online.';
          _loading = false;
        });
      }
    }
  }

  Future<List<Map<String, dynamic>>> _load(String? parent,
      {bool forceRefresh = false}) async {
    final response = await widget.dio.get(
      '/v1/identity/locations',
      queryParameters:
          parent == null ? const {'level': 'country'} : {'parent_id': parent},
      options: forceRefresh
          ? Options(extra: const {'forceFeatureReadRefresh': true})
          : null,
    );
    final rows = response.data is Map ? response.data['data'] : const [];
    final list = rows is List ? rows : const <dynamic>[];
    return list
        .whereType<Map>()
        .map((item) => Map<String, dynamic>.from(item))
        .toList();
  }

  Future<List<Map<String, dynamic>>> _loadWithRefreshIfEmpty(
      String? parent) async {
    final rows = await _load(parent);
    if (rows.isNotEmpty) return rows;
    return _load(parent, forceRefresh: true);
  }

  Future<void> _select(String level, String? value) async {
    setState(() {
      _loadError = null;
      if (level == 'country') {
        _country = value;
        _state = _district = _city = null;
        _states = _districts = _cities = [];
      } else if (level == 'state') {
        _state = value;
        _district = _city = null;
        _districts = _cities = [];
      } else if (level == 'district') {
        _district = value;
        _city = null;
        _cities = [];
      } else {
        _city = value;
      }
    });
    if (value == null || level == 'city') return;
    try {
      final items = await _loadWithRefreshIfEmpty(value);
      if (!mounted) return;
      setState(() {
        if (level == 'country') {
          _states =
              items.where((item) => item['level'] == 'state_province').toList();
          if (_states.isEmpty) {
            _districts =
                items.where((item) => item['level'] == 'district').toList();
          }
        }
        if (level == 'state') {
          _districts =
              items.where((item) => item['level'] == 'district').toList();
        }
        if (level == 'district') {
          _cities = items.where((item) => item['level'] == 'city').toList();
        }
      });
    } catch (_) {
      if (mounted) {
        setState(() => _loadError =
            'Could not load the next location level. Check your connection and retry.');
      }
    }
  }

  @override
  Widget build(BuildContext context) =>
      Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        TextFormField(
            controller: _line1,
            textCapitalization: TextCapitalization.words,
            decoration: const InputDecoration(
                labelText: 'Address line',
                prefixIcon: Icon(Icons.home_outlined)),
            validator: (v) => v == null || v.trim().isEmpty
                ? 'Address line is required'
                : null),
        const SizedBox(height: 12),
        TextFormField(
            controller: _line2,
            textCapitalization: TextCapitalization.words,
            decoration:
                const InputDecoration(labelText: 'Address line 2 (optional)')),
        const SizedBox(height: 12),
        _dropdown('Country', _countries, _country, (v) => _select('country', v),
            enabled: !_loading),
        const SizedBox(height: 12),
        if (_states.isNotEmpty) ...[
          _dropdown('State', _states, _state, (v) => _select('state', v),
              enabled: _country != null),
          const SizedBox(height: 12),
        ],
        _dropdown(_districtLabel, _districts, _district,
            (v) => _select('district', v),
            enabled: _country != null && (_states.isEmpty || _state != null)),
        const SizedBox(height: 12),
        _dropdown('City / Town / Village / Locality', _cities, _city,
            (v) => _select('city', v),
            enabled: _district != null),
        const SizedBox(height: 12),
        TextFormField(
            controller: _postal,
            decoration:
                const InputDecoration(labelText: 'Postal code (optional)')),
        if (_loading)
          const Padding(
              padding: EdgeInsets.all(8), child: LinearProgressIndicator()),
        if (_loadError != null)
          Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Row(children: [
                Expanded(
                    child: Text(_loadError!,
                        style: TextStyle(
                            color: Theme.of(context).colorScheme.error))),
                TextButton(onPressed: _initialize, child: const Text('Retry')),
              ])),
        if (!_loading && _loadError == null && _countries.isEmpty)
          Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                  'Country options are not configured yet. Please try again later.',
                  style:
                      TextStyle(color: Theme.of(context).colorScheme.error))),
      ]);

  Widget _dropdown(String label, List<Map<String, dynamic>> rows, String? value,
          ValueChanged<String?> onChanged,
          {required bool enabled}) =>
      DropdownButtonFormField<String>(
        initialValue: rows.any((row) => row['id'] == value) ? value : null,
        decoration: InputDecoration(
          labelText: label,
          hintText: rows.isEmpty ? 'No options available' : 'Select $label',
          helperText: enabled && !_loading && rows.isEmpty
              ? 'No locations are configured for this selection yet.'
              : null,
        ),
        items: rows
            .map((row) => DropdownMenuItem<String>(
                value: row['id'].toString(),
                child: Text(row['display_name'].toString(),
                    overflow: TextOverflow.ellipsis)))
            .toList(),
        onChanged: enabled && rows.isNotEmpty ? onChanged : null,
        validator: (_) => rows.isEmpty
            ? (enabled && !_loading
                ? 'No approved locations are configured here'
                : null)
            : (value == null ? 'Select $label' : null),
      );
}
