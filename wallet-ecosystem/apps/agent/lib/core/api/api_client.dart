import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';
import 'package:uuid/uuid.dart';
import 'package:wallet_agent/core/security/secure_storage_service.dart';
import 'package:wallet_agent/core/session/session_event_bus.dart';
import 'package:wallet_agent/core/api/feature_read_cache.dart';

const String _apiBaseUrl = String.fromEnvironment(
  'API_BASE_URL',
);

Dio createDio(BuildContext? navigatorContext) {
  final dio = Dio(
    BaseOptions(
      baseUrl: _apiBaseUrl,
      connectTimeout: const Duration(seconds: 30),
      receiveTimeout: const Duration(seconds: 30),
      headers: {'Accept': 'application/json'},
    ),
  );

  if (_apiBaseUrl.trim().isEmpty) {
    dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) {
        handler.reject(DioException(
          requestOptions: options,
          message: 'API_BASE_URL is not configured. Run Flutter with '
              '--dart-define-from-file=config/local.web.json or provide '
              'your deployment configuration.',
          type: DioExceptionType.unknown,
        ));
      },
    ));
  }

  final readCache = FeatureReadCache.instance..attach(dio);
  dio.interceptors.addAll([
    CorrelationIdInterceptor(),
    AuthInterceptor(dio: dio, navigatorContext: navigatorContext),
    readCache,
    RetryInterceptor(dio: dio),
  ]);

  return dio;
}

class CorrelationIdInterceptor extends Interceptor {
  final _uuid = const Uuid();

  @override
  void onRequest(RequestOptions options, RequestInterceptorHandler handler) {
    options.headers['X-Correlation-Id'] = _uuid.v4();
    handler.next(options);
  }
}

class AuthInterceptor extends Interceptor {
  final Dio _dio;
  final BuildContext? _navigatorContext;

  Completer<void>? _refreshCompleter;
  bool _isRefreshing = false;

  // In-memory token cache populated by AuthRepositoryImpl on login/refresh.
  static String? _cachedAccessToken;
  static String? _cachedRefreshToken;
  static bool _sessionExpired = false;

  static void updateCachedTokens({
    required String accessToken,
    required String refreshToken,
  }) {
    _cachedAccessToken = accessToken;
    _cachedRefreshToken = refreshToken;
    _sessionExpired = false;
  }

  static void clearCachedTokens() {
    _cachedAccessToken = null;
    _cachedRefreshToken = null;
  }

  AuthInterceptor({required Dio dio, BuildContext? navigatorContext})
      : _dio = dio,
        _navigatorContext = navigatorContext;

  @override
  void onRequest(RequestOptions options, RequestInterceptorHandler handler) {
    final token = _cachedAccessToken;
    if (token != null) {
      options.headers['Authorization'] = 'Bearer $token';
    }
    handler.next(options);
  }

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) async {
    if (err.response?.statusCode == 401) {
      final path = err.requestOptions.path;
      final isAuthEndpoint = path.contains('/agent/auth/') ||
          path.contains('/auth/token/refresh') ||
          path.contains('/auth/pin/reset/') ||
          path.contains('/auth/step-up/') ||
          path.contains('/auth/logout');
      if (isAuthEndpoint) {
        handler.next(err);
        return;
      }
      await _handle401(err, handler);
      return;
    }

    if (err.response?.statusCode == 403) {
      final code = err.response?.data?['code'] as String?;
      if (code == 'step_up_required') {
        _navigatorContext?.push('/step-up-pin');
      }
    }

    handler.next(err);
  }

  Future<void> _handle401(
    DioException err,
    ErrorInterceptorHandler handler,
  ) async {
    if (_isRefreshing) {
      try {
        await (_refreshCompleter?.future ?? Future<void>.value());
      } catch (_) {
        handler.next(err);
        return;
      }
      _retryRequest(err, handler);
      return;
    }

    _isRefreshing = true;
    _refreshCompleter = Completer<void>();

    try {
      final refreshed = await _refreshToken();
      if (refreshed) {
        _refreshCompleter!.complete();
        _retryRequest(err, handler);
      } else {
        _refreshCompleter!.completeError('refresh_failed');
        await _expireSession();
        handler.next(err);
      }
    } catch (_) {
      _refreshCompleter!.completeError('refresh_failed');
      await _expireSession();
      handler.next(err);
    } finally {
      _isRefreshing = false;
      _refreshCompleter = null;
    }
  }

  void _retryRequest(DioException err, ErrorInterceptorHandler handler) {
    final opts = err.requestOptions;
    final token = _cachedAccessToken;
    if (token != null) {
      opts.headers['Authorization'] = 'Bearer $token';
    }
    _dio.fetch(opts).then(
          (r) => handler.resolve(r),
          onError: (e) => handler.next(e as DioException),
        );
  }

  Future<bool> _refreshToken() async {
    final refreshToken = _cachedRefreshToken;
    if (refreshToken == null) return false;
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/v1/auth/token/refresh',
        data: {'refresh_token': refreshToken},
      );
      final data =
          response.data?['data'] as Map<String, dynamic>? ?? response.data!;
      updateCachedTokens(
        accessToken: data['access_token'] as String,
        refreshToken: data['refresh_token'] as String,
      );
      return true;
    } catch (_) {
      return false;
    }
  }

  static Future<void> _expireSession() async {
    if (_sessionExpired) return;
    _sessionExpired = true;
    await SecureStorageService().clearAuthTokens();
    clearCachedTokens();
    SessionEventBus.instance.fireLogout();
    SessionEventBus.instance.fireSessionExpired();
  }
}

class RetryInterceptor extends Interceptor {
  final Dio _dio;
  static const int _maxRetries = 3;

  RetryInterceptor({required Dio dio}) : _dio = dio;

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) async {
    final statusCode = err.response?.statusCode;
    final retryCount = (err.requestOptions.extra['retry_count'] as int?) ?? 0;

    final isServerError = statusCode != null && statusCode >= 500;
    final shouldRetry = isServerError && retryCount < _maxRetries;

    if (shouldRetry) {
      err.requestOptions.extra['retry_count'] = retryCount + 1;
      await Future<void>.delayed(
        Duration(milliseconds: 300 * (retryCount + 1)),
      );
      try {
        final response = await _dio.fetch(err.requestOptions);
        handler.resolve(response);
        return;
      } catch (e) {
        handler.next(e as DioException);
        return;
      }
    }

    handler.next(err);
  }
}
