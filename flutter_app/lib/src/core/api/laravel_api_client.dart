/// HTTP client for the Laravel API (Round 6).
///
/// One client owns: the base URL, the `Authorization: Bearer <token>`
/// header, the `Accept-Language` header, JSON encoding/decoding, and
/// translating Laravel error payloads into [ApiException].
///
/// NOTE: requires the `http` package (`http: ^1.2.0` in pubspec.yaml —
/// the coordinator owns pubspec.yaml, so this file will not compile until
/// that dependency is added).
library;

import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import 'api_config.dart';

/// Error thrown for any non-2xx Laravel response (and for transport
/// failures, where [statusCode] is null).
///
/// Laravel error shapes handled here:
/// * `{"message": "..."}` — plain error (403/404/429/500, ...).
/// * `{"message": "...", "errors": {"field": ["...", ...]}}` — 422
///   validation payload; [message] is the top-level message when present,
///   otherwise the first field error, and [errors] keeps the full map.
/// * anything else — `Request failed (HTTP <status>)`.
class ApiException implements Exception {
  /// HTTP status code, or null when the request never reached the server
  /// (no network, DNS failure, timeout).
  final int? statusCode;

  /// Human-readable message, safe to show in a snackbar.
  final String message;

  /// Full `errors` map from a 422 validation payload, if any.
  final Map<String, dynamic>? errors;

  const ApiException({this.statusCode, required this.message, this.errors});

  /// Build from a decoded Laravel error body.
  factory ApiException.fromBody(int statusCode, dynamic body) {
    String? message;
    Map<String, dynamic>? errors;
    if (body is Map<String, dynamic>) {
      message = body['message'] as String?;
      final rawErrors = body['errors'];
      if (rawErrors is Map<String, dynamic>) {
        errors = rawErrors;
        // Fall back to the first field error when there is no top-level
        // message (Laravel 422 responses usually carry both).
        message ??= _firstErrorMessage(rawErrors);
      } else if (rawErrors is Map) {
        errors = Map<String, dynamic>.from(rawErrors);
        message ??= _firstErrorMessage(errors);
      }
    } else if (body is String && body.isNotEmpty) {
      message = body;
    }
    return ApiException(
      statusCode: statusCode,
      message: message ?? 'Request failed (HTTP $statusCode)',
      errors: errors,
    );
  }

  static String? _firstErrorMessage(Map<String, dynamic> errors) {
    for (final value in errors.values) {
      if (value is List && value.isNotEmpty) return value.first.toString();
      if (value is String && value.isNotEmpty) return value;
    }
    return null;
  }

  /// True for a 401 (expired / revoked token). The client clears the
  /// stored token before throwing, so callers can treat this as
  /// "signed out".
  bool get isUnauthorized => statusCode == 401;

  /// True for a 422 validation failure ([errors] carries the field map).
  bool get isValidationError => statusCode == 422;

  @override
  String toString() => 'ApiException($statusCode): $message';
}

/// One page of a Laravel paginated list response.
///
/// Laravel pagination envelope:
/// `{data: [...], current_page, last_page, per_page, total, ...}`.
class PaginatedResult<T> {
  /// Items on this page, already mapped with the caller's `fromJson`.
  final List<T> items;

  /// 1-based page number of this result.
  final int currentPage;

  /// Last available page number.
  final int lastPage;

  /// Total item count across all pages.
  final int total;

  /// Page size the server used.
  final int perPage;

  const PaginatedResult({
    required this.items,
    required this.currentPage,
    required this.lastPage,
    required this.total,
    required this.perPage,
  });

  /// Parse a Laravel paginator object (the response body itself for most
  /// list endpoints, or the value under a wrapper key such as
  /// `notifications` — unwrap that key first).
  factory PaginatedResult.fromJson(
    Map<String, dynamic> json,
    T Function(Map<String, dynamic> json) fromItem,
  ) {
    final rawData = json['data'];
    final rawItems = rawData is List ? rawData : const <dynamic>[];
    return PaginatedResult<T>(
      items: rawItems
          .whereType<Map<String, dynamic>>()
          .map(fromItem)
          .toList(growable: false),
      currentPage: _asInt(json['current_page'], 1),
      lastPage: _asInt(json['last_page'], 1),
      total: _asInt(json['total'], rawItems.length),
      perPage: _asInt(json['per_page'], rawItems.length),
    );
  }

  /// Wrap an already-fetched plain list (for endpoints that return a bare
  /// array or a `{key: [...]}` list instead of a paginator).
  factory PaginatedResult.fromList(List<T> items) => PaginatedResult<T>(
    items: items,
    currentPage: 1,
    lastPage: 1,
    total: items.length,
    perPage: items.length,
  );

  static int _asInt(dynamic value, int fallback) {
    if (value is num) return value.toInt();
    if (value is String) return int.tryParse(value) ?? fallback;
    return fallback;
  }

  /// True when another page exists after this one.
  bool get hasNextPage => currentPage < lastPage;
}

/// Low-level HTTP client for `https://easyzaymm.com/api`.
///
/// * Sends `Accept: application/json`, `Content-Type: application/json`,
///   `Accept-Language: <locale>` (`en` or `my`) and, when a token is
///   stored, `Authorization: Bearer <token>`.
/// * Returns decoded JSON (`Map`/`List`/scalar) for 2xx responses.
/// * Throws [ApiException] for non-2xx responses; on a 401 the stored
///   token is cleared first.
/// * Token (and signed-in user id) are persisted in SharedPreferences so
///   a session survives app restarts; [LaravelAuthService.restoreSession]
///   re-validates the token with `GET /api/auth/me`.
///
/// Pass a custom [http.Client] (for example a `MockClient` in tests) via
/// the constructor; otherwise a real `http.Client` is created.
class LaravelApiClient {
  LaravelApiClient({
    http.Client? httpClient,
    String? baseUrl,
    String locale = 'en',
  }) : _http = httpClient ?? http.Client(),
       _baseUrl = (baseUrl ?? laravelApiBaseUrl).replaceAll(RegExp(r'/+$'), ''),
       _locale = supportedApiLocales.contains(locale) ? locale : 'en';

  final http.Client _http;
  final String _baseUrl;
  String _locale;

  /// Current locale sent as `Accept-Language`. Only 'en'/'my' are sent;
  /// anything else falls back to 'en'.
  String get locale => _locale;
  set locale(String value) {
    _locale = supportedApiLocales.contains(value) ? value : 'en';
  }

  /// Full API root, e.g. `https://easyzaymm.com/api`.
  String get apiRoot => '$_baseUrl$apiPath';

  String? _cachedToken;

  // ---------------------------------------------------------------- token

  /// The stored Sanctum token, or null when signed out.
  Future<String?> getToken() async {
    if (_cachedToken != null) return _cachedToken;
    final prefs = await SharedPreferences.getInstance();
    _cachedToken = prefs.getString(laravelTokenStorageKey);
    return _cachedToken;
  }

  /// Persist a Sanctum token (call after login / register / OTP login /
  /// password change, which rotates the token).
  Future<void> saveToken(String token) async {
    _cachedToken = token;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(laravelTokenStorageKey, token);
  }

  /// Forget the stored token (logout, or a 401 from the server).
  Future<void> clearToken() async {
    _cachedToken = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(laravelTokenStorageKey);
  }

  /// Id of the signed-in user (stored as a string; Laravel ids are ints).
  Future<String?> getUserId() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString(laravelUserIdStorageKey);
  }

  /// Persist the signed-in user id alongside the token.
  Future<void> saveUserId(String userId) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(laravelUserIdStorageKey, userId);
  }

  /// Forget the stored user id.
  Future<void> clearUserId() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(laravelUserIdStorageKey);
  }

  /// Forget both the token and the user id.
  Future<void> clearSession() async {
    await clearToken();
    await clearUserId();
  }

  // ------------------------------------------------------------ verbs

  /// `GET <apiRoot><path>?<query>` — returns the decoded JSON body
  /// (usually a `Map<String, dynamic>`).
  Future<dynamic> get(String path, {Map<String, String>? query}) =>
      _request('GET', path, query: query);

  /// `POST <apiRoot><path>` with an optional JSON body.
  Future<dynamic> post(String path, {Map<String, dynamic>? body}) =>
      _request('POST', path, body: body);

  /// `PATCH <apiRoot><path>` with an optional JSON body.
  Future<dynamic> patch(String path, {Map<String, dynamic>? body}) =>
      _request('PATCH', path, body: body);

  /// `PUT <apiRoot><path>` with an optional JSON body.
  Future<dynamic> put(String path, {Map<String, dynamic>? body}) =>
      _request('PUT', path, body: body);

  /// `DELETE <apiRoot><path>`.
  Future<dynamic> delete(String path) => _request('DELETE', path);

  /// `GET` a Laravel paginator (response body is the pagination envelope)
  /// and map its `data` array with [fromItem].
  Future<PaginatedResult<T>> getPage<T>(
    String path,
    T Function(Map<String, dynamic> json) fromItem, {
    Map<String, String>? query,
  }) async {
    final json = await get(path, query: query);
    if (json is! Map<String, dynamic>) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return PaginatedResult<T>.fromJson(json, fromItem);
  }

  /// `GET` an endpoint whose list lives under [listKey] in the response
  /// body (e.g. `{"addresses": [...]}` or `{"banners": [...]}`) and map
  /// each entry with [fromItem].
  Future<List<T>> getList<T>(
    String path,
    String listKey,
    T Function(Map<String, dynamic> json) fromItem, {
    Map<String, String>? query,
  }) async {
    final json = await get(path, query: query);
    if (json is! Map<String, dynamic>) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    final raw = json[listKey];
    if (raw is! List) return const [];
    return raw
        .whereType<Map<String, dynamic>>()
        .map(fromItem)
        .toList(growable: false);
  }

  /// Unwrap a single object under [key] in a `{"key": {...}}` response
  /// (e.g. `{"product": {...}}`, `{"user": {...}}`). Returns null when
  /// the key is absent or not an object.
  static Map<String, dynamic>? unwrapObject(dynamic json, String key) {
    if (json is Map<String, dynamic>) {
      final value = json[key];
      if (value is Map<String, dynamic>) return value;
    }
    return null;
  }

  // ------------------------------------------------------------ internals

  Future<dynamic> _request(
    String method,
    String path, {
    Map<String, String>? query,
    Map<String, dynamic>? body,
  }) async {
    final uri = Uri.parse(
      '$apiRoot$path',
    ).replace(queryParameters: query?.isEmpty ?? true ? null : query);
    final headers = <String, String>{
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'Accept-Language': _locale,
    };
    final token = await getToken();
    if (token != null && token.isNotEmpty) {
      headers['Authorization'] = 'Bearer $token';
    }

    late http.Response response;
    try {
      final encodedBody = body == null ? null : jsonEncode(body);
      response = await switch (method) {
        'GET' => _http.get(uri, headers: headers),
        'POST' => _http.post(uri, headers: headers, body: encodedBody),
        'PATCH' => _http.patch(uri, headers: headers, body: encodedBody),
        'PUT' => _http.put(uri, headers: headers, body: encodedBody),
        'DELETE' => _http.delete(uri, headers: headers),
        _ => throw ArgumentError('Unsupported method $method'),
      }.timeout(const Duration(seconds: 30));
    } on TimeoutException {
      throw const ApiException(message: 'Request timed out. Check connection.');
    } catch (e) {
      if (e is ApiException) rethrow;
      throw ApiException(message: 'Network error: $e');
    }

    final decoded = response.body.isEmpty ? null : _tryDecode(response.body);

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded;
    }
    if (response.statusCode == 401) {
      // Expired / revoked token: forget it so the app treats the user
      // as signed out instead of retrying with a dead token.
      await clearToken();
    }
    throw ApiException.fromBody(response.statusCode, decoded);
  }

  static dynamic _tryDecode(String body) {
    try {
      return jsonDecode(body);
    } catch (_) {
      return body;
    }
  }

  /// Generate an idempotency key for POSTs that require one (orders,
  /// POS sales, stock adjustments, expenses). The server replays the
  /// original response when the same key is sent twice. Keys must match
  /// `/^[A-Za-z0-9._:-]+$/` and are at most 100 chars.
  static String newIdempotencyKey([String prefix = 'key']) {
    final random = Random().nextInt(1 << 32).toRadixString(16);
    return '${prefix}_${DateTime.now().millisecondsSinceEpoch}_$random';
  }
}
