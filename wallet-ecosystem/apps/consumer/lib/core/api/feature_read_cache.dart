import 'dart:async';
import 'dart:convert';

import 'package:crypto/crypto.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'package:wallet_consumer/core/session/session_event_bus.dart';

/// In-memory, account-scoped cache for explicitly approved feature reads.
/// Mutations and security/payment/admission operations are never cached.
class FeatureReadCache extends Interceptor {
  FeatureReadCache({DateTime Function()? clock, this.maxEntries = 200})
      : _clock = clock ?? DateTime.now {
    // ignore: cancel_subscriptions
    _logoutSubscription ??=
        SessionEventBus.instance.onLogout.listen((_) => clear());
    // ignore: cancel_subscriptions
    _switchSubscription ??=
        SessionEventBus.instance.onAccountSwitch.listen((_) => clear());
    // ignore: cancel_subscriptions
    _expiredSubscription ??=
        SessionEventBus.instance.onSessionExpired.listen((_) => clear());
  }

  static final FeatureReadCache instance = FeatureReadCache._shared();
  FeatureReadCache._shared()
      : _clock = DateTime.now,
        maxEntries = 200 {
    // ignore: cancel_subscriptions
    _logoutSubscription ??=
        SessionEventBus.instance.onLogout.listen((_) => clear());
    // ignore: cancel_subscriptions
    _switchSubscription ??=
        SessionEventBus.instance.onAccountSwitch.listen((_) => clear());
    // ignore: cancel_subscriptions
    _expiredSubscription ??=
        SessionEventBus.instance.onSessionExpired.listen((_) => clear());
  }

  static StreamSubscription<void>? _logoutSubscription;
  static StreamSubscription<void>? _switchSubscription;
  static StreamSubscription<void>? _expiredSubscription;
  static final StreamController<String> _revalidatedController =
      StreamController<String>.broadcast();
  static Stream<String> get onRevalidated => _revalidatedController.stream;

  final DateTime Function() _clock;
  final int maxEntries;
  Dio? _dio;
  final Map<String, _CachedResponse> _entries = {};
  final Map<String, Completer<Response<dynamic>>> _inFlight = {};
  final Map<String, int> _generationByTag = {};
  String? _activeSessionScope;
  int _cacheEpoch = 0;

  int get requestCount => _networkReads;
  int _networkReads = 0;

  void attach(Dio dio) => _dio = dio;

  void clear() {
    _cacheEpoch++;
    _entries.clear();
    _generationByTag.clear();
    _activeSessionScope = null;
    // Do not complete in-flight reads here. Their captured generation is
    // invalidated, so a late response cannot repopulate the signed-out cache.
    for (final completer in _inFlight.values) {
      if (!completer.isCompleted) {
        completer.completeError(StateError('Read cache session cleared.'));
      }
    }
    _inFlight.clear();
  }

  void invalidateTag(String tag) {
    _generationByTag[tag] = (_generationByTag[tag] ?? 0) + 1;
    _entries.removeWhere((_, entry) => entry.tag == tag);
  }

  void invalidatePath(String path) {
    final lower = path.toLowerCase();
    final tags = <String>{};
    if (lower.contains('/profile') || lower.contains('/preferences')) {
      tags.add('profile');
    }
    if (lower.contains('/identity/profile/address')) tags.add('funeral');
    if (lower.contains('/identity/locations')) tags.add('locations');
    if (lower.contains('/events')) {
      tags.addAll({
        'event-discovery',
        'event-details',
        'event-tickets',
        'event-invitations'
      });
    }
    if (lower.contains('/funeral') || lower.contains('/community/')) {
      tags.addAll({'funeral', 'wallet', 'wallet-transactions'});
    }
    if (lower.contains('/wallet') || lower.contains('/payment/')) {
      tags.addAll({'wallet', 'wallet-transactions'});
    }
    if (lower.contains('/agent') || lower.contains('/agents/')) {
      tags.addAll({'agent-dashboard', 'agent-onboarding'});
    }
    for (final tag in tags) {
      invalidateTag(tag);
    }
  }

  @override
  void onRequest(RequestOptions options, RequestInterceptorHandler handler) {
    // Auth and transport retry interceptors replay the original options. Let
    // that network attempt continue under its original in-flight entry instead
    // of coalescing the retry with itself.
    if (options.extra.containsKey('_featureReadCacheKey')) {
      handler.next(options);
      return;
    }
    final policy = _policy(options);
    if (policy == null || options.extra['skipFeatureReadCache'] == true) {
      handler.next(options);
      return;
    }
    final key = _key(options);
    final cached = _entries.remove(key);
    if (cached != null) {
      _entries[key] = cached; // Refresh LRU order.
      if (options.extra['forceFeatureReadRefresh'] != true &&
          _clock().difference(cached.savedAt) < policy.ttl) {
        handler.resolve(_responseFor(options, cached, cacheState: 'fresh'));
        return;
      }
      // Stale-while-revalidate: preserve the successful response for the
      // current screen and issue one coalesced background revalidation.
      if (options.extra['forceFeatureReadRefresh'] != true) {
        unawaited(_refresh(options, key, policy, cached.generation));
        handler.resolve(_responseFor(options, cached, cacheState: 'stale'));
        return;
      }
    }

    final pending = _inFlight[key];
    if (pending != null) {
      pending.future.then(
        (response) => handler.resolve(
            _responseFromNetwork(options, response, cacheState: 'coalesced')),
        onError: (Object error, StackTrace stack) => handler.reject(
          DioException(
            requestOptions: options,
            error: error,
            stackTrace: stack,
          ),
        ),
      );
      return;
    }

    final completer = Completer<Response<dynamic>>();
    _observeCompleter(completer);
    _inFlight[key] = completer;
    options.extra['_featureReadCacheKey'] = key;
    options.extra['_featureReadCacheTag'] = policy.tag;
    options.extra['_featureReadCacheGeneration'] =
        _generationByTag[policy.tag] ?? 0;
    options.extra['_featureReadCacheEpoch'] = _cacheEpoch;
    options.extra['_featureReadCacheDio'] = _dio;
    _networkReads++;
    handler.next(options);
  }

  @override
  void onResponse(
      Response<dynamic> response, ResponseInterceptorHandler handler) {
    final key =
        response.requestOptions.extra['_featureReadCacheKey'] as String?;
    final tag =
        response.requestOptions.extra['_featureReadCacheTag'] as String?;
    final generation =
        response.requestOptions.extra['_featureReadCacheGeneration'] as int?;
    final epoch =
        response.requestOptions.extra['_featureReadCacheEpoch'] as int?;
    if (epoch != null && epoch != _cacheEpoch) {
      final staleCompleter = key == null ? null : _inFlight.remove(key);
      if (staleCompleter != null && !staleCompleter.isCompleted) {
        staleCompleter.completeError(StateError('Read cache session changed.'));
      }
      handler.reject(DioException(
        requestOptions: response.requestOptions,
        type: DioExceptionType.cancel,
        message: 'The signed-in session changed while loading this data.',
      ));
      return;
    }
    if (key != null && tag != null) {
      final policy = _policy(response.requestOptions);
      final completer = _inFlight.remove(key);
      if (generation != (_generationByTag[tag] ?? 0)) {
        if (completer != null && !completer.isCompleted) {
          completer.completeError(StateError('Read cache entry invalidated.'));
        }
        handler.reject(DioException(
          requestOptions: response.requestOptions,
          type: DioExceptionType.cancel,
          message: 'This data changed while it was loading. Retry the read.',
        ));
        return;
      }
      final wasStored = response.statusCode != null &&
          response.statusCode! >= 200 &&
          response.statusCode! < 300 &&
          policy != null &&
          generation == (_generationByTag[tag] ?? 0) &&
          epoch == _cacheEpoch;
      if (wasStored) {
        _entries[key] = _CachedResponse(
          data: response.data,
          statusCode: response.statusCode,
          statusMessage: response.statusMessage,
          headers: response.headers,
          isRedirect: response.isRedirect,
          redirects: response.redirects,
          extra: response.extra,
          savedAt: _clock(),
          tag: tag,
          generation: generation!,
        );
        _trim();
      }
      if (wasStored &&
          response.requestOptions.extra['skipFeatureReadCache'] == true) {
        _revalidatedController.add(tag);
      }
      if (completer != null && !completer.isCompleted) {
        completer.complete(response);
      }
    }
    // Successful writes invalidate only feature groups affected by their path.
    if (response.requestOptions.method.toUpperCase() != 'GET' &&
        response.statusCode != null &&
        response.statusCode! >= 200 &&
        response.statusCode! < 300) {
      final path = response.requestOptions.path.toLowerCase();
      invalidatePath(path);
      if (path.contains('/transfer') ||
          path.contains('/withdraw') ||
          path.contains('/fund') ||
          path.contains('/cash-in') ||
          path.contains('/cash-out')) {
        invalidateTag('wallet');
        invalidateTag('wallet-transactions');
      }
      final body = response.requestOptions.data;
      if (body is Map && body['purpose_type'] == 'funeral_contribution') {
        invalidateTag('funeral');
        invalidateTag('wallet');
        invalidateTag('wallet-transactions');
      }
      if (body is Map && body['purpose_type'] == 'event_ticket') {
        invalidateTag('event-tickets');
        invalidateTag('event-discovery');
        invalidateTag('wallet');
        invalidateTag('wallet-transactions');
      }
    }
    handler.next(response);
  }

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) {
    final key = err.requestOptions.extra['_featureReadCacheKey'] as String?;
    final completer = key == null ? null : _inFlight.remove(key);
    if (completer != null && !completer.isCompleted) {
      completer.completeError(err, err.stackTrace);
    }
    if (err.requestOptions.method.toUpperCase() != 'GET') {
      // Failed writes do not invalidate successful reads.
      handler.next(err);
      return;
    }
    handler.next(err);
  }

  Future<void> _refresh(
    RequestOptions source,
    String key,
    _ReadPolicy policy,
    int generation,
  ) async {
    if (_inFlight.containsKey(key)) return;
    final request = source.copyWith(
      extra: {
        ...source.extra,
        'skipFeatureReadCache': true,
        '_featureReadCacheKey': key,
        '_featureReadCacheTag': policy.tag,
        '_featureReadCacheGeneration': generation,
        '_featureReadCacheEpoch': _cacheEpoch,
      },
    );
    final completer = Completer<Response<dynamic>>();
    _observeCompleter(completer);
    _inFlight[key] = completer;
    _networkReads++;
    // A separate Dio dispatch is supplied by the interceptor at installation.
    final dio = source.extra['_featureReadCacheDio'] as Dio? ?? _dio;
    if (dio == null) {
      _inFlight.remove(key);
      return;
    }
    try {
      await dio.fetch<dynamic>(request);
    } catch (_) {
      // Keep the last successful stale response. A later screen entry or the
      // user's pull-to-refresh can retry through the normal API call.
    } finally {
      _inFlight.remove(key);
    }
  }

  void _observeCompleter(Completer<Response<dynamic>> completer) {
    // The original caller still observes failures; this side listener only
    // prevents an unobserved background refresh error from reaching the zone.
    unawaited(completer.future
        .then<void>((_) {}, onError: (Object _, StackTrace __) {}));
  }

  _ReadPolicy? _policy(RequestOptions options) {
    if (options.method.toUpperCase() != 'GET') return null;
    var path = options.path.toLowerCase().split('?').first;
    path = path.replaceFirst(RegExp(r'^/api(?=/v1/)'), '');
    if (path == '/v1/identity/locations') {
      return const _ReadPolicy('locations', Duration(hours: 24));
    }
    if (path == '/v1/users/profile' ||
        path == '/v1/identity/profile/address' ||
        path.contains('/preferences')) {
      return const _ReadPolicy('profile', Duration(minutes: 15));
    }
    if (path == '/v1/events/customer/catalogue') {
      return const _ReadPolicy('event-discovery', Duration(minutes: 2));
    }
    if (RegExp(r'^/v1/events/[0-9a-f-]+$').hasMatch(path)) {
      return const _ReadPolicy('event-details', Duration(minutes: 2));
    }
    if (path == '/v1/events/tickets') {
      return const _ReadPolicy('event-tickets', Duration(minutes: 1));
    }
    if (path == '/v1/events/customer/invitations') {
      return const _ReadPolicy('event-invitations', Duration(minutes: 1));
    }
    if ((path == '/v1/payment/history' ||
            RegExp(r'^/v1/payment/history/[^/]+$').hasMatch(path)) &&
        options.queryParameters['purpose_type'] == 'funeral_contribution') {
      return const _ReadPolicy('funeral', Duration(minutes: 1));
    }
    if (path.contains('/community/funeral') || path.contains('/funeral/')) {
      return const _ReadPolicy('funeral', Duration(minutes: 1));
    }
    if (path == '/v1/wallets/my' ||
        RegExp(r'^/v1/wallets/[^/]+/pockets/[^/]+/balance$').hasMatch(path) ||
        path == '/v1/customer/wallets/me/limits') {
      return const _ReadPolicy('wallet', Duration(seconds: 30));
    }
    if (path == '/v1/payment/history' ||
        RegExp(r'^/v1/payment/history/[^/]+$').hasMatch(path)) {
      return const _ReadPolicy('wallet-transactions', Duration(seconds: 30));
    }
    if (path == '/v1/agent/dashboard') {
      return const _ReadPolicy('agent-dashboard', Duration(minutes: 1));
    }
    if (RegExp(r'^/v1/agents/[^/]+/customers/[^/]+/wallet$').hasMatch(path)) {
      return const _ReadPolicy('wallet', Duration(seconds: 30));
    }
    if (RegExp(r'^/v1/agents/[^/]+/customers(?:/[^/]+)?$').hasMatch(path)) {
      return const _ReadPolicy('agent-onboarding', Duration(minutes: 1));
    }
    if (path == '/v1/agent-applications/me') {
      return const _ReadPolicy('agent-onboarding', Duration(minutes: 1));
    }
    return null;
  }

  String _key(RequestOptions options) {
    final headers = options.headers;
    final authorization = headers.entries
            .where((entry) => entry.key.toLowerCase() == 'authorization')
            .map((entry) => entry.value.toString())
            .firstOrNull ??
        'anonymous';
    final sessionScope = _sessionScope(authorization);
    // Prefer stable account/session claims so rotating access tokens do not
    // create duplicate cache entries. Non-JWT test or opaque tokens use a hash.
    final scope =
        sha256.convert(utf8.encode(sessionScope ?? authorization)).toString();
    if (sessionScope != null) {
      final active = _activeSessionScope;
      if (active != null && active != sessionScope) clear();
      _activeSessionScope = sessionScope;
    }
    final scopedHeaders = <String, String>{};
    for (final name in [
      'accept-language',
      'x-tenant-id',
      'x-organisation-id',
      'x-organization-id',
    ]) {
      final value = headers.entries
          .where((entry) => entry.key.toLowerCase() == name)
          .map((entry) => entry.value.toString())
          .firstOrNull;
      if (value != null) scopedHeaders[name] = value;
    }
    final query = _canonicalize(options.queryParameters);
    return '${options.baseUrl}|${options.path}|${jsonEncode(query)}|${jsonEncode(scopedHeaders)}|$scope';
  }

  String? _sessionScope(String authorization) {
    final token = authorization.startsWith('Bearer ')
        ? authorization.substring(7)
        : authorization;
    final parts = token.split('.');
    if (parts.length < 2) return null;
    try {
      final payload = jsonDecode(
        utf8.decode(base64Url.decode(base64Url.normalize(parts[1]))),
      );
      if (payload is! Map) return null;
      final subject = payload['sub']?.toString();
      final session = payload['session_id']?.toString();
      final actor = payload['actor_type']?.toString();
      if (subject == null || session == null) return null;
      return '$actor|$subject|$session';
    } catch (_) {
      return null;
    }
  }

  Object? _canonicalize(Object? value) {
    if (value is Map) {
      final keys = value.keys.map((key) => key.toString()).toList()..sort();
      return {for (final key in keys) key: _canonicalize(value[key])};
    }
    if (value is Iterable) return value.map(_canonicalize).toList();
    return value;
  }

  Response<dynamic> _responseFor(
    RequestOptions options,
    _CachedResponse cached, {
    required String cacheState,
  }) =>
      Response<dynamic>(
        requestOptions: options,
        data: cached.data,
        statusCode: cached.statusCode,
        statusMessage: cached.statusMessage,
        headers: cached.headers,
        isRedirect: cached.isRedirect,
        redirects: cached.redirects,
        extra: {...cached.extra, 'feature_read_cache': cacheState},
      );

  Response<dynamic> _responseFromNetwork(
    RequestOptions options,
    Response<dynamic> response, {
    required String cacheState,
  }) =>
      Response<dynamic>(
        requestOptions: options,
        data: response.data,
        statusCode: response.statusCode,
        statusMessage: response.statusMessage,
        headers: response.headers,
        isRedirect: response.isRedirect,
        redirects: response.redirects,
        extra: {...response.extra, 'feature_read_cache': cacheState},
      );

  void _trim() {
    while (_entries.length > maxEntries) {
      _entries.remove(_entries.keys.first);
    }
  }
}

class _ReadPolicy {
  const _ReadPolicy(this.tag, this.ttl);
  final String tag;
  final Duration ttl;
}

class _CachedResponse {
  const _CachedResponse({
    required this.data,
    required this.statusCode,
    required this.statusMessage,
    required this.headers,
    required this.isRedirect,
    required this.redirects,
    required this.extra,
    required this.savedAt,
    required this.tag,
    required this.generation,
  });
  final dynamic data;
  final int? statusCode;
  final String? statusMessage;
  final Headers headers;
  final bool isRedirect;
  final List<RedirectRecord> redirects;
  final Map<String, dynamic> extra;
  final DateTime savedAt;
  final String tag;
  final int generation;
}

extension on Iterable<dynamic> {
  dynamic get firstOrNull => isEmpty ? null : first;
}

final featureReadCacheRevalidatedProvider = StreamProvider<String>(
  (ref) => FeatureReadCache.onRevalidated,
);
