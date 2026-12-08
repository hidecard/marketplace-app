import 'package:bloc/bloc.dart';
import 'package:equatable/equatable.dart';

import '../../../../core/api/laravel_api_client.dart';
import '../../../../core/api/laravel_catalog_service.dart';
import '../../../shared/models/models.dart';

class ShopsState extends Equatable {
  final bool isLoading;
  final List<Shop> shops;
  final String? error;

  const ShopsState({this.isLoading = false, this.shops = const [], this.error});

  ShopsState copyWith({
    bool? isLoading,
    List<Shop>? shops,
    String? error,
    bool clearError = false,
  }) {
    return ShopsState(
      isLoading: isLoading ?? this.isLoading,
      shops: shops ?? this.shops,
      error: clearError ? null : (error ?? this.error),
    );
  }

  @override
  List<Object?> get props => [isLoading, shops, error];
}

/// Verified shops from the Laravel API (`GET /api/shops`, which only
/// returns verified shops). The old Firestore stream is no longer used
/// here; callers re-invoke [loadVerified] to refresh.
class ShopsCubit extends Cubit<ShopsState> {
  final LaravelCatalogService _api = LaravelCatalogService(LaravelApiClient());

  ShopsCubit() : super(const ShopsState());

  Future<void> loadVerified({int? limit}) async {
    emit(state.copyWith(isLoading: true, clearError: true));
    try {
      final page = await _api.getShops();
      final shops = page.items;
      final list = limit != null && shops.length > limit
          ? shops.sublist(0, limit)
          : shops;
      emit(state.copyWith(isLoading: false, shops: list));
    } on ApiException catch (e) {
      emit(state.copyWith(isLoading: false, error: e.message));
    } catch (e) {
      emit(state.copyWith(isLoading: false, error: e.toString()));
    }
  }
}
