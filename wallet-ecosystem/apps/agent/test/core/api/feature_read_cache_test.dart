import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wallet_agent/core/api/feature_read_cache.dart';

void main() {
  test('Agent dashboard returns a fresh account-scoped result on re-entry',
      () async {
    final adapter = _CountingAdapter();
    final dio = Dio(BaseOptions(baseUrl: 'https://api.test'))
      ..httpClientAdapter = adapter;
    dio.interceptors.add(FeatureReadCache()..attach(dio));

    await _dashboard(dio, 'agent-a');
    await dio.get<Object?>('/v1/agents/agent-a/customers',
        options: Options(headers: {'Authorization': 'Bearer agent-a'}));
    final cached = await _dashboard(dio, 'agent-a');
    await _dashboard(dio, 'agent-b');

    expect(cached.extra['feature_read_cache'], 'fresh');
    expect(adapter.calls, 3);
  });
}

Future<Response<dynamic>> _dashboard(Dio dio, String account) =>
    dio.get<Object?>('/v1/agent/dashboard',
        options: Options(headers: {'Authorization': 'Bearer $account'}));

class _CountingAdapter implements HttpClientAdapter {
  int calls = 0;

  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    calls++;
    return ResponseBody.fromString(
      '{"success":true,"data":{}}',
      200,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType]
      },
    );
  }

  @override
  void close({bool force = false}) {}
}
