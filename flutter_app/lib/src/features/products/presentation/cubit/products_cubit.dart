import 'package:bloc/bloc.dart';
import 'package:equatable/equatable.dart';

import '../../../../core/api/laravel_api_client.dart';
import '../../../../core/api/laravel_catalog_service.dart';
import '../../../shared/models/models.dart';

enum ProductFilter { all, newArrivals, popular, priceLowHigh, priceHighLow }

class ProductsState extends Equatable {
  final bool isLoading;
  final List<Product> products;
  final String? searchQuery;
  final String? categoryId;
  final ProductCondition? condition;
  final double? minPrice;
  final double? maxPrice;
  final bool? verifiedOnly;
  final ProductFilter filter;
  final String? error;

  const ProductsState({
    this.isLoading = false,
    this.products = const [],
    this.searchQuery,
    this.categoryId,
    this.condition,
    this.minPrice,
    this.maxPrice,
    this.verifiedOnly,
    this.filter = ProductFilter.all,
    this.error,
  });

  ProductsState copyWith({
    bool? isLoading,
    List<Product>? products,
    String? searchQuery,
    String? categoryId,
    ProductCondition? condition,
    double? minPrice,
    double? maxPrice,
    bool? verifiedOnly,
    ProductFilter? filter,
    String? error,
    bool clearError = false,
    bool clearCondition = false,
  }) {
    return ProductsState(
      isLoading: isLoading ?? this.isLoading,
      products: products ?? this.products,
      searchQuery: searchQuery ?? this.searchQuery,
      categoryId: categoryId ?? this.categoryId,
      condition: clearCondition ? null : (condition ?? this.condition),
      minPrice: minPrice ?? this.minPrice,
      maxPrice: maxPrice ?? this.maxPrice,
      verifiedOnly: verifiedOnly ?? this.verifiedOnly,
      filter: filter ?? this.filter,
      error: clearError ? null : (error ?? this.error),
    );
  }

  @override
  List<Object?> get props => [
    isLoading,
    products,
    searchQuery,
    categoryId,
    condition,
    minPrice,
    maxPrice,
    verifiedOnly,
    filter,
    error,
  ];
}

/// Product browsing backed by the Laravel API (`GET /api/products`).
///
/// The Laravel API has no `views` column, so "popular" falls back to
/// featured products, and there is no server-side price range — min/max
/// price is applied client-side after the fetch.
class ProductsCubit extends Cubit<ProductsState> {
  final LaravelCatalogService _api = LaravelCatalogService(LaravelApiClient());

  ProductsCubit() : super(const ProductsState());

  List<Product> _applyClientFilters(List<Product> products) {
    var list = products;
    if (state.condition != null) {
      list = list.where((p) => p.condition == state.condition).toList();
    }
    if (state.minPrice != null) {
      list = list.where((p) => p.price >= state.minPrice!).toList();
    }
    if (state.maxPrice != null) {
      list = list.where((p) => p.price <= state.maxPrice!).toList();
    }
    switch (state.filter) {
      case ProductFilter.priceLowHigh:
        list = [...list]..sort((a, b) => a.price.compareTo(b.price));
      case ProductFilter.priceHighLow:
        list = [...list]..sort((a, b) => b.price.compareTo(a.price));
      case ProductFilter.newArrivals:
        list = [...list]
          ..sort(
            (a, b) => (b.createdAt ?? DateTime.fromMillisecondsSinceEpoch(0))
                .compareTo(
                  a.createdAt ?? DateTime.fromMillisecondsSinceEpoch(0),
                ),
          );
      case ProductFilter.all:
      case ProductFilter.popular:
        break;
    }
    return list;
  }

  Future<void> _load(Future<List<Product>> Function() fetch) async {
    emit(state.copyWith(isLoading: true, clearError: true));
    try {
      final products = await fetch();
      emit(
        state.copyWith(
          isLoading: false,
          products: _applyClientFilters(products),
        ),
      );
    } on ApiException catch (e) {
      emit(state.copyWith(isLoading: false, error: e.message));
    } catch (e) {
      emit(state.copyWith(isLoading: false, error: e.toString()));
    }
  }

  void loadAll({int? limit}) {
    _load(() async => (await _api.getProducts(perPage: limit)).items);
  }

  void loadFeatured({int limit = 4}) {
    _load(
      () async =>
          (await _api.getProducts(featured: true, perPage: limit)).items,
    );
  }

  void loadRecent({int limit = 20}) {
    _load(
      () async => (await _api.getProducts(
        sortBy: 'created_at',
        sortDir: 'desc',
        perPage: limit,
      )).items,
    );
  }

  void loadByCategory(String categoryId) {
    final id = int.tryParse(categoryId);
    if (id == null) {
      emit(state.copyWith(isLoading: false, products: const []));
      return;
    }
    emit(
      state.copyWith(isLoading: true, categoryId: categoryId, clearError: true),
    );
    _load(
      () async => (await _api.getProducts(categoryId: id, perPage: 50)).items,
    );
  }

  void loadByShop(String shopId) {
    final id = int.tryParse(shopId);
    if (id == null) {
      emit(state.copyWith(isLoading: false, products: const []));
      return;
    }
    _load(() async => (await _api.getProducts(shopId: id, perPage: 50)).items);
  }

  void search(String query) {
    emit(state.copyWith(searchQuery: query, isLoading: true, clearError: true));
    _load(
      () async => (await _api.getProducts(
        search: query.isEmpty ? null : query,
        verifiedShop: state.verifiedOnly == true ? true : null,
        condition: state.condition == null
            ? null
            : productConditionToString(state.condition!),
        perPage: 50,
      )).items,
    );
  }

  void setCondition(ProductCondition? condition) {
    emit(
      state.copyWith(condition: condition, clearCondition: condition == null),
    );
  }

  void setPriceRange(double? min, double? max) {
    emit(state.copyWith(minPrice: min, maxPrice: max));
  }

  void setVerifiedOnly(bool? v) {
    emit(state.copyWith(verifiedOnly: v));
  }

  void setFilter(ProductFilter f) {
    emit(state.copyWith(filter: f));
  }

  Future<Product?> getProduct(String id) async {
    try {
      return await _api.getProduct(id);
    } catch (e) {
      emit(state.copyWith(error: e.toString()));
      return null;
    }
  }

  Future<void> deleteProduct(String id) async {
    await _api.deleteSellerProduct(id);
  }
}
