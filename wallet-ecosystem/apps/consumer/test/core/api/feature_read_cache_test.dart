import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wallet_consumer/core/api/feature_read_cache.dart';

void main() {
  test('Consumer Events entry reuses fresh empty catalogue and keys filters',
      () async {
    final adapter = _CountingAdapter();
    final dio = Dio(BaseOptions(baseUrl: 'https://api.test'))
      ..httpClientAdapter = adapter;
    dio.interceptors.add(FeatureReadCache()..attach(dio));

    await _catalogue(dio, 'consumer-a');
    await dio.get<Object?>('/v1/events/tickets',
        options: Options(headers: {'Authorization': 'Bearer consumer-a'}));
    final cached = await _catalogue(dio, 'consumer-a');
    await dio.get<Object?>('/v1/events/customer/catalogue',
        queryParameters: {'category': 'music'},
        options: Options(headers: {'Authorization': 'Bearer consumer-a'}));
    await _catalogue(dio, 'consumer-b');

    expect(cached.extra['feature_read_cache'], 'fresh');
    expect(adapter.calls, 4);
  });
}

Future<Response<dynamic>> _catalogue(Dio dio, String account) =>
    dio.get<Object?>('/v1/events/customer/catalogue',
        options: Options(headers: {'Authorization': 'Bearer $account'}));

class _CountingAdapter implements HttpClientAdapter {
  int calls = 0;

  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    calls++;
    return ResponseBody.fromString(
      '{"success":true,"data":[]}',
      200,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType]
      },
    );
  }

  @override
  void close({bool force = false}) {}
}
