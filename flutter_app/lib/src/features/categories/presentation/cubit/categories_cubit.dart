import 'package:bloc/bloc.dart';
import 'package:equatable/equatable.dart';

import '../../../../core/api/laravel_api_client.dart';
import '../../../../core/api/laravel_catalog_service.dart';
import '../../../shared/models/models.dart';
import '../../../shared/services/firestore_service.dart';

class CategoriesState extends Equatable {
  final bool isLoading;
  final List<Category> categories;
  final String? error;
  const CategoriesState({
    this.isLoading = false,
    this.categories = const [],
    this.error,
  });
  CategoriesState copyWith({
    bool? isLoading,
    List<Category>? categories,
    String? error,
    bool clearError = false,
  }) {
    return CategoriesState(
      isLoading: isLoading ?? this.isLoading,
      categories: categories ?? this.categories,
      error: clearError ? null : (error ?? this.error),
    );
  }

  @override
  List<Object?> get props => [isLoading, categories, error];
}

/// Categories are read from the Laravel API (`GET /api/categories`).
///
/// There is no Laravel API endpoint for creating/updating/deleting
/// categories yet (admin manages them on the web), so those three writes
/// still go through Firestore and are a documented gap in
/// `FLUTTER_API_CONTRACT.md`.
class CategoriesCubit extends Cubit<CategoriesState> {
  final LaravelCatalogService _api = LaravelCatalogService(LaravelApiClient());
  final FirestoreService _fs = FirestoreService();

  CategoriesCubit() : super(const CategoriesState()) {
    load();
  }

  Future<void> load() async {
    emit(state.copyWith(isLoading: true, clearError: true));
    try {
      final cats = await _api.getCategories();
      emit(state.copyWith(isLoading: false, categories: cats));
    } on ApiException catch (e) {
      emit(state.copyWith(isLoading: false, error: e.message));
    } catch (e) {
      emit(state.copyWith(isLoading: false, error: e.toString()));
    }
  }

  Future<void> create(Category c) async => _fs.createCategory(c);
  Future<void> update(Category c) async => _fs.updateCategory(c);
  Future<void> delete(String id) async => _fs.deleteCategory(id);
}
