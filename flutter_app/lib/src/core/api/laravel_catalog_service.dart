/// Catalog / orders / chat / seller / business / admin calls against the
/// Laravel API (Round 6).
///
/// All ids are `String` here to match the Flutter models; they are parsed
/// to `int` for Laravel paths and bodies. Money arrives from Laravel as
/// decimal strings (e.g. `"15000.00"`) and is parsed by the models'
/// `fromJson` factories.
///
/// Response envelopes (see `FLUTTER_API_CONTRACT.md` for the full table):
/// * List endpoints mostly return the Laravel paginator directly
///   (`{data, current_page, last_page, total}`); a few wrap it
///   (`{"notifications": <paginator>, "unread_count": n}`) or return a
///   plain list under a key (`{"addresses": [...]}`, `{"banners": [...]}`).
/// * Single-object endpoints wrap the object (`{"product": {...}}`,
///   `{"order": {...}}`, ...); the service unwraps those keys.
/// * Mutations that are idempotent return a `replayed: true` flag when the
///   same `idempotency_key` was already processed — surfaced here as the
///   `replayed` field of the returned record.
///
/// Endpoints marked "Round 6" below did not exist before this round and
/// were added by the coordinator alongside this client:
/// `GET /api/banners`, `shop_id` + `featured` filters on
/// `GET /api/products`.
library;

import 'laravel_api_client.dart';
import '../../features/shared/models/models.dart';

/// All non-auth Laravel calls, grouped by area. Construct once with a
/// [LaravelApiClient] and share it with [LaravelAuthService] so the token
/// and locale stay in sync.
class LaravelCatalogService {
  LaravelCatalogService(this._client);

  final LaravelApiClient _client;

  // ================================================================ products

  /// `GET /api/products` — only `status=active` products, paginated.
  ///
  /// Filters: `search` (name/description/brand/shop), `categoryId`
  /// (Laravel `category_id` string), `shopId` (Round 6 server filter),
  /// `condition` (`new|used|refurbished`), `verifiedShop`, `featured`
  /// (Round 6 server filter on `is_featured`), `sortBy`
  /// (`price|created_at`), `sortDir` (`asc|desc`).
  Future<PaginatedResult<Product>> getProducts({
    String? search,
    int? categoryId,
    int? shopId,
    String? condition,
    bool? verifiedShop,
    bool? featured,
    String? sortBy,
    String? sortDir,
    int? page,
    int? perPage,
  }) {
    final query = <String, String>{
      if (search != null && search.isNotEmpty) 'search': search,
      if (categoryId != null) 'category_id': '$categoryId',
      if (shopId != null) 'shop_id': '$shopId',
      if (condition != null && condition.isNotEmpty) 'condition': condition,
      if (verifiedShop != null) 'verified_shop': verifiedShop ? '1' : '0',
      if (featured != null) 'featured': featured ? '1' : '0',
      if (sortBy != null && sortBy.isNotEmpty) 'sort_by': sortBy,
      if (sortDir != null && sortDir.isNotEmpty) 'sort_dir': sortDir,
      if (page != null) 'page': '$page',
      if (perPage != null) 'per_page': '$perPage',
    };
    return _client.getPage('/products', Product.fromJson, query: query);
  }

  /// `GET /api/products/{id}` — null on 404 (inactive products 404 too).
  Future<Product?> getProduct(String id) async {
    try {
      final json = await _client.get('/products/$id');
      final productJson = LaravelApiClient.unwrapObject(json, 'product');
      return productJson == null ? null : Product.fromJson(productJson);
    } on ApiException catch (e) {
      if (e.statusCode == 404) return null;
      rethrow;
    }
  }

  /// `GET /api/categories` — paginated envelope; returns the first page
  /// (up to 100) as a plain list. Fields: `id, parent_id, name, slug,
  /// icon_url, is_active, sort_order`.
  Future<List<Category>> getCategories() async {
    final page = await _client.getPage<Category>(
      '/categories',
      Category.fromJson,
      query: const {'per_page': '100'},
    );
    return page.items;
  }

  // ================================================================== shops

  /// `GET /api/shops?q=` — verified shops only (server-side), paginated.
  Future<PaginatedResult<Shop>> getShops({String? query}) {
    return _client.getPage(
      '/shops',
      Shop.fromJson,
      query: {if (query != null && query.isNotEmpty) 'q': query},
    );
  }

  /// `GET /api/shops/{id}` — null on 404 (unverified shops 404 too).
  Future<Shop?> getShop(String id) async {
    try {
      final json = await _client.get('/shops/$id');
      final shopJson = LaravelApiClient.unwrapObject(json, 'shop');
      return shopJson == null ? null : Shop.fromJson(shopJson);
    } on ApiException catch (e) {
      if (e.statusCode == 404) return null;
      rethrow;
    }
  }

  /// `GET /api/shop/me` — the signed-in user's own shop (with its
  /// verification requests), or null when the user has no shop (404).
  Future<Shop?> getMyShop() async {
    try {
      final json = await _client.get('/shop/me');
      final shopJson = LaravelApiClient.unwrapObject(json, 'shop');
      return shopJson == null ? null : Shop.fromJson(shopJson);
    } on ApiException catch (e) {
      if (e.statusCode == 404) return null;
      rethrow;
    }
  }

  /// `POST /api/shop` — create the signed-in user's shop. The caller
  /// becomes role `seller` (unless admin). Returns the created shop.
  Future<Shop> createShop({
    required String name,
    String? description,
    required String phone,
    required String address,
    double? latitude,
    double? longitude,
    Map<String, dynamic>? openingHours,
    String? facebookUrl,
    String? instagramUrl,
    String? tiktokUrl,
    String? websiteUrl,
    String? logoUrl,
    String? coverUrl,
  }) async {
    final json = await _client.post(
      '/shop',
      body: {
        'name': name,
        if (description != null) 'description': description,
        'phone': phone,
        'address': address,
        if (latitude != null) 'latitude': latitude,
        if (longitude != null) 'longitude': longitude,
        if (openingHours != null) 'opening_hours': openingHours,
        if (facebookUrl != null) 'facebook_url': facebookUrl,
        if (instagramUrl != null) 'instagram_url': instagramUrl,
        if (tiktokUrl != null) 'tiktok_url': tiktokUrl,
        if (websiteUrl != null) 'website_url': websiteUrl,
        if (logoUrl != null) 'logo_url': logoUrl,
        if (coverUrl != null) 'cover_url': coverUrl,
      },
    );
    final shopJson = LaravelApiClient.unwrapObject(json, 'shop');
    if (shopJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return Shop.fromJson(shopJson);
  }

  /// `PATCH /api/shop/me` — update the signed-in user's own shop.
  /// Only the fields passed are sent.
  Future<Shop> updateMyShop({
    String? name,
    String? description,
    String? phone,
    String? address,
    double? latitude,
    double? longitude,
    Map<String, dynamic>? openingHours,
    String? facebookUrl,
    String? instagramUrl,
    String? tiktokUrl,
    String? websiteUrl,
    String? logoUrl,
    String? coverUrl,
  }) async {
    final json = await _client.patch(
      '/shop/me',
      body: {
        if (name != null) 'name': name,
        if (description != null) 'description': description,
        if (phone != null) 'phone': phone,
        if (address != null) 'address': address,
        if (latitude != null) 'latitude': latitude,
        if (longitude != null) 'longitude': longitude,
        if (openingHours != null) 'opening_hours': openingHours,
        if (facebookUrl != null) 'facebook_url': facebookUrl,
        if (instagramUrl != null) 'instagram_url': instagramUrl,
        if (tiktokUrl != null) 'tiktok_url': tiktokUrl,
        if (websiteUrl != null) 'website_url': websiteUrl,
        if (logoUrl != null) 'logo_url': logoUrl,
        if (coverUrl != null) 'cover_url': coverUrl,
      },
    );
    final shopJson = LaravelApiClient.unwrapObject(json, 'shop');
    if (shopJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return Shop.fromJson(shopJson);
  }

  // ================================================================ banners

  /// `GET /api/banners` (Round 6) — active banners inside their date
  /// window, at most 10, ordered by `sort_order`. Unwraps the `banners`
  /// key. Response items carry only `id, title, image_url, target_url`
  /// (see [AppBanner.fromJson]).
  Future<List<AppBanner>> getBanners() =>
      _client.getList('/banners', 'banners', AppBanner.fromJson);

  // ================================================================= orders

  /// `POST /api/orders` — COD only, single-seller only (the server
  /// rejects mixed-seller carts with a 422), server computes subtotal,
  /// delivery fee and coupon discount. `delivery_address` is
  /// `{name, phone, address}`. `idempotency_key` is required by the
  /// server; one is generated when omitted, and a replayed key returns
  /// the original order with `replayed: true`.
  Future<({Order order, bool replayed})> createOrder({
    required List<({int productId, int quantity})> items,
    required Address deliveryAddress,
    String? couponCode,
    String? idempotencyKey,
  }) async {
    final json = await _client.post(
      '/orders',
      body: {
        'items': items
            .map((i) => {'product_id': i.productId, 'quantity': i.quantity})
            .toList(),
        'delivery_address': {
          'name': deliveryAddress.name,
          'phone': deliveryAddress.phone,
          'address': deliveryAddress.address,
        },
        'payment_method': 'cod',
        'idempotency_key':
            idempotencyKey ?? LaravelApiClient.newIdempotencyKey('ord'),
        if (couponCode != null && couponCode.isNotEmpty)
          'coupon_code': couponCode,
      },
    );
    return _orderResult(json);
  }

  /// `GET /api/orders` — buyer sees their orders, seller sees orders
  /// for their products, admin sees all. Paginated.
  Future<PaginatedResult<Order>> listOrders({int? page, int? perPage}) {
    return _client.getPage(
      '/orders',
      Order.fromJson,
      query: {
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
  }

  /// `GET /api/orders/{id}` — null on 404 / when not buyer, seller or admin.
  Future<Order?> getOrder(String id) async {
    try {
      final json = await _client.get('/orders/$id');
      final orderJson = LaravelApiClient.unwrapObject(json, 'order');
      return orderJson == null ? null : Order.fromJson(orderJson);
    } on ApiException catch (e) {
      if (e.statusCode == 404) return null;
      rethrow;
    }
  }

  /// `POST /api/orders/{id}/cancel` — buyer only, only while `pending`
  /// (already-cancelled is an idempotent replay).
  Future<Order> cancelOrder(String id) async {
    final json = await _client.post('/orders/$id/cancel');
    return _requireOrder(json);
  }

  /// `POST /api/orders/{id}/complete` — buyer only, only while
  /// `delivered` (already-completed is an idempotent replay).
  Future<Order> completeOrder(String id) async {
    final json = await _client.post('/orders/$id/complete');
    return _requireOrder(json);
  }

  /// `PATCH /api/orders/{id}/status` — seller (or admin) only, strict
  /// transitions: pending→confirmed|cancelled,
  /// confirmed→preparing|cancelled, preparing→shipped|cancelled,
  /// shipped→out_for_delivery, out_for_delivery→delivered,
  /// delivered→completed. Anything else is a 422. NOTE: `rejected` is
  /// not a Laravel status — do not pass `OrderStatus.rejected`.
  Future<Order> updateOrderStatus(String id, OrderStatus status) async {
    final json = await _client.patch(
      '/orders/$id/status',
      body: {'status': orderStatusToString(status)},
    );
    return _requireOrder(json);
  }

  ({Order order, bool replayed}) _orderResult(dynamic json) {
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    return (
      order: _requireOrder(map),
      replayed: map['replayed'] as bool? ?? false,
    );
  }

  Order _requireOrder(dynamic json) {
    final orderJson = LaravelApiClient.unwrapObject(json, 'order');
    if (orderJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return Order.fromJson(orderJson);
  }

  // ============================================================== favorites

  /// `GET /api/favorites` — paginated raw favorite rows
  /// `{id, user_id, product_id, product: {...}}`. There is no Favorite
  /// model in Flutter; use the nested `product` map with
  /// [Product.fromJson] and keep `id` for [removeFavorite].
  Future<PaginatedResult<Map<String, dynamic>>> listFavorites({
    int? page,
    int? perPage,
  }) {
    return _client.getPage(
      '/favorites',
      (json) => json,
      query: {
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
  }

  /// `POST /api/favorites` `{product_id}` — idempotent server-side
  /// (an existing favorite is returned). Returns the favorite row.
  Future<Map<String, dynamic>> addFavorite(String productId) async {
    final id = int.tryParse(productId);
    if (id == null) throw const ApiException(message: 'Invalid product id');
    final json = await _client.post('/favorites', body: {'product_id': id});
    return LaravelApiClient.unwrapObject(json, 'favorite') ??
        (json is Map<String, dynamic> ? json : const <String, dynamic>{});
  }

  /// `DELETE /api/favorites/{favoriteId}` — the id is the favorite row
  /// id, not the product id.
  Future<void> removeFavorite(String favoriteId) async {
    await _client.delete('/favorites/$favoriteId');
  }

  /// `POST /api/favorites/check` `{product_ids: [...]}` → the subset
  /// that is favorited, as a set of string ids.
  Future<Set<String>> checkFavorites(List<String> productIds) async {
    final ids = productIds
        .map(int.tryParse)
        .whereType<int>()
        .toList(growable: false);
    if (ids.isEmpty) return const {};
    final json = await _client.post(
      '/favorites/check',
      body: {'product_ids': ids},
    );
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    final raw = map['favorite_product_ids'];
    if (raw is! List) return const {};
    return raw.map((e) => e.toString()).toSet();
  }

  // ============================================================== addresses

  /// `GET /api/addresses` → `{"addresses": [...]}` (not paginated,
  /// default first). NOTE: Laravel calls the recipient field
  /// `recipient_name` — [Address.fromJson] maps it to `Address.name`.
  Future<List<Address>> listAddresses() =>
      _client.getList('/addresses', 'addresses', Address.fromJson);

  /// `POST /api/addresses` — `recipient_name`, `phone` and `address`
  /// are required. `is_default` clears the previous default.
  Future<Address> createAddress({
    required Address address,
    String? idempotencyKey,
  }) async {
    final json = await _client.post(
      '/addresses',
      body: {
        ..._addressBody(address),
        if (idempotencyKey != null) 'idempotency_key': idempotencyKey,
      },
    );
    return _requireAddress(json);
  }

  /// `PUT /api/addresses/{id}` — only the fields set on [address] that
  /// differ need sending; this sends the whole address.
  Future<Address> updateAddress(Address address) async {
    final json = await _client.put(
      '/addresses/${address.id}',
      body: _addressBody(address),
    );
    return _requireAddress(json);
  }

  /// `DELETE /api/addresses/{id}`.
  Future<void> deleteAddress(String id) async {
    await _client.delete('/addresses/$id');
  }

  /// `POST /api/addresses/{id}/default` — returns the updated address.
  Future<Address> setDefaultAddress(String id) async {
    final json = await _client.post('/addresses/$id/default');
    return _requireAddress(json);
  }

  Map<String, dynamic> _addressBody(Address address) => {
    'label': address.label,
    'recipient_name': address.name,
    'phone': address.phone,
    'address': address.address,
    'city': address.city,
    'region': address.region,
    'is_default': address.isDefault,
  };

  Address _requireAddress(dynamic json) {
    final addressJson = LaravelApiClient.unwrapObject(json, 'address');
    if (addressJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return Address.fromJson(addressJson);
  }

  // ============================================================ shop follows

  /// `GET /api/shops/followed` — paginated follower rows
  /// `{id, user_id, shop_id, shop: {...}}`, mapped to their shops.
  Future<PaginatedResult<Shop>> listFollowedShops({
    int? page,
    int? perPage,
  }) async {
    final pageResult = await _client.getPage<Map<String, dynamic>>(
      '/shops/followed',
      (json) => json,
      query: {
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
    return PaginatedResult<Shop>(
      items: pageResult.items
          .map((row) => row['shop'])
          .whereType<Map<String, dynamic>>()
          .map(Shop.fromJson)
          .toList(growable: false),
      currentPage: pageResult.currentPage,
      lastPage: pageResult.lastPage,
      total: pageResult.total,
      perPage: pageResult.perPage,
    );
  }

  /// `POST /api/shops/follow` `{shop_id}` — idempotent server-side.
  /// Returns the follower row `{id, user_id, shop_id, shop}`.
  Future<Map<String, dynamic>> followShop(String shopId) async {
    final id = int.tryParse(shopId);
    if (id == null) throw const ApiException(message: 'Invalid shop id');
    final json = await _client.post('/shops/follow', body: {'shop_id': id});
    return LaravelApiClient.unwrapObject(json, 'follower') ??
        (json is Map<String, dynamic> ? json : const <String, dynamic>{});
  }

  /// `DELETE /api/shops/follow/{followerId}` — the id is the follower
  /// row id (from [followShop] / [listFollowedShops]), not the shop id.
  Future<void> unfollowShop(String followerId) async {
    await _client.delete('/shops/follow/$followerId');
  }

  /// `POST /api/shops/follow/check` `{shop_ids: [...]}` → the subset
  /// already followed, as a set of string shop ids.
  Future<Set<String>> checkFollowedShops(List<String> shopIds) async {
    final ids = shopIds
        .map(int.tryParse)
        .whereType<int>()
        .toList(growable: false);
    if (ids.isEmpty) return const {};
    final json = await _client.post(
      '/shops/follow/check',
      body: {'shop_ids': ids},
    );
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    final raw = map['followed_shop_ids'];
    if (raw is! List) return const {};
    return raw.map((e) => e.toString()).toSet();
  }

  // ================================================================ coupons

  /// `POST /api/coupons/validate` — `code` AND `subtotal` are both
  /// required by the server. Invalid/expired/over-limit coupons return
  /// 404/400 with `{valid: false, message}` — surfaced here as
  /// `valid: false` with the message instead of throwing.
  Future<
    ({
      bool valid,
      double discount,
      Map<String, dynamic>? coupon,
      String? message,
    })
  >
  validateCoupon({required String code, required double subtotal}) async {
    try {
      final json = await _client.post(
        '/coupons/validate',
        body: {'code': code, 'subtotal': subtotal},
      );
      final map = json is Map<String, dynamic>
          ? json
          : const <String, dynamic>{};
      final discount = map['discount'];
      return (
        valid: map['valid'] as bool? ?? false,
        discount: discount is num
            ? discount.toDouble()
            : double.tryParse(discount.toString()) ?? 0,
        coupon: map['coupon'] is Map<String, dynamic>
            ? map['coupon'] as Map<String, dynamic>
            : null,
        message: map['message'] as String?,
      );
    } on ApiException catch (e) {
      if (e.statusCode == 404 || e.statusCode == 400) {
        return (valid: false, discount: 0, coupon: null, message: e.message);
      }
      rethrow;
    }
  }

  // =================================================================== chat

  /// `GET /api/conversations` — paginated. Rows carry
  /// `participant_one_id`, `participant_two_id`, `order_id`,
  /// `product_id`, `shop_id`, `last_message_at`, `messages_count` and
  /// nested `participantOne` / `participantTwo` (`{id, name}`).
  /// There is no `last_message` text or typing state on Laravel.
  Future<PaginatedResult<Chat>> listConversations({int? page, int? perPage}) {
    return _client.getPage(
      '/conversations',
      Chat.fromJson,
      query: {
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
  }

  /// `POST /api/conversations` — at least one of `participant_id`,
  /// `order_id`, `product_id`, `shop_id` is required; the server derives
  /// the other participant from the order/product/shop. Reuses the
  /// existing conversation for the same participants + context.
  Future<Chat> createConversation({
    int? participantId,
    int? orderId,
    int? productId,
    int? shopId,
  }) async {
    final json = await _client.post(
      '/conversations',
      body: {
        if (participantId != null) 'participant_id': participantId,
        if (orderId != null) 'order_id': orderId,
        if (productId != null) 'product_id': productId,
        if (shopId != null) 'shop_id': shopId,
      },
    );
    final chatJson = LaravelApiClient.unwrapObject(json, 'conversation');
    if (chatJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return Chat.fromJson(chatJson);
  }

  /// `GET /api/conversations/{id}/messages` — newest first, paginated.
  Future<PaginatedResult<ChatMessage>> listMessages(
    String conversationId, {
    int? page,
    int? perPage,
  }) {
    return _client.getPage(
      '/conversations/$conversationId/messages',
      ChatMessage.fromJson,
      query: {
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
  }

  /// `POST /api/conversations/{id}/messages` `{body}` — text only
  /// (no image/product/offer message types on Laravel). Returns the
  /// created message.
  Future<ChatMessage> sendMessage(String conversationId, String body) async {
    final json = await _client.post(
      '/conversations/$conversationId/messages',
      body: {'body': body},
    );
    final messageJson = LaravelApiClient.unwrapObject(json, 'message');
    if (messageJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return ChatMessage.fromJson(messageJson);
  }

  /// `POST /api/conversations/{id}/read` — marks the other side's
  /// unread messages as read.
  Future<void> markConversationRead(String conversationId) async {
    await _client.post('/conversations/$conversationId/read');
  }

  // =========================================================== notifications

  /// `GET /api/notifications` → `{"notifications": <paginator>,
  /// "unread_count": n}`. `read` is derived from `read_at != null`.
  Future<({PaginatedResult<AppNotification> page, int unreadCount})>
  listNotifications({int? page, int? perPage}) async {
    final json = await _client.get(
      '/notifications',
      query: {
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    final paginator = map['notifications'];
    final result = paginator is Map<String, dynamic>
        ? PaginatedResult<AppNotification>.fromJson(
            paginator,
            AppNotification.fromJson,
          )
        : PaginatedResult<AppNotification>.fromList(const []);
    final unread = map['unread_count'];
    return (page: result, unreadCount: unread is num ? unread.toInt() : 0);
  }

  /// `POST /api/notifications/{id}/read` — returns the updated
  /// notification.
  Future<AppNotification> markNotificationRead(String id) async {
    final json = await _client.post('/notifications/$id/read');
    final notificationJson = LaravelApiClient.unwrapObject(
      json,
      'notification',
    );
    if (notificationJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return AppNotification.fromJson(notificationJson);
  }

  /// `POST /api/notifications/read-all`.
  Future<void> markAllNotificationsRead() async {
    await _client.post('/notifications/read-all');
  }

  // ========================================================= seller products

  /// `GET /api/seller/products` — the seller's own products (admin sees
  /// all), paginated, any status.
  Future<PaginatedResult<Product>> listSellerProducts({
    int? page,
    int? perPage,
  }) {
    return _client.getPage(
      '/seller/products',
      Product.fromJson,
      query: {
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
  }

  /// `POST /api/seller/products` — `name`, `price`, `stock` and
  /// `condition` are required. Non-admin sellers must have a verified
  /// phone number (403 otherwise); `shop_id` must be the caller's own
  /// verified shop. Images are URL strings — there is no upload endpoint
  /// (see `FLUTTER_API_CONTRACT.md`).
  Future<Product> createSellerProduct({
    required String name,
    required double price,
    required int stock,
    required String condition,
    String? brand,
    String? description,
    double? costPrice,
    String? status,
    List<String>? images,
    String? categoryId,
    int? shopId,
  }) async {
    final json = await _client.post(
      '/seller/products',
      body: {
        'name': name,
        'price': price,
        'stock': stock,
        'condition': condition,
        if (brand != null) 'brand': brand,
        if (description != null) 'description': description,
        if (costPrice != null) 'cost_price': costPrice,
        if (status != null) 'status': status,
        if (images != null) 'images': images,
        if (categoryId != null) 'category_id': categoryId,
        if (shopId != null) 'shop_id': shopId,
      },
    );
    final productJson = LaravelApiClient.unwrapObject(json, 'product');
    if (productJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return Product.fromJson(productJson);
  }

  /// `PATCH /api/seller/products/{id}` — only the given fields are sent.
  /// `shop_id` cannot be changed here (the server rejects it).
  Future<Product> updateSellerProduct(
    String id, {
    String? name,
    double? price,
    int? stock,
    String? condition,
    String? brand,
    String? description,
    double? costPrice,
    String? status,
    List<String>? images,
    String? categoryId,
  }) async {
    final json = await _client.patch(
      '/seller/products/$id',
      body: {
        if (name != null) 'name': name,
        if (price != null) 'price': price,
        if (stock != null) 'stock': stock,
        if (condition != null) 'condition': condition,
        if (brand != null) 'brand': brand,
        if (description != null) 'description': description,
        if (costPrice != null) 'cost_price': costPrice,
        if (status != null) 'status': status,
        if (images != null) 'images': images,
        if (categoryId != null) 'category_id': categoryId,
      },
    );
    final productJson = LaravelApiClient.unwrapObject(json, 'product');
    if (productJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return Product.fromJson(productJson);
  }

  /// `DELETE /api/seller/products/{id}` — soft-delete: the server sets
  /// `status=hidden` and returns `{message}`.
  Future<void> deleteSellerProduct(String id) async {
    await _client.delete('/seller/products/$id');
  }

  // ================================================================ business

  /// `GET /api/business/inventory` — the shop's products (the stock
  /// list), paginated. Admins may pass `shopId`.
  Future<PaginatedResult<Product>> getInventory({
    int? shopId,
    int? page,
    int? perPage,
  }) {
    return _client.getPage(
      '/business/inventory',
      Product.fromJson,
      query: {
        if (shopId != null) 'shop_id': '$shopId',
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
  }

  /// `GET /api/business/inventory/movements` — paginated. Server movement
  /// `type` is one of `sale|purchase|adjustment|correction|return`
  /// (derived server-side from the reason); see
  /// [InventoryMovement.fromJson] for the mapping onto the Flutter enum.
  Future<PaginatedResult<InventoryMovement>> listInventoryMovements({
    int? shopId,
    int? productId,
    String? type,
    int? page,
    int? perPage,
  }) {
    return _client.getPage(
      '/business/inventory/movements',
      InventoryMovement.fromJson,
      query: {
        if (shopId != null) 'shop_id': '$shopId',
        if (productId != null) 'product_id': '$productId',
        if (type != null && type.isNotEmpty) 'type': type,
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
  }

  /// `POST /api/business/inventory/adjust` — `quantity_delta` is a
  /// signed delta (negative lowers stock, never below zero) and `reason`
  /// is required (the server derives the movement `type` from it, e.g.
  /// a reason containing "return"/"purchase"/"restock" classifies the
  /// movement). `idempotency_key` is required; a replay returns the
  /// original movement with `replayed: true`.
  Future<({InventoryMovement movement, bool replayed})> adjustStock({
    required int productId,
    required int quantityDelta,
    required String reason,
    String? idempotencyKey,
    int? shopId,
  }) async {
    final json = await _client.post(
      '/business/inventory/adjust',
      body: {
        'product_id': productId,
        'quantity_delta': quantityDelta,
        'reason': reason,
        'idempotency_key':
            idempotencyKey ?? LaravelApiClient.newIdempotencyKey('adj'),
        if (shopId != null) 'shop_id': shopId,
      },
    );
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    final movementJson = LaravelApiClient.unwrapObject(map, 'movement');
    if (movementJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return (
      movement: InventoryMovement.fromJson(movementJson),
      replayed: map['replayed'] as bool? ?? false,
    );
  }

  /// `POST /api/business/pos/sales` — items are `{product_id, quantity}`
  /// only (prices come from the server). `payment_method` must be one of
  /// `cash|kbzpay|wavepay|bank_transfer` (no COD, no `other`). Totals,
  /// tax and discount are server-computed. `idempotency_key` is required;
  /// a replay returns the original sale with `replayed: true`.
  Future<({POSSale sale, bool replayed})> createPOSSale({
    required List<({int productId, int quantity})> items,
    double? discount,
    double? tax,
    required String paymentMethod,
    String? idempotencyKey,
    int? shopId,
  }) async {
    final json = await _client.post(
      '/business/pos/sales',
      body: {
        'items': items
            .map((i) => {'product_id': i.productId, 'quantity': i.quantity})
            .toList(),
        if (discount != null) 'discount': discount,
        if (tax != null) 'tax': tax,
        'payment_method': paymentMethod,
        'idempotency_key':
            idempotencyKey ?? LaravelApiClient.newIdempotencyKey('pos'),
        if (shopId != null) 'shop_id': shopId,
      },
    );
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    final saleJson = LaravelApiClient.unwrapObject(map, 'sale');
    if (saleJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return (
      sale: POSSale.fromJson(saleJson),
      replayed: map['replayed'] as bool? ?? false,
    );
  }

  /// `GET /api/business/print-jobs` — server-side POS print queue,
  /// paginated. `status` is one of
  /// `pending|printed|failed|discarded`. There is no PrintJob model in
  /// Flutter, so rows are raw maps (`{id, shop_id, seller_id,
  /// pos_sale_id, type, status, payload, reason, attempts, printed_at,
  /// pos_sale: {...}}`).
  Future<PaginatedResult<Map<String, dynamic>>> listPrintJobs({
    int? shopId,
    String? status,
    int? page,
    int? perPage,
  }) {
    return _client.getPage(
      '/business/print-jobs',
      (json) => json,
      query: {
        if (shopId != null) 'shop_id': '$shopId',
        if (status != null && status.isNotEmpty) 'status': status,
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
  }

  /// `POST /api/business/print-jobs` `{pos_sale_id, reason?}` — queues
  /// (or re-queues) a receipt print job for a POS sale. Replays return
  /// the existing job with `replayed: true`.
  Future<({Map<String, dynamic> printJob, bool replayed})> createPrintJob({
    required int posSaleId,
    String? reason,
  }) async {
    final json = await _client.post(
      '/business/print-jobs',
      body: {'pos_sale_id': posSaleId, if (reason != null) 'reason': reason},
    );
    return _printJobResult(json);
  }

  /// `POST /api/business/print-jobs/{id}/retry` — back to `pending`
  /// (attempts + 1). Returns the updated job map.
  Future<Map<String, dynamic>> retryPrintJob(String id) async {
    final json = await _client.post('/business/print-jobs/$id/retry');
    return _requirePrintJob(json);
  }

  /// `POST /api/business/print-jobs/{id}/printed` — returns the updated
  /// job map.
  Future<Map<String, dynamic>> markPrintJobPrinted(String id) async {
    final json = await _client.post('/business/print-jobs/$id/printed');
    return _requirePrintJob(json);
  }

  /// `POST /api/business/print-jobs/{id}/discard` — returns the updated
  /// job map.
  Future<Map<String, dynamic>> discardPrintJob(String id) async {
    final json = await _client.post('/business/print-jobs/$id/discard');
    return _requirePrintJob(json);
  }

  ({Map<String, dynamic> printJob, bool replayed}) _printJobResult(
    dynamic json,
  ) {
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    return (
      printJob: _requirePrintJob(map),
      replayed: map['replayed'] as bool? ?? false,
    );
  }

  Map<String, dynamic> _requirePrintJob(dynamic json) {
    final jobJson = LaravelApiClient.unwrapObject(json, 'print_job');
    if (jobJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return jobJson;
  }

  /// `GET /api/business/expenses` — paginated, newest `expense_date`
  /// first.
  Future<PaginatedResult<Expense>> listExpenses({int? page, int? perPage}) {
    return _client.getPage(
      '/business/expenses',
      Expense.fromJson,
      query: {
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
  }

  /// `POST /api/business/expenses` — `expense_date` is required (a
  /// date, `YYYY-MM-DD`) and `idempotency_key` is required; a replay
  /// returns the original expense with `replayed: true`. NOTE: the
  /// Firestore callable sent the description as `note` and the date as
  /// `date` — Laravel expects `description` and `expense_date`.
  Future<({Expense expense, bool replayed})> createExpense({
    required double amount,
    required String category,
    String? description,
    required DateTime expenseDate,
    String? idempotencyKey,
    int? shopId,
  }) async {
    final json = await _client.post(
      '/business/expenses',
      body: {
        'amount': amount,
        'category': category,
        if (description != null) 'description': description,
        'expense_date': _dateOnly(expenseDate),
        'idempotency_key':
            idempotencyKey ?? LaravelApiClient.newIdempotencyKey('exp'),
        if (shopId != null) 'shop_id': shopId,
      },
    );
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    final expenseJson = LaravelApiClient.unwrapObject(map, 'expense');
    if (expenseJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return (
      expense: Expense.fromJson(expenseJson),
      replayed: map['replayed'] as bool? ?? false,
    );
  }

  /// `DELETE /api/business/expenses/{id}`.
  Future<void> deleteExpense(String id) async {
    await _client.delete('/business/expenses/$id');
  }

  /// `GET /api/business/reports/summary?from=&to=` — seller-scoped
  /// summary (admins use [getAdminReportSummary]). Raw map:
  /// `{range: {from, to}, pos: {count, revenue, cogs, gross_profit},
  /// marketplace_orders: {count, revenue}, expenses: {total},
  /// net_profit, daily_sales: [{day, count, revenue, gross_profit}]}`.
  /// There is no report-creation endpoint (read-only summary).
  Future<Map<String, dynamic>> getReportSummary({
    DateTime? from,
    DateTime? to,
  }) async {
    final json = await _client.get(
      '/business/reports/summary',
      query: {
        if (from != null) 'from': _dateOnly(from),
        if (to != null) 'to': _dateOnly(to),
      },
    );
    if (json is! Map<String, dynamic>) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return json;
  }

  /// `GET /api/admin/reports/summary?from=&to=` — same shape as
  /// [getReportSummary] but across all shops (admin only).
  Future<Map<String, dynamic>> getAdminReportSummary({
    DateTime? from,
    DateTime? to,
  }) async {
    final json = await _client.get(
      '/admin/reports/summary',
      query: {
        if (from != null) 'from': _dateOnly(from),
        if (to != null) 'to': _dateOnly(to),
      },
    );
    if (json is! Map<String, dynamic>) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return json;
  }

  /// `POST /api/analytics/track` `{event_name, event_data?, timestamp?}`.
  /// Allowed events: `product_view, search, category_view, shop_view,
  /// checkout_started, order_placed, chat_started, favorite_added,
  /// offer_created, review_submitted`. This is the Laravel replacement
  /// for the Firestore `views` counter (products have no views column).
  Future<void> trackAnalyticsEvent(
    String eventName, {
    Map<String, dynamic>? eventData,
  }) async {
    await _client.post(
      '/analytics/track',
      body: {
        'event_name': eventName,
        if (eventData != null) 'event_data': eventData,
      },
    );
  }

  // ============================================================= verification

  /// `GET /api/seller/verification` — the signed-in seller's shop's
  /// verification requests, newest first, under the `requests` key.
  Future<List<VerificationRequest>> getMyVerificationRequests() async {
    final json = await _client.get('/seller/verification');
    final map = json is Map<String, dynamic> ? json : const <String, dynamic>{};
    final raw = map['requests'];
    if (raw is! List) return const [];
    return raw
        .whereType<Map<String, dynamic>>()
        .map(VerificationRequest.fromJson)
        .toList(growable: false);
  }

  /// `POST /api/seller/verification` — all four document URLs are
  /// required (they must already be hosted somewhere — there is no
  /// Laravel upload endpoint). Fails with 422 when the shop is already
  /// verified or a request is pending.
  Future<VerificationRequest> submitVerification({
    required String businessLicenseUrl,
    required String nrcFrontUrl,
    required String nrcBackUrl,
    required String selfieUrl,
    List<String>? evidence,
    String? note,
  }) async {
    final json = await _client.post(
      '/seller/verification',
      body: {
        'business_license_url': businessLicenseUrl,
        'nrc_front_url': nrcFrontUrl,
        'nrc_back_url': nrcBackUrl,
        'selfie_url': selfieUrl,
        if (evidence != null) 'evidence': evidence,
        if (note != null) 'note': note,
      },
    );
    final verificationJson = LaravelApiClient.unwrapObject(
      json,
      'verification',
    );
    if (verificationJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return VerificationRequest.fromJson(verificationJson);
  }

  // ==================================================================== admin

  /// `GET /api/admin/verifications?status=` — paginated, newest first.
  Future<PaginatedResult<VerificationRequest>> listAdminVerifications({
    String? status,
    int? page,
    int? perPage,
  }) {
    return _client.getPage(
      '/admin/verifications',
      VerificationRequest.fromJson,
      query: {
        if (status != null && status.isNotEmpty) 'status': status,
        if (page != null) 'page': '$page',
        if (perPage != null) 'per_page': '$perPage',
      },
    );
  }

  /// `GET /api/admin/verifications/{id}` — null on 404.
  Future<VerificationRequest?> getAdminVerification(String id) async {
    try {
      final json = await _client.get('/admin/verifications/$id');
      final verificationJson = LaravelApiClient.unwrapObject(
        json,
        'verification',
      );
      return verificationJson == null
          ? null
          : VerificationRequest.fromJson(verificationJson);
    } on ApiException catch (e) {
      if (e.statusCode == 404) return null;
      rethrow;
    }
  }

  /// `POST /api/admin/verifications/{id}/review` — `decision` is
  /// `approved` or `rejected` (not a status string). Approving verifies
  /// the shop; rejecting stores the note as the rejection note.
  Future<VerificationRequest> reviewVerification(
    String id, {
    required String decision,
    String? note,
  }) async {
    final json = await _client.post(
      '/admin/verifications/$id/review',
      body: {'decision': decision, if (note != null) 'note': note},
    );
    final verificationJson = LaravelApiClient.unwrapObject(
      json,
      'verification',
    );
    if (verificationJson == null) {
      throw const ApiException(message: 'Unexpected response from server');
    }
    return VerificationRequest.fromJson(verificationJson);
  }

  /// `GET /api/admin/coupons` → `{"coupons": [...]}` (not paginated).
  /// Coupon rows are raw maps (`{id, code, name, description, type,
  /// value, min_order_amount, max_discount_amount, usage_limit,
  /// per_user_limit, starts_at, expires_at, is_active, ...}`) — there
  /// is no Coupon model in Flutter.
  Future<List<Map<String, dynamic>>> listAdminCoupons() =>
      _client.getList('/admin/coupons', 'coupons', (json) => json);

  /// `POST /api/admin/coupons` — `code`, `name`, `type`
  /// (`percentage|fixed`) and `value` are required.
  Future<Map<String, dynamic>> createAdminCoupon(
    Map<String, dynamic> fields,
  ) async {
    final json = await _client.post('/admin/coupons', body: fields);
    return LaravelApiClient.unwrapObject(json, 'coupon') ??
        (json is Map<String, dynamic> ? json : const <String, dynamic>{});
  }

  /// `PATCH /api/admin/coupons/{id}` — returns the updated coupon map.
  Future<Map<String, dynamic>> updateAdminCoupon(
    String id,
    Map<String, dynamic> fields,
  ) async {
    final json = await _client.patch('/admin/coupons/$id', body: fields);
    return LaravelApiClient.unwrapObject(json, 'coupon') ??
        (json is Map<String, dynamic> ? json : const <String, dynamic>{});
  }

  /// `DELETE /api/admin/coupons/{id}`.
  Future<void> deleteAdminCoupon(String id) async {
    await _client.delete('/admin/coupons/$id');
  }

  /// `GET /api/admin/delivery-fees` → `{"delivery_fees": [...]}` (not
  /// paginated). Rows are raw maps (`{id, name, amount,
  /// free_shipping_threshold, is_active, regions}`).
  Future<List<Map<String, dynamic>>> listAdminDeliveryFees() =>
      _client.getList('/admin/delivery-fees', 'delivery_fees', (json) => json);

  /// `POST /api/admin/delivery-fees` — `name` and `amount` are required.
  /// Setting `is_active: true` deactivates the other fees server-side.
  Future<Map<String, dynamic>> createAdminDeliveryFee(
    Map<String, dynamic> fields,
  ) async {
    final json = await _client.post('/admin/delivery-fees', body: fields);
    return LaravelApiClient.unwrapObject(json, 'delivery_fee') ??
        (json is Map<String, dynamic> ? json : const <String, dynamic>{});
  }

  /// `PATCH /api/admin/delivery-fees/{id}` — returns the updated fee map.
  Future<Map<String, dynamic>> updateAdminDeliveryFee(
    String id,
    Map<String, dynamic> fields,
  ) async {
    final json = await _client.patch('/admin/delivery-fees/$id', body: fields);
    return LaravelApiClient.unwrapObject(json, 'delivery_fee') ??
        (json is Map<String, dynamic> ? json : const <String, dynamic>{});
  }

  /// `DELETE /api/admin/delivery-fees/{id}`.
  Future<void> deleteAdminDeliveryFee(String id) async {
    await _client.delete('/admin/delivery-fees/$id');
  }

  // ------------------------------------------------------------ helpers

  static String _dateOnly(DateTime date) =>
      date.toIso8601String().substring(0, 10);
}
