import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wallet_customer/core/api/feature_read_cache.dart';

void main() {
  group('Customer feature read cache', () {
    test('caches successful empty event results for the fresh window',
        () async {
      final adapter = _CountingAdapter();
      final dio = _dio(adapter);
      final cache = FeatureReadCache()..attach(dio);
      dio.interceptors.add(cache);

      final first = await _catalogue(dio, account: 'customer-a');
      final second = await _catalogue(dio, account: 'customer-a');

      expect(first.data['data'], isEmpty);
      expect(second.extra['feature_read_cache'], 'fresh');
      expect(adapter.calls, 1);
    });

    test('Events re-entry after My Tickets makes no extra catalogue call',
        () async {
      final adapter = _CountingAdapter();
      final dio = _dio(adapter);
      dio.interceptors.add(FeatureReadCache()..attach(dio));
      await _catalogue(dio, account: 'customer-a');
      await dio.get<Object?>('/v1/events/tickets',
          options: Options(headers: {'Authorization': 'Bearer customer-a'}));
      final returned = await _catalogue(dio, account: 'customer-a');

      expect(returned.extra['feature_read_cache'], 'fresh');
      expect(adapter.calls, 2); // One catalogue read and one tickets read.
    });

    test('pull to refresh bypasses the fresh entry', () async {
      final adapter = _CountingAdapter();
      final dio = _dio(adapter);
      dio.interceptors.add(FeatureReadCache()..attach(dio));
      await _catalogue(dio, account: 'customer-a');
      await dio.get<Object?>('/v1/events/customer/catalogue',
          options: Options(
            headers: {'Authorization': 'Bearer customer-a'},
            extra: {'forceFeatureReadRefresh': true},
          ));
      expect(adapter.calls, 2);
    });

    test('coalesces concurrent reads but separates account and query keys',
        () async {
      final adapter = _CountingAdapter(delay: const Duration(milliseconds: 15));
      final dio = _dio(adapter);
      dio.interceptors.add(FeatureReadCache()..attach(dio));

      await Future.wait([
        _catalogue(dio, account: 'customer-a'),
        _catalogue(dio, account: 'customer-a'),
      ]);
      await _catalogue(dio, account: 'customer-b');
      await dio.get<Object?>('/v1/events/customer/catalogue',
          queryParameters: {'page': 2},
          options: Options(headers: {'Authorization': 'Bearer customer-a'}));

      expect(adapter.calls, 3);
    });

    test('serves stale data immediately and revalidates in the background',
        () async {
      var now = DateTime.utc(2026, 1, 1);
      final adapter = _CountingAdapter(delay: const Duration(milliseconds: 5));
      final dio = _dio(adapter);
      dio.interceptors.add(FeatureReadCache(clock: () => now)..attach(dio));
      await _catalogue(dio, account: 'customer-a');

      now = now.add(const Duration(minutes: 3));
      final stale = await _catalogue(dio, account: 'customer-a');
      expect(stale.extra['feature_read_cache'], 'stale');
      await Future<void>.delayed(const Duration(milliseconds: 30));

      expect(adapter.calls, 2);
      final refreshed = await _catalogue(dio, account: 'customer-a');
      expect(refreshed.extra['feature_read_cache'], 'fresh');
      expect(adapter.calls, 2);
    });

    test('failed stale revalidation keeps the last successful result',
        () async {
      var now = DateTime.utc(2026, 1, 1);
      final adapter = _CountingAdapter();
      final dio = _dio(adapter);
      dio.interceptors.add(FeatureReadCache(clock: () => now)..attach(dio));
      await _catalogue(dio, account: 'customer-a');

      adapter.statusCode = 503;
      now = now.add(const Duration(minutes: 3));
      final stale = await _catalogue(dio, account: 'customer-a');
      expect(stale.data['success'], isTrue);
      expect(stale.extra['feature_read_cache'], 'stale');
      await Future<void>.delayed(const Duration(milliseconds: 20));

      final stillAvailable = await _catalogue(dio, account: 'customer-a');
      expect(stillAvailable.data['success'], isTrue);
      expect(stillAvailable.extra['feature_read_cache'], 'stale');
      expect(adapter.calls, greaterThanOrEqualTo(2));
    });

    test('a successful registration invalidates only eligible event reads',
        () async {
      final adapter = _CountingAdapter();
      final dio = _dio(adapter);
      dio.interceptors.add(FeatureReadCache()..attach(dio));

      await _catalogue(dio, account: 'customer-a');
      await dio.post<Object?>('/v1/events/123/free-registrations',
          options: Options(headers: {'Authorization': 'Bearer customer-a'}));
      await _catalogue(dio, account: 'customer-a');

      expect(adapter.calls, 3);
    });
  });
}

Future<Response<dynamic>> _catalogue(Dio dio, {required String account}) =>
    dio.get<Object?>('/v1/events/customer/catalogue',
        options: Options(headers: {'Authorization': 'Bearer $account'}));

Dio _dio(_CountingAdapter adapter) =>
    Dio(BaseOptions(baseUrl: 'https://api.test'))..httpClientAdapter = adapter;

class _CountingAdapter implements HttpClientAdapter {
  _CountingAdapter({this.delay = Duration.zero});
  final Duration delay;
  int calls = 0;
  int statusCode = 200;

  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    calls++;
    if (delay > Duration.zero) await Future<void>.delayed(delay);
    return ResponseBody.fromString(
      '{"success":true,"data":[]}',
      statusCode,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType]
      },
    );
  }

  @override
  void close({bool force = false}) {}
}
