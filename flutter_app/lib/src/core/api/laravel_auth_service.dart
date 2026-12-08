/// Auth against the Laravel API (Round 6).
///
/// Endpoints (`/api/auth/...`, Sanctum Bearer tokens):
/// * `POST /auth/register` `{name, email, password, password_confirmation,
///   phone_number?}` → `{user, token, ability}` (201)
/// * `POST /auth/login` `{email, password}` → `{user, token, ability}`
/// * `GET /auth/me` → `{user}` (401 when the token is dead)
/// * `POST /auth/logout` → `{message}` (deletes the current token)
/// * `POST /auth/send-otp` `{phone_number, purpose}` → `{message,
///   expires_in}` — the code is NEVER returned; with no SMS provider
///   configured production cannot deliver it (see [requestPhoneOtp]).
/// * `POST /auth/verify-otp` `{phone_number, code, purpose}` — for
///   `purpose=login` returns `{user, token}`; for `verification` returns
///   only `{message}`; for `password_reset` returns `{reset_token}`.
/// * `POST /auth/forgot-password` `{email}` — sends an email reset link.
/// * `POST /auth/reset-password` `{token, email, password,
///   password_confirmation}` — email-link flow, not OTP.
/// * `PATCH /auth/profile` `{name?, phone_number?, region?}` → `{user}`
///   (changing `phone_number` resets `phone_verified` server-side).
/// * `POST /auth/change-password` `{current_password, password,
///   password_confirmation}` → `{user, token}` — the server revokes ALL
///   tokens and returns a fresh one, which is persisted here.
/// * `POST /auth/phone/verify` `{challenge_id, code}` (authed) — verifies
///   the phone number of the signed-in user via the challenge flow from
///   `POST /auth/phone/request`.
///
/// The token + user id are persisted through [LaravelApiClient]
/// (SharedPreferences) so [restoreSession] can revive a session after an
/// app restart.
library;

import '../api/laravel_api_client.dart';
import '../../features/shared/models/models.dart';

/// Auth calls against the Laravel backend. One instance per app; it owns
/// no UI state — callers (AuthCubit) translate results/errors.
class LaravelAuthService {
  LaravelAuthService(this._client);

  final LaravelApiClient _client;

  /// Email + password sign-in. Persists the token and user id.
  Future<({AppUser user, String token})> login({
    required String email,
    required String password,
  }) async {
    final json = await _client.post(
      '/auth/login',
      body: {'email': email, 'password': password},
    );
    return _persistAuth(json);
  }

  /// Create an account. The server requires `password_confirmation`, so
  /// the same password is sent twice. Persists the token and user id.
  Future<({AppUser user, String token})> register({
    required String name,
    required String email,
    required String password,
    String? phoneNumber,
  }) async {
    final json = await _client.post(
      '/auth/register',
      body: {
        'name': name,
        'email': email,
        'password': password,
        'password_confirmation': password,
        if (phoneNumber != null && phoneNumber.isNotEmpty)
          'phone_number': phoneNumber,
      },
    );
    return _persistAuth(json);
  }

  /// Return the signed-in user when a token is stored, else null.
  /// A 401 clears the stored token (the client does this already) and
  /// yields null instead of throwing.
  Future<AppUser?> restoreSession() async {
    final token = await _client.getToken();
    if (token == null || token.isEmpty) return null;
    try {
      final json = await _client.get('/auth/me');
      final userJson = LaravelApiClient.unwrapObject(json, 'user');
      if (userJson == null) return null;
      final user = AppUser.fromJson(userJson);
      await _client.saveUserId(user.uid);
      return user;
    } on ApiException catch (e) {
      if (e.isUnauthorized) return null;
      rethrow;
    }
  }

  /// Sign out: tell the server to delete the current token (failures are
  /// ignored — the local session is cleared regardless) and forget the
  /// stored token + user id.
  Future<void> logout() async {
    try {
      await _client.post('/auth/logout');
    } catch (_) {
      // The token may already be dead; signing out locally is what matters.
    }
    await _client.clearSession();
  }

  /// Ask the server to send a 6-digit OTP by SMS.
  ///
  /// `purpose` is `login`, `verification` or `password_reset`.
  /// The response is only `{message, expires_in}` (10 minutes) — the code
  /// is never returned. NOTE: production has no SMS provider wired up yet,
  /// so until one is configured the code cannot actually be delivered;
  /// in local/testing the server logs it instead.
  Future<void> requestPhoneOtp({
    required String phoneNumber,
    String purpose = 'login',
  }) async {
    await _client.post(
      '/auth/send-otp',
      body: {'phone_number': phoneNumber, 'purpose': purpose},
    );
  }

  /// Verify an OTP. For `purpose=login` the server returns `{user, token}`
  /// and the session is persisted. For the other purposes the server
  /// returns no session (`verification` → `{message}`, `password_reset` →
  /// `{reset_token}`), so this throws an [ApiException] explaining that
  /// no session was returned — use [requestPhoneOtp]/[verifyPhoneOtp]
  /// with `purpose='login'` for sign-in, and the email flow for password
  /// reset (see [resetPassword]).
  Future<({AppUser user, String token})> verifyPhoneOtp({
    required String phoneNumber,
    required String code,
    String purpose = 'login',
  }) async {
    final json = await _client.post(
      '/auth/verify-otp',
      body: {'phone_number': phoneNumber, 'code': code, 'purpose': purpose},
    );
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    if (map['user'] is Map<String, dynamic> && map['token'] is String) {
      return _persistAuth(map);
    }
    throw ApiException(
      statusCode: 422,
      message:
          (map['message'] as String?) ??
          'OTP verified but no session was returned for purpose "$purpose".',
    );
  }

  /// Request a verification challenge for the signed-in user's phone:
  /// `POST /auth/phone/request` returns `{challenge_id, ...}` (202).
  /// Pair with [verifyPhoneWithChallenge].
  Future<int> requestPhoneChallenge({required String phoneNumber}) async {
    final json = await _client.post(
      '/auth/phone/request',
      body: {'phone_number': phoneNumber},
    );
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    final id = map['challenge_id'];
    if (id is int) return id;
    throw const ApiException(message: 'Unexpected response from server');
  }

  /// Verify the signed-in user's phone number via the challenge flow:
  /// `POST /auth/phone/request` issues a `challenge_id`, then this call
  /// checks `{challenge_id, code}`. Returns the updated user.
  /// (The challenge-issuing request itself is not wrapped here — it takes
  /// only `{phone_number}` and returns `{message, challenge_id,
  /// expires_in, delivery}`.)
  Future<AppUser> verifyPhoneWithChallenge({
    required int challengeId,
    required String code,
  }) async {
    final json = await _client.post(
      '/auth/phone/verify',
      body: {'challenge_id': challengeId, 'code': code},
    );
    final userJson = LaravelApiClient.unwrapObject(json, 'user');
    if (userJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return AppUser.fromJson(userJson);
  }

  /// Request an emailed password-reset link. (Email flow, not OTP.)
  Future<void> forgotPassword(String email) async {
    await _client.post('/auth/forgot-password', body: {'email': email});
  }

  /// Complete the emailed password-reset flow.
  Future<void> resetPassword({
    required String email,
    required String token,
    required String password,
    required String passwordConfirmation,
  }) async {
    await _client.post(
      '/auth/reset-password',
      body: {
        'token': token,
        'email': email,
        'password': password,
        'password_confirmation': passwordConfirmation,
      },
    );
  }

  /// Update the signed-in user's name and/or phone number.
  /// Returns the updated user. NOTE: changing the phone number resets
  /// `phone_verified` on the server — the app must re-verify afterwards.
  Future<AppUser> updateProfile({String? name, String? phoneNumber}) async {
    final json = await _client.patch(
      '/auth/profile',
      body: {
        if (name != null) 'name': name,
        if (phoneNumber != null) 'phone_number': phoneNumber,
      },
    );
    final userJson = LaravelApiClient.unwrapObject(json, 'user');
    if (userJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return AppUser.fromJson(userJson);
  }

  /// Change password. The server revokes ALL tokens (including this
  /// session's) and returns a fresh token, which is persisted here so the
  /// user stays signed in.
  Future<void> changePassword({
    required String currentPassword,
    required String password,
    required String passwordConfirmation,
  }) async {
    final json = await _client.post(
      '/auth/change-password',
      body: {
        'current_password': currentPassword,
        'password': password,
        'password_confirmation': passwordConfirmation,
      },
    );
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    final token = map['token'];
    if (token is String && token.isNotEmpty) {
      await _client.saveToken(token);
    }
    final userJson = LaravelApiClient.unwrapObject(map, 'user');
    if (userJson != null) {
      await _client.saveUserId(AppUser.fromJson(userJson).uid);
    }
  }

  // ------------------------------------------------------------ helpers

  /// Parse a `{user, token}` response, persist both, and return them.
  Future<({AppUser user, String token})> _persistAuth(dynamic json) async {
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    final userJson = LaravelApiClient.unwrapObject(map, 'user');
    final token = map['token'];
    if (userJson == null || token is! String || token.isEmpty) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    final user = AppUser.fromJson(userJson);
    await _client.saveToken(token);
    await _client.saveUserId(user.uid);
    return (user: user, token: token);
  }
}
