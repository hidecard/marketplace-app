import 'package:bloc/bloc.dart';
import 'package:equatable/equatable.dart';

import '../../../../core/api/laravel_api_client.dart';
import '../../../../core/api/laravel_auth_service.dart';
import '../../../../core/api/laravel_catalog_service.dart';
import '../../../shared/models/models.dart';

/// Authentication state.
///
/// Auth is served by the Laravel API (Sanctum Bearer token, hashed
/// PhoneOtp codes — see `LaravelAuthService`). There is no Firebase Auth
/// session in this cubit any more; `appUser` is the Laravel user and
/// `pendingPhoneNumber` is the phone awaiting an OTP code.
class AuthState extends Equatable {
  final bool isLoading;
  final bool isAuthenticated;
  final AppUser? appUser;
  final bool isAdmin;
  final Shop? shop;
  final String? pendingPhoneNumber;
  final String? error;

  const AuthState({
    this.isLoading = false,
    this.isAuthenticated = false,
    this.appUser,
    this.isAdmin = false,
    this.shop,
    this.pendingPhoneNumber,
    this.error,
  });

  bool get needsProfileSetup =>
      isAuthenticated &&
      (appUser == null ||
          appUser!.displayName.trim().isEmpty ||
          appUser!.displayName == 'User');

  AuthState copyWith({
    bool? isLoading,
    bool? isAuthenticated,
    AppUser? appUser,
    bool? isAdmin,
    Shop? shop,
    String? pendingPhoneNumber,
    String? error,
    bool clearError = false,
    bool clearShop = false,
    bool clearPendingPhone = false,
  }) {
    return AuthState(
      isLoading: isLoading ?? this.isLoading,
      isAuthenticated: isAuthenticated ?? this.isAuthenticated,
      appUser: appUser ?? this.appUser,
      isAdmin: isAdmin ?? this.isAdmin,
      shop: clearShop ? null : (shop ?? this.shop),
      pendingPhoneNumber:
          clearPendingPhone ? null : (pendingPhoneNumber ?? this.pendingPhoneNumber),
      error: clearError ? null : (error ?? this.error),
    );
  }

  @override
  List<Object?> get props => [
        isLoading,
        isAuthenticated,
        appUser?.uid,
        isAdmin,
        shop?.id,
        pendingPhoneNumber,
        error,
      ];
}

class AuthCubit extends Cubit<AuthState> {
  final LaravelAuthService _auth =
      LaravelAuthService(LaravelApiClient());
  final LaravelCatalogService _catalog =
      LaravelCatalogService(LaravelApiClient());

  AuthCubit() : super(const AuthState());

  /// Restores a saved Sanctum token, if any, and loads the current user.
  Future<void> checkAuthStatus() async {
    emit(state.copyWith(isLoading: true, clearError: true));
    try {
      final user = await _auth.restoreSession();
      if (user == null) {
        emit(const AuthState());
        return;
      }
      emit(state.copyWith(
        isLoading: false,
        isAuthenticated: true,
        appUser: user,
        isAdmin: user.isAdmin,
        clearError: true,
      ));
      await _loadShop();
    } catch (e) {
      emit(state.copyWith(isLoading: false, error: e.toString()));
    }
  }

  Future<void> signInWithEmailAndPassword(String email, String password) async {
    emit(state.copyWith(isLoading: true, clearError: true));
    try {
      final result = await _auth.login(email: email, password: password);
      await _emitSignedIn(result.user);
    } on ApiException catch (e) {
      emit(state.copyWith(isLoading: false, error: e.message));
    } catch (e) {
      emit(state.copyWith(isLoading: false, error: e.toString()));
    }
  }

  Future<void> signUpWithEmailAndPassword(
      String email, String password, String displayName) async {
    emit(state.copyWith(isLoading: true, clearError: true));
    try {
      final result = await _auth.register(
        name: displayName,
        email: email,
        password: password,
      );
      await _emitSignedIn(result.user);
    } on ApiException catch (e) {
      emit(state.copyWith(isLoading: false, error: e.message));
    } catch (e) {
      emit(state.copyWith(isLoading: false, error: e.toString()));
    }
  }

  /// Requests a login OTP for [phoneNumber] via the Laravel API
  /// (`POST /api/auth/send-otp`, purpose `login`). The code is never
  /// returned to the client; in production it is delivered by SMS.
  Future<void> sendPhoneOtp(String phoneNumber) async {
    emit(state.copyWith(isLoading: true, clearError: true, clearPendingPhone: true));
    try {
      await _auth.requestPhoneOtp(phoneNumber: phoneNumber, purpose: 'login');
      emit(state.copyWith(
        isLoading: false,
        pendingPhoneNumber: phoneNumber,
      ));
    } on ApiException catch (e) {
      emit(state.copyWith(isLoading: false, error: e.message));
    } catch (e) {
      emit(state.copyWith(isLoading: false, error: e.toString()));
    }
  }

  /// Verifies the OTP for the phone stored by [sendPhoneOtp] and signs in.
  Future<void> verifyPhoneOtp(String smsCode) async {
    final phone = state.pendingPhoneNumber;
    if (phone == null) {
      emit(state.copyWith(error: 'No OTP request in progress'));
      return;
    }
    emit(state.copyWith(isLoading: true, clearError: true));
    try {
      final result = await _auth.verifyPhoneOtp(
        phoneNumber: phone,
        code: smsCode,
        purpose: 'login',
      );
      await _emitSignedIn(result.user, clearPendingPhone: true);
    } on ApiException catch (e) {
      emit(state.copyWith(isLoading: false, error: e.message));
    } catch (e) {
      emit(state.copyWith(isLoading: false, error: e.toString()));
    }
  }

  Future<void> sendPasswordReset(String email) async {
    emit(state.copyWith(isLoading: true, clearError: true));
    try {
      await _auth.forgotPassword(email);
      emit(state.copyWith(isLoading: false));
    } on ApiException catch (e) {
      emit(state.copyWith(isLoading: false, error: e.message));
    } catch (e) {
      emit(state.copyWith(isLoading: false, error: e.toString()));
    }
  }

  Future<void> _emitSignedIn(AppUser user, {bool clearPendingPhone = false}) async {
    emit(state.copyWith(
      isLoading: false,
      isAuthenticated: true,
      appUser: user,
      isAdmin: user.isAdmin,
      clearError: true,
      clearPendingPhone: clearPendingPhone,
    ));
    await _loadShop();
  }

  Future<void> _loadShop() async {
    try {
      final shop = await _catalog.getMyShop();
      if (shop != null) {
        emit(state.copyWith(shop: shop));
      }
    } catch (_) {
      // No shop (or shop endpoint unavailable) — not an auth failure.
    }
  }

  Future<void> setShop(Shop shop) async {
    emit(state.copyWith(shop: shop));
  }

  Future<void> updateAppUser(AppUser updated) async {
    try {
      final saved = await _auth.updateProfile(
        name: updated.displayName,
        phoneNumber: updated.phoneNumber,
      );
      emit(state.copyWith(appUser: saved, isAdmin: saved.isAdmin));
    } on ApiException catch (e) {
      emit(state.copyWith(error: e.message));
    } catch (e) {
      emit(state.copyWith(error: e.toString()));
    }
  }

  /// Completes the profile on the server (`POST /api/auth/profile/complete`).
  /// Requires a verified phone number; the server rejects otherwise.
  Future<void> markProfileComplete() async {
    final user = state.appUser;
    if (user == null || user.phoneNumber == null) return;
    try {
      await LaravelApiClient().post(
        '/auth/profile/complete',
        body: {'phone_number': user.phoneNumber},
      );
    } on ApiException catch (e) {
      emit(state.copyWith(error: e.message));
    } catch (e) {
      emit(state.copyWith(error: e.toString()));
    }
  }

  Future<void> signOut() async {
    try {
      await _auth.logout();
    } catch (_) {
      // Logout is best-effort; the local session is cleared regardless.
    }
    emit(const AuthState());
  }

  void clearError() {
    emit(state.copyWith(clearError: true));
  }
}
