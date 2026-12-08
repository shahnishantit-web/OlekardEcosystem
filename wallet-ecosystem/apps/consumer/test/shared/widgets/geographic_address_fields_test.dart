import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wallet_consumer/shared/widgets/geographic_address_fields.dart';

void main() {
  testWidgets('revalidates an empty cached country list', (tester) async {
    final adapter = _EmptyThenCountryAdapter();
    final dio = Dio()..httpClientAdapter = adapter;
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(body: GeographicAddressFields(dio: dio)),
    ));
    await tester.pumpAndSettle();

    await tester.tap(find.byType(DropdownButtonFormField<String>).first);
    await tester.pumpAndSettle();
    expect(find.text('Botswana').last, findsOneWidget);
    expect(adapter.countryRequests, 2);
    expect(adapter.forcedRefresh, isTrue);
  });

  testWidgets(
      'loads dependent locations and clears descendants on parent change',
      (tester) async {
    final dio = Dio()..httpClientAdapter = _LocationAdapter();
    final key = GlobalKey<GeographicAddressFieldsState>();
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: Form(child: GeographicAddressFields(key: key, dio: dio)),
      ),
    ));
    await tester.pumpAndSettle();

    await _select(tester, 0, 'Botswana');
    await tester.pumpAndSettle();
    expect(
        find.text('Census district / urban authority (2022)'), findsOneWidget);
    await _select(tester, 1, 'South East');
    await tester.pumpAndSettle();
    await _select(tester, 2, 'Gaborone');
    await tester.pumpAndSettle();
    await tester.enterText(
        find.widgetWithText(TextFormField, 'Address line'), '1 Main Road');

    expect(key.currentState!.validate(), isTrue);
    expect(key.currentState!.address, containsPair('country_id', 'bw'));
    expect(key.currentState!.address, containsPair('state_province_id', null));
    expect(key.currentState!.address, containsPair('district_id', 'bw-se'));
    expect(key.currentState!.address, containsPair('city_id', 'bw-gabs'));

    await _select(tester, 0, 'South Africa');
    await tester.pumpAndSettle();
    expect(key.currentState!.address, isNull);
    expect(find.text('Gaborone'), findsNothing);
    expect(find.text('Western Cape'), findsNothing);
  });
}

class _EmptyThenCountryAdapter implements HttpClientAdapter {
  int countryRequests = 0;
  bool forcedRefresh = false;

  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    if (options.queryParameters['parent_id'] != null) {
      return ResponseBody.fromString('{"data":[]}', 200, headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      });
    }
    countryRequests++;
    forcedRefresh = options.extra['forceFeatureReadRefresh'] == true;
    final rows = countryRequests == 1
        ? <Map<String, Object?>>[]
        : [
            {
              'id': 'bw',
              'code': 'BW',
              'display_name': 'Botswana',
              'level': 'country',
            },
          ];
    return ResponseBody.fromString(jsonEncode({'data': rows}), 200, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}

Future<void> _select(WidgetTester tester, int index, String label) async {
  final fields = find.byType(DropdownButtonFormField<String>);
  await tester.tap(fields.at(index));
  await tester.pumpAndSettle();
  await tester.tap(find.text(label).last);
  await tester.pumpAndSettle();
}

class _LocationAdapter implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    final parent = options.queryParameters['parent_id'];
    final rows = switch (parent) {
      null => [
          _location('bw', 'Botswana', 'country'),
          _location('za', 'South Africa', 'country'),
        ],
      'bw' => [_location('bw-se', 'South East', 'district')],
      'bw-se' => [_location('bw-gabs', 'Gaborone', 'city')],
      'za' => [_location('za-wc', 'Western Cape', 'state_province')],
      'za-wc' => [_location('za-cpt', 'Cape Town', 'district')],
      'za-cpt' => [_location('za-cbd', 'Cape Town CBD', 'city')],
      _ => <Map<String, Object?>>[],
    };
    return ResponseBody.fromString(jsonEncode({'data': rows}), 200, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  Map<String, Object?> _location(String id, String name, String level) => {
        'id': id,
        'code': id == 'bw'
            ? 'BW'
            : id == 'za'
                ? 'ZA'
                : id,
        'display_name': name,
        'level': level,
      };

  @override
  void close({bool force = false}) {}
}

