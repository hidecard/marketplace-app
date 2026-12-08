/// Configuration for the Laravel API client (Round 6).
///
/// The Flutter app talks to the Laravel backend over plain HTTPS + JSON.
/// There is no `/v1` prefix: every endpoint lives under `/api` on the
/// production host. Auth is a Sanctum Bearer token stored in
/// SharedPreferences (see [LaravelApiClient]).
///
/// Override the host at build time with:
/// `flutter run --dart-define=LARAVEL_API_BASE_URL=https://staging.example.com`
library;

/// Default production host (no trailing slash, no `/api` suffix).
const String defaultBaseUrl = 'https://easyzaymm.com';

/// Path prefix for every Laravel API route.
const String apiPath = '/api';

/// Base URL overridable via `--dart-define=LARAVEL_API_BASE_URL=<host>`.
/// The value is a host only (for example `https://easyzaymm.com`); the
/// `/api` prefix is appended by [LaravelApiClient].
const String laravelApiBaseUrl = String.fromEnvironment(
  'LARAVEL_API_BASE_URL',
  defaultValue: defaultBaseUrl,
);

/// SharedPreferences key for the Sanctum Bearer token.
const String laravelTokenStorageKey = 'laravel_api_token';

/// SharedPreferences key for the id of the currently signed-in user
/// (stored as a string; the Laravel id is an integer).
const String laravelUserIdStorageKey = 'laravel_api_user_id';

/// The two locales the backend localises for (`Accept-Language` header
/// and Laravel `SetLocale` middleware). Anything else falls back to 'en'.
const List<String> supportedApiLocales = <String>['en', 'my'];
