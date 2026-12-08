/// Pure unit tests for the Laravel API layer (Round 6).
///
/// No network: HTTP is exercised through a `MockClient`, everything else
/// is offline JSON → model mapping. Run with `flutter test
/// test/laravel_api_client_test.dart` (the coordinator owns running it —
/// the Flutter SDK is still downloading in this VM).
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:marketplace_app/src/core/api/laravel_api_client.dart';
import 'package:marketplace_app/src/features/shared/models/models.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  setUpAll(() {
    // SharedPreferences needs mock backing values under flutter_test.
    SharedPreferences.setMockInitialValues({});
  });

  // ---------------------------------------------------------- ApiException

  group('ApiException', () {
    test('parses a plain {message} payload', () {
      final e = ApiException.fromBody(404, {'message': 'Product not found.'});
      expect(e.statusCode, 404);
      expect(e.message, 'Product not found.');
      expect(e.errors, isNull);
      expect(e.isUnauthorized, isFalse);
    });

    test('parses a 422 validation payload, first field error wins', () {
      final e = ApiException.fromBody(422, {
        'message': 'The given data was invalid.',
        'errors': {
          'email': ['The email field is required.'],
          'password': ['The password field is required.'],
        },
      });
      expect(e.statusCode, 422);
      expect(e.isValidationError, isTrue);
      expect(e.message, 'The given data was invalid.');
      expect(e.errors?['email'], ['The email field is required.']);
    });

    test('falls back to the first field error with no top-level message', () {
      final e = ApiException.fromBody(422, {
        'errors': {
          'items': ['An order must contain products from one seller.'],
        },
      });
      expect(e.message, 'An order must contain products from one seller.');
    });

    test('falls back to a generic message for an empty/unreadable body', () {
      final e = ApiException.fromBody(500, null);
      expect(e.message, 'Request failed (HTTP 500)');
      expect(e.statusCode, 500);
    });

    test('401 is reported as unauthorized', () {
      const e = ApiException(statusCode: 401, message: 'Unauthenticated.');
      expect(e.isUnauthorized, isTrue);
    });
  });

  // ------------------------------------------------------- PaginatedResult

  group('PaginatedResult', () {
    test('parses the Laravel pagination envelope', () {
      final page = PaginatedResult<Product>.fromJson({
        'current_page': 1,
        'data': [
          {
            'id': 7,
            'name': 'Test Product',
            'price': '15000.00',
            'stock': 3,
            'condition': 'new',
            'status': 'active',
          },
        ],
        'last_page': 4,
        'per_page': 20,
        'total': 61,
      }, Product.fromJson);
      expect(page.items, hasLength(1));
      expect(page.items.first.id, '7');
      expect(page.currentPage, 1);
      expect(page.lastPage, 4);
      expect(page.total, 61);
      expect(page.perPage, 20);
      expect(page.hasNextPage, isTrue);
    });

    test('empty data list yields an empty page', () {
      final page = PaginatedResult<Product>.fromJson({
        'current_page': 1,
        'data': [],
        'last_page': 1,
        'per_page': 20,
        'total': 0,
      }, Product.fromJson);
      expect(page.items, isEmpty);
      expect(page.hasNextPage, isFalse);
    });
  });

  // ------------------------------------------------------------- fromJson

  group('AppUser.fromJson', () {
    test('maps Laravel user JSON (int id, name, phone_number, role)', () {
      final user = AppUser.fromJson({
        'id': 42,
        'name': 'Aung Aung',
        'email': 'aung@example.com',
        'phone_number': '+959123456789',
        'role': 'seller',
        'phone_verified': true,
        'status': 'suspended',
        'created_at': '2026-12-01T10:00:00.000000Z',
        'updated_at': '2026-12-02T10:00:00.000000Z',
      });
      expect(user.uid, '42');
      expect(user.displayName, 'Aung Aung');
      expect(user.email, 'aung@example.com');
      expect(user.phoneNumber, '+959123456789');
      expect(user.role, UserRole.seller);
      expect(user.isSeller, isTrue);
      expect(user.isAdmin, isFalse);
      expect(user.phoneVerified, isTrue);
      expect(user.status, UserStatus.suspended);
      expect(user.createdAt, DateTime.utc(2026, 12, 1, 10));
    });

    test('unknown role/status fall back to user/active', () {
      final user = AppUser.fromJson({'id': 1, 'name': 'X'});
      expect(user.role, UserRole.user);
      expect(user.status, UserStatus.active);
      expect(user.phoneVerified, isFalse);
    });
  });

  group('Shop.fromJson', () {
    test('maps logo_url/cover_url, decimal lat/lng, verification', () {
      final shop = Shop.fromJson({
        'id': 5,
        'owner_id': 42,
        'name': 'Koko Shop',
        'slug': 'koko-shop',
        'description': 'Best shop',
        'logo_url': 'https://example.com/logo.png',
        'cover_url': 'https://example.com/cover.png',
        'phone': '09123456789',
        'address': 'Yangon',
        'latitude': '16.8409000',
        'longitude': '96.1735000',
        'facebook_url': 'https://fb.com/koko',
        'instagram_url': null,
        'tiktok_url': null,
        'website_url': null,
        'verification_status': 'approved',
        'verified': true,
        'active_products_count': 12,
        'created_at': '2026-11-01T00:00:00.000000Z',
      });
      expect(shop.id, '5');
      expect(shop.ownerId, '42');
      expect(shop.logo, 'https://example.com/logo.png');
      expect(shop.coverImage, 'https://example.com/cover.png');
      expect(shop.lat, closeTo(16.8409, 0.0001));
      expect(shop.lng, closeTo(96.1735, 0.0001));
      expect(shop.socialLinks.facebook, 'https://fb.com/koko');
      expect(shop.verified, isTrue);
      expect(shop.verificationStatus, ShopVerificationStatus.approved);
      expect(shop.totalProducts, 12);
    });
  });

  group('Product.fromJson', () {
    test('prefers name over title, parses string price and int ids', () {
      final product = Product.fromJson({
        'id': 101,
        'seller_id': 42,
        'shop_id': 5,
        'name': 'Phone X',
        'title': 'Old Title',
        'description': 'Great phone',
        'price': '250000.00',
        'cost_price': '200000.00',
        'stock': 4,
        'condition': 'used',
        'status': 'active',
        'is_featured': true,
        'brand': 'Brand',
        'images': ['https://example.com/a.jpg'],
        'category_id': '3',
        'created_at': '2026-12-05T08:30:00.000000Z',
      });
      expect(product.id, '101');
      expect(product.shopId, '5');
      expect(product.sellerId, '42');
      expect(product.title, 'Phone X');
      expect(product.price, 250000);
      expect(product.costPrice, 200000);
      expect(product.condition, ProductCondition.used);
      expect(product.categoryId, '3');
      expect(product.images, ['https://example.com/a.jpg']);
      expect(product.views, 0); // Laravel has no views column.
      expect(product.comparePrice, isNull);
    });

    test('falls back to title when name is absent', () {
      final product = Product.fromJson({
        'id': 9,
        'title': 'Title Only',
        'price': 100,
        'stock': 1,
        'condition': 'new',
        'status': 'active',
      });
      expect(product.title, 'Title Only');
      expect(product.price, 100);
    });
  });

  group('Category.fromJson', () {
    test('maps icon_url, parent_id, sort_order', () {
      final category = Category.fromJson({
        'id': 3,
        'parent_id': null,
        'name': 'Phones',
        'slug': 'phones',
        'icon_url': 'https://example.com/icon.png',
        'is_active': true,
        'sort_order': 2,
      });
      expect(category.id, '3');
      expect(category.icon, 'https://example.com/icon.png');
      expect(category.parentId, isNull);
      expect(category.order, 2);
    });
  });

  group('Address.fromJson', () {
    test('maps recipient_name to name', () {
      final address = Address.fromJson({
        'id': 11,
        'user_id': 42,
        'label': 'Home',
        'recipient_name': 'Aung Aung',
        'phone': '09123456789',
        'address': 'No. 1, Main Rd',
        'city': 'Yangon',
        'region': 'Yangon',
        'is_default': true,
      });
      expect(address.id, '11');
      expect(address.userId, '42');
      expect(address.name, 'Aung Aung');
      expect(address.isDefault, isTrue);
    });
  });

  group('Order.fromJson', () {
    test('maps delivery_address, string money, nested items/product', () {
      final order = Order.fromJson({
        'id': 55,
        'order_number': 'ORD-ABCDEFGHIJ',
        'buyer_id': 42,
        'seller_id': 7,
        'shop_id': 5,
        'subtotal': '50000.00',
        'delivery_fee': '3000.00',
        'discount': '5000.00',
        'total': '48000.00',
        'payment_method': 'cod',
        'status': 'out_for_delivery',
        'delivery_address': {
          'name': 'Aung Aung',
          'phone': '09123456789',
          'address': 'No. 1, Main Rd',
        },
        'items': [
          {
            'product_id': 101,
            'quantity': 2,
            'unit_price': '25000.00',
            'line_total': '50000.00',
            'product': {
              'id': 101,
              'name': 'Phone X',
              'images': ['https://example.com/a.jpg'],
            },
          },
        ],
        'created_at': '2026-12-07T09:00:00.000000Z',
      });
      expect(order.id, '55');
      expect(order.orderNumber, 'ORD-ABCDEFGHIJ');
      expect(order.buyerId, '42');
      expect(order.shopId, '5');
      expect(order.subtotal, 50000);
      expect(order.deliveryFee, 3000);
      expect(order.discount, 5000);
      expect(order.total, 48000);
      expect(order.paymentMethod, PaymentMethod.cod);
      expect(order.status, OrderStatus.outForDelivery);
      expect(order.shippingAddress.name, 'Aung Aung');
      expect(order.shippingAddress.phone, '09123456789');
      expect(order.items, hasLength(1));
      expect(order.items.first.productId, '101');
      expect(order.items.first.title, 'Phone X');
      expect(order.items.first.image, 'https://example.com/a.jpg');
      expect(order.items.first.price, 25000);
      expect(order.items.first.quantity, 2);
      expect(order.items.first.subtotal, 50000);
    });
  });

  group('Chat.fromJson / ChatMessage.fromJson', () {
    test('participants come from the two id columns; read from read_at', () {
      final chat = Chat.fromJson({
        'id': 3,
        'participant_one_id': 7,
        'participant_two_id': 42,
        'order_id': 55,
        'product_id': null,
        'shop_id': 5,
        'last_message_at': '2026-12-07T10:00:00.000000Z',
        'messages_count': 4,
      });
      expect(chat.id, '3');
      expect(chat.participants, ['7', '42']);
      expect(chat.orderId, '55');
      expect(chat.lastMessage, isNull); // No last_message text on Laravel.
      expect(chat.typing, isNull); // No typing indicator on Laravel.

      final message = ChatMessage.fromJson({
        'id': 90,
        'conversation_id': 3,
        'sender_id': 7,
        'body': 'Hello',
        'read_at': '2026-12-07T10:01:00.000000Z',
        'created_at': '2026-12-07T10:00:00.000000Z',
      });
      expect(message.chatId, '3');
      expect(message.content, 'Hello');
      expect(message.read, isTrue);
      expect(message.type, MessageType.text);

      final unread = ChatMessage.fromJson({
        'id': 91,
        'conversation_id': 3,
        'sender_id': 42,
        'body': 'Hi',
        'read_at': null,
      });
      expect(unread.read, isFalse);
    });
  });

  group('AppBanner.fromJson', () {
    test('maps image_url/target_url; active defaults true', () {
      final banner = AppBanner.fromJson({
        'id': 2,
        'title': 'Sale',
        'image_url': 'https://example.com/banner.jpg',
        'target_url': 'https://easyzaymm.com/products?featured=1',
      });
      expect(banner.id, '2');
      expect(banner.image, 'https://example.com/banner.jpg');
      expect(banner.link, 'https://easyzaymm.com/products?featured=1');
      expect(banner.active, isTrue);
      expect(banner.subtitle, isNull); // No subtitle column on Laravel.
    });
  });

  group('AppNotification.fromJson', () {
    test('read is derived from read_at', () {
      final notification = AppNotification.fromJson({
        'id': 8,
        'user_id': 42,
        'type': 'order',
        'title': 'Order shipped',
        'body': 'Your order is on its way.',
        'data': {'order_id': 55},
        'read_at': null,
        'created_at': '2026-12-07T11:00:00.000000Z',
      });
      expect(notification.userId, '42');
      expect(notification.read, isFalse);
      expect(notification.data, {'order_id': '55'});
    });
  });

  group('Expense.fromJson', () {
    test('maps expense_date and string amount', () {
      final expense = Expense.fromJson({
        'id': 4,
        'shop_id': 5,
        'category': 'Rent',
        'amount': '150000.00',
        'description': 'December rent',
        'expense_date': '2026-12-01',
        'created_at': '2026-12-01T09:00:00.000000Z',
      });
      expect(expense.shopId, '5');
      expect(expense.amount, 150000);
      expect(expense.date, DateTime(2026, 12, 1));
    });
  });

  group('InventoryMovement.fromJson', () {
    test('sale maps to decrement with absolute quantity', () {
      final movement = InventoryMovement.fromJson({
        'id': 20,
        'shop_id': 5,
        'product_id': 101,
        'actor_id': 42,
        'quantity_delta': -2,
        'type': 'sale',
        'reason': 'POS sale',
        'created_at': '2026-12-07T12:00:00.000000Z',
      });
      expect(movement.type, InventoryMovementType.decrement);
      expect(movement.quantity, 2);
      expect(movement.userId, '42');
      expect(movement.previousStock, 0); // Not returned by Laravel.
      expect(movement.newStock, 0);
    });

    test('purchase maps to increment', () {
      final movement = InventoryMovement.fromJson({
        'id': 21,
        'shop_id': 5,
        'product_id': 101,
        'actor_id': 42,
        'quantity_delta': 10,
        'type': 'purchase',
        'reason': 'Restock from supplier',
      });
      expect(movement.type, InventoryMovementType.increment);
      expect(movement.quantity, 10);
    });
  });

  group('POSSale.fromJson', () {
    test('maps sale lines (name/unit_price/line_total)', () {
      final sale = POSSale.fromJson({
        'id': 30,
        'shop_id': 5,
        'seller_id': 42,
        'subtotal': '50000.00',
        'discount': '0.00',
        'tax': '0.00',
        'total': '50000.00',
        'payment_method': 'cash',
        'items': [
          {
            'product_id': 101,
            'name': 'Phone X',
            'quantity': 2,
            'unit_price': '25000.00',
            'line_total': '50000.00',
          },
        ],
        'created_at': '2026-12-07T12:30:00.000000Z',
      });
      expect(sale.shopId, '5');
      expect(sale.total, 50000);
      expect(sale.paymentMethod, 'cash');
      expect(sale.items, hasLength(1));
      expect(sale.items.first.title, 'Phone X');
      expect(sale.items.first.price, 25000);
      expect(sale.customerName, isNull); // Not stored by Laravel.
    });
  });

  group('VerificationRequest.fromJson', () {
    test('maps evidence object URLs and submitted_by', () {
      final request = VerificationRequest.fromJson({
        'id': 6,
        'shop_id': 5,
        'submitted_by': 42,
        'status': 'pending',
        'evidence': {
          'business_license': 'https://example.com/license.jpg',
          'nrc_front': 'https://example.com/nrc-front.jpg',
          'nrc_back': 'https://example.com/nrc-back.jpg',
          'selfie': 'https://example.com/selfie.jpg',
        },
        'note': 'Please review',
        'reviewed_by': null,
        'created_at': '2026-12-06T08:00:00.000000Z',
      });
      expect(request.shopId, '5');
      expect(request.userId, '42');
      expect(request.licenseUrl, 'https://example.com/license.jpg');
      expect(request.nrcUrl, 'https://example.com/nrc-front.jpg');
      expect(request.selfieUrl, 'https://example.com/selfie.jpg');
      expect(request.status, VerificationRequestStatus.pending);
    });
  });

  // ------------------------------------------------- client (MockClient)

  group('LaravelApiClient with MockClient', () {
    test('sends Bearer token + Accept-Language and parses 422', () async {
      String? capturedAuth;
      String? capturedLang;
      final mock = MockClient((http.Request request) async {
        capturedAuth = request.headers['Authorization'];
        capturedLang = request.headers['Accept-Language'];
        return http.Response(
          jsonEncode({
            'message': 'The given data was invalid.',
            'errors': {
              'password': ['The password field is required.'],
            },
          }),
          422,
          headers: {'Content-Type': 'application/json'},
        );
      });
      final client = LaravelApiClient(
        httpClient: mock,
        baseUrl: 'https://easyzaymm.com',
        locale: 'my',
      );
      await client.saveToken('test-token-123');
      await expectLater(
        client.post('/auth/login', body: {'email': 'a@b.c'}),
        throwsA(
          isA<ApiException>()
              .having((e) => e.statusCode, 'statusCode', 422)
              .having(
                (e) => e.message,
                'message',
                'The given data was invalid.',
              ),
        ),
      );
      expect(capturedAuth, 'Bearer test-token-123');
      expect(capturedLang, 'my');
      await client.clearToken();
    });

    test('clears the stored token on 401', () async {
      final mock = MockClient((_) async {
        return http.Response(
          jsonEncode({'message': 'Unauthenticated.'}),
          401,
          headers: {'Content-Type': 'application/json'},
        );
      });
      final client = LaravelApiClient(
        httpClient: mock,
        baseUrl: 'https://easyzaymm.com',
      );
      await client.saveToken('stale-token');
      await expectLater(
        client.get('/auth/me'),
        throwsA(
          isA<ApiException>().having((e) => e.isUnauthorized, '401', true),
        ),
      );
      expect(await client.getToken(), isNull);
    });

    test('getPage parses a paginated product list', () async {
      final mock = MockClient((http.Request request) async {
        expect(request.url.path, '/api/products');
        expect(request.url.queryParameters['verified_shop'], '1');
        return http.Response(
          jsonEncode({
            'current_page': 1,
            'data': [
              {
                'id': 1,
                'name': 'A',
                'price': '100.00',
                'stock': 1,
                'condition': 'new',
                'status': 'active',
              },
            ],
            'last_page': 1,
            'per_page': 20,
            'total': 1,
          }),
          200,
          headers: {'Content-Type': 'application/json'},
        );
      });
      final client = LaravelApiClient(
        httpClient: mock,
        baseUrl: 'https://easyzaymm.com',
      );
      final page = await client.getPage<Product>(
        '/products',
        Product.fromJson,
        query: const {'verified_shop': '1'},
      );
      expect(page.items, hasLength(1));
      expect(page.items.first.title, 'A');
      expect(page.total, 1);
    });
  });
}
