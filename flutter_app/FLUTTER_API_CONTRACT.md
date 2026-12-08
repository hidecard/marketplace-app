# Flutter ↔ Laravel API Contract (Round 6)

How the Flutter app talks to the Laravel backend instead of Firestore.
Base: `https://easyzaymm.com` + `/api` (no `/v1` prefix). Auth: Sanctum
Bearer token (`Authorization: Bearer <token>`), stored in SharedPreferences.
All JSON is snake_case; ids are integers; money is a decimal string
(`"15000.00"`); dates are ISO-8601 strings. List endpoints mostly return
the Laravel paginator directly (`{data, current_page, last_page, per_page,
total}`); a few wrap it or return a plain list under a key — see the tables.

Client code: `lib/src/core/api/` — `api_config.dart` (base URL, token keys),
`laravel_api_client.dart` (`LaravelApiClient`, `ApiException`,
`PaginatedResult<T>`), `laravel_auth_service.dart` (`LaravelAuthService`),
`laravel_catalog_service.dart` (`LaravelCatalogService`). Models parse
Laravel JSON via the `fromJson` factories in
`lib/src/features/shared/models/models_part1/2/3.dart` (the Firestore
`fromMap`/`toMap` are untouched).

> **Setup still needed (coordinator):** the `http` package is not in
> `pubspec.yaml` yet — add `http: ^1.2.0` (this client imports
> `package:http/http.dart`). The Flutter SDK is still downloading in this
> VM, so `flutter analyze` / `flutter test` have NOT been run on this code;
> run `flutter test test/laravel_api_client_test.dart` after the SDK lands.
>
> **Round 6 backend additions (already in the working tree, uncommitted):**
> `GET /api/banners` (`Api/BannerController`) and the `shop_id` + `featured`
> filters on `GET /api/products`. Everything else below was verified
> against `backend/routes/api.php` and
> `backend/app/Http/Controllers/Api/*.php` on branch `flutter-app-1`.

## 1. Callable mapping (FirestoreService callables → Laravel)

The old app called Firebase Cloud Functions by name. Each callable maps to
a Laravel endpoint — or to nothing (GAP). Field names are the Laravel
request fields; the Flutter-side method is on `LaravelCatalogService` /
`LaravelAuthService` unless noted.

| Flutter callable (old) | Laravel endpoint | Method | Request fields (Laravel) | Response | Status / notes |
|---|---|---|---|---|---|
| `createOrder` | `/api/orders` | POST | `items: [{product_id int, quantity}]`, `delivery_address: {name, phone, address}`, `payment_method: "cod"` (only), `idempotency_key` (required), `coupon_code?` | `{order, replayed}` | ✅ `createOrder()` — server computes subtotal/delivery fee/discount; single-seller only (422 otherwise); stock checked; replay returns original order. Old callable sent `address` (full map), `deliveryFee`, `discount`, `paymentMethod`, `note` — all ignored/dropped on Laravel: fee/discount are server-computed, `note` has no column. |
| `updateOrderStatus` | `/api/orders/{id}/status` | PATCH | `status: confirmed\|preparing\|shipped\|out_for_delivery\|delivered\|completed\|cancelled` | `{order}` | ✅ `updateOrderStatus()` — seller/admin only; strict transitions (see §4). Old callable sent `orderId` in body + `note` — no `note` on Laravel. `rejected` is NOT a Laravel status (422). |
| `createPOSSale` | `/api/business/pos/sales` | POST | `items: [{product_id, quantity}]`, `discount?`, `tax?`, `payment_method: cash\|kbzpay\|wavepay\|bank_transfer`, `idempotency_key` (required), `shop_id?` (admin only) | `{sale, replayed}` | ✅ `createPOSSale()` — prices/totals server-computed from products; `variantId` (old) does not exist; `customerPhone`/`note` are ignored by Laravel (not stored on the sale); `payment_method` has no `cod`/`other`. |
| `adjustStock` | `/api/business/inventory/adjust` | POST | `product_id`, `quantity_delta` (signed int, required, ≠0), `reason` (required, ≤80 chars), `idempotency_key` (required), `shop_id?` (admin only) | `{movement, replayed}` | ✅ `adjustStock()` — **shape changed**: old callable sent `type: increment\|decrement\|set` + `quantity` (absolute). Laravel takes a signed delta and derives `type` server-side from the reason (`sale\|purchase\|adjustment\|correction\|return`). There is no "set to N" — compute `delta = newStock - currentStock` client-side. See `InventoryMovement.fromJson` mapping. |
| `createExpense` | `/api/business/expenses` | POST | `amount`, `category`, `description?`, `expense_date` (required date), `idempotency_key` (required), `shop_id?` (admin only) | `{expense, replayed}` | ✅ `createExpense()` — old callable sent `note` + `date`; Laravel wants `description` + `expense_date`. |
| `deleteExpense` | `/api/business/expenses/{id}` | DELETE | — | `{message}` | ✅ `deleteExpense()` — old callable sent `expenseId` in body; Laravel takes the id in the path. |
| `createOffer` | — | — | — | — | ❌ **GAP — no endpoint.** No offers table/route on Laravel. Do not invent one; offers UI must be hidden/disabled until a backend is built. |
| `respondToOffer` | — | — | — | — | ❌ **GAP — no endpoint** (same as above). |
| `createReview` | — | — | — | — | ❌ **GAP — no endpoint.** No reviews table/route on Laravel. Product/shop ratings in the Flutter models (`Shop.rating`, `totalReviews`) have no server source. |
| `createReport` | — | — | — | — | ❌ **GAP — no endpoint.** Abuse reports exist only in the Laravel web UI (admin), not as an API. |
| `reviewReport` | — | — | — | — | ❌ **GAP — no endpoint** (same as above). |
| `sendChatMessage` | `/api/conversations/{id}/messages` | POST | `body` (≤5000 chars) | `{message}` | ✅ `sendMessage()` — text only. Old callable sent `chatId`, `content`, `type` (`text\|image\|product\|offer`), `idempotencyKey` — Laravel has no message `type` column and no idempotency key; image/product/offer messages are not supported. |
| `setTyping` | — | — | — | — | ❌ **GAP — no endpoint.** No typing indicator on Laravel (`Chat.typing` always null). |
| `markChatRead` | `/api/conversations/{id}/read` | POST | — | `{message}` | ✅ `markConversationRead()` — marks the other side's unread messages read (`read_at = now()`). |
| `submitVerification` (direct Firestore write, see §2) | `/api/seller/verification` | POST | `business_license_url`, `nrc_front_url`, `nrc_back_url`, `selfie_url` (all required URLs), `evidence?` (≤5 URLs), `note?` | `{verification}` (201) | ✅ `submitVerification()` — requires an existing shop; 422 if already verified or a request is pending. Document URLs must already be hosted — there is no Laravel upload endpoint (see GAPs). |
| `reviewVerification` (direct Firestore write, see §2) | `/api/admin/verifications/{id}/review` | POST | `decision: approved\|rejected`, `note?` | `{verification}` | ✅ `reviewVerification()` — old code wrote `status` + `adminNote` to Firestore; Laravel takes `decision` and writes the note into `note` (and `rejection_note` on the shop). |

## 2. Firestore collection mapping (FirestoreService reads/writes → Laravel)

Streams become one-shot paged fetches: Laravel has no realtime
subscriptions. Cubits must poll / refetch on focus / after mutations.
("Stream → fetch" below means: replace the `Stream` with a
`Future<PaginatedResult<T>>` / `Future<List<T>>` call and re-fetch.)

| Firestore collection / call | Laravel endpoint | Method | Mapping / notes |
|---|---|---|---|
| `products` — `productsStream`, `recentProductsStream` | `/api/products` | GET | ✅ `getProducts()` — `status=active` only, `sort_by=created_at&sort_dir=desc` for recent. Query params: `search, category_id, shop_id` (Round 6), `brand, condition, verified_shop, featured` (Round 6), `sort_by=price\|created_at, sort_dir, per_page` (≤100). |
| `products` — `featuredProductsStream` | `/api/products?featured=1` | GET | ✅ `getProducts(featured: true)` — Round 6 server filter on `is_featured`. NOTE: the old stream sorted by `views` desc — Laravel has **no views column**; featured is boolean only. |
| `products` — `productsByShopStream` | `/api/products?shop_id=` | GET | ✅ `getProducts(shopId: …)` — Round 6 server filter. |
| `products` — `productsByCategoryStream` | `/api/products?category_id=` | GET | ✅ `getProducts(categoryId: …)` — `category_id` is a string column on Laravel. |
| `products` — `allProductsStream` | `/api/seller/products` | GET | ✅ `listSellerProducts()` (own products, any status) for sellers; there is no public all-status product list. Admins see all via the same endpoint. |
| `products/{id}` — `getProduct` | `/api/products/{id}` | GET | ✅ `getProduct()` → `{product}`; null on 404 (inactive products 404). |
| `products` — `createProduct` | `/api/seller/products` | POST | ✅ `createSellerProduct()` — `name, price, stock, condition` required; `brand?, description?, cost_price?, status?, images?` (URL strings), `category_id?, shop_id?` (own verified shop). Non-admin sellers need a verified phone (403 otherwise). Server generates the slug from `name`. |
| `products` — `updateProduct` | `/api/seller/products/{id}` | PATCH | ✅ `updateSellerProduct()` — `shop_id` cannot be changed (server rejects it). |
| `products` — `deleteProduct` | `/api/seller/products/{id}` | DELETE | ✅ `deleteSellerProduct()` — soft-hide: server sets `status=hidden`, returns `{message}` (no hard delete). |
| `categories` — `categoriesStream`, `getCategory` | `/api/categories` | GET | ✅ `getCategories()` — paginated envelope, `per_page=100`; only `is_active` categories, ordered by `sort_order, name`. Optional `q` filter exists server-side. There is no single-category endpoint. |
| `categories` — `createCategory` / `updateCategory` / `deleteCategory` | — | — | ❌ **GAP — no endpoint.** Category admin is web-only. |
| `shops` — `shopsStream` | `/api/shops` | GET | ✅ `getShops(query: …)` — verified shops only (server-side), `q` searches name/city/description, `per_page` ≤100. |
| `shops/{id}` — `shopStream`, `getShop` | `/api/shops/{id}` | GET | ✅ `getShop()` → `{shop}` with nested `owner {id, name}` and active `products`; null on 404 (unverified shops 404). |
| `shops` — `getShopByOwner` | `/api/shop/me` | GET | ✅ `getMyShop()` — own shop + `verificationRequests`; null on 404 (no shop). |
| `shops` — `createShop` | `/api/shop` | POST | ✅ `createShop()` — `name, phone, address` required; `description?, latitude?, longitude?, opening_hours?, facebook_url?, instagram_url?, tiktok_url?, website_url?, logo_url?, cover_url?`. Caller becomes `seller` (unless admin); 409 if a shop already exists. |
| `shops` — `updateShop` | `/api/shop/me` | PATCH | ✅ `updateMyShop()` — same fields as create (all optional). |
| `shops` — `deleteShop` | — | — | ❌ **GAP — no endpoint.** Shops cannot be deleted via API. |
| `shops` — `updateShopVerified` | `/api/admin/verifications/{id}/review` | POST | ✅ `reviewVerification(decision: approved\|rejected)` — approving a verification verifies the shop; there is no direct "set verified" endpoint. |
| `users` — `getUser`, `userStream`, `createUser`, `updateUser` | `/api/auth/me` | GET | ⚠️ Partial — `restoreSession()` returns the signed-in user only. There is no get-user-by-id / user-list / user-update API. `createUser` = `register()` (auth service). |
| `users` — `allUsersStream`, `updateUserStatus`, `updateUserRole` | — | — | ❌ **GAP — no endpoint.** User admin is web-only. |
| `orders` — `ordersByBuyerStream` / `ordersByShopStream` / `allOrdersStream` | `/api/orders` | GET | ✅ `listOrders()` — role-scoped server-side: buyer → own orders, seller → orders for their products, admin → all. Paginated, newest first, `items.product` eager-loaded. |
| `orders/{id}` — `getOrder` | `/api/orders/{id}` | GET | ✅ `getOrder()` → `{order}` with `items.product` + `shop`; null on 404 / forbidden. |
| `orders` — `createOrder` | `/api/orders` | POST | ✅ See §1. |
| `orders` — `updateOrder` | `/api/orders/{id}/status` | PATCH | ✅ See §1 (`updateOrderStatus`). Buyer cancel/complete are separate: `POST /api/orders/{id}/cancel`, `POST /api/orders/{id}/complete` (`cancelOrder()`, `completeOrder()`). |
| `users/{id}/cart` — `cartStream`, `addToCart`, `removeFromCart`, `clearCart` | — | — | ❌ **GAP — no cart API by design.** Cart is client-side only (SharedPreferences / in-memory). No server persistence. |
| `users/{id}/addresses` — `addressesStream`, `addAddress`, `deleteAddress` | `/api/addresses` | GET/POST/PUT/DELETE | ✅ `listAddresses()` (`{addresses: [...]}`), `createAddress()`, `updateAddress()` (PUT), `deleteAddress()`, plus `setDefaultAddress()` (`POST /api/addresses/{id}/default`). NOTE: recipient field is `recipient_name` (see §3). |
| `users/{id}/favorites` — `favoriteIdsStream`, `addFavorite`, `removeFavorite` | `/api/favorites` | GET/POST/DELETE | ✅ `listFavorites()` (paginated `{id, user_id, product_id, product}` rows), `addFavorite()` (`{product_id}`, idempotent), `removeFavorite(favoriteId)` — **the DELETE id is the favorite row id, not the product id** — `checkFavorites()` (`POST /api/favorites/check`, `{product_ids}` → `{favorite_product_ids}`). |
| `chats` — `chatsStream`, `chatStream` | `/api/conversations` | GET | ✅ `listConversations()` — paginated; `participant_one_id`/`participant_two_id`, `order_id`/`product_id`/`shop_id`, `last_message_at`, `messages_count`, nested `participantOne`/`participantTwo {id, name}`. No single-chat GET; re-list or keep the created object. No `last_message` text, no typing (see §3). |
| `chats/{id}/messages` — `messagesStream` | `/api/conversations/{id}/messages` | GET | ✅ `listMessages()` — newest first, paginated (Firestore was oldest first — reverse for display). |
| `chats` — `createOrGetChat` | `/api/conversations` | POST | ✅ `createConversation({participantId?, orderId?, productId?, shopId?})` — server derives the other participant from the context and reuses the existing conversation. Old code built the id as `sortedIds.join('_')` — Laravel ids are server-generated ints. |
| `chats` — `sendMessage`, `setTyping`, `markChatRead` | — | — | See §1 (`sendChatMessage` ✅, `setTyping` ❌ GAP, `markChatRead` ✅). |
| `offers` — `offersForBuyerStream`, `offersForSellerStream` | — | — | ❌ **GAP — no endpoint** (see §1). |
| `reviews` — `reviewsByProductStream` | — | — | ❌ **GAP — no endpoint** (see §1). |
| `expenses` — `expensesStream` | `/api/business/expenses` | GET | ✅ `listExpenses()` — paginated, newest `expense_date` first. |
| `expenses` — `createExpense`, `deleteExpense` | — | — | ✅ See §1. |
| `inventory_movements` — `inventoryMovementsStream` | `/api/business/inventory/movements` | GET | ✅ `listInventoryMovements({shopId?, productId?, type?})` — paginated. Server `type` ∈ `sale\|purchase\|adjustment\|correction\|return` (see §3). |
| `inventory_movements` — `createInventoryMovement`, `updateProductStock` | `/api/business/inventory/adjust` | POST | ✅ See §1 (`adjustStock`). No "set stock" — send a delta. |
| `pos_sales` — `posSalesStream` | — | — | ⚠️ **No list endpoint.** POS sales are created via `POST /api/business/pos/sales` and visible inside `GET /api/business/reports/summary` aggregates and the print queue (`pos_sale` nested on print jobs). There is no `GET /api/business/pos/sales`. |
| `pos_sales` — `createPOSSale` | `/api/business/pos/sales` | POST | ✅ See §1. |
| `orders` — `customersStream` | — | — | ❌ **GAP — no endpoint.** No customer list API (derivable only from `listOrders()` buyer ids + names — but orders do not embed buyer names). |
| `verification_requests` — `verificationsStream` | `/api/admin/verifications` | GET | ✅ `listAdminVerifications({status?})` — paginated, newest first, nested `shop` + `submitter {id, name, email}`. |
| `verification_requests` — `myVerificationStream` | `/api/seller/verification` | GET | ✅ `getMyVerificationRequests()` — `{requests: [...]}` for the own shop. |
| `verification_requests` — `createVerificationRequest` | `/api/seller/verification` | POST | ✅ See §1. |
| `verificationRequests` — `updateVerificationStatus` | `/api/admin/verifications/{id}/review` | POST | ✅ See §1 (`reviewVerification`). NOTE the old code wrote to a *different* collection name (`verificationRequests` vs `verification_requests`) — Laravel has one source of truth. |
| `reports` — `reportsStream` | — | — | ❌ **GAP — no list endpoint.** Only the summary (below) exists. |
| `reports` — `createReportViaCallable`, `reviewReport`, `updateReportStatus` | — | — | ❌ **GAP — no endpoint** (see §1). |
| (no Firestore equivalent — server print queue) | `/api/business/print-jobs` | GET/POST | ✅ `listPrintJobs({shopId?, status?})`, `createPrintJob({posSaleId, reason?})`, `retryPrintJob()`, `markPrintJobPrinted()`, `discardPrintJob()` — `status` ∈ `pending\|printed\|failed\|discarded`. Print-job rows are raw maps (no `PrintJob` model in Flutter). Replaces the old browser-localStorage print queue. |
| (no Firestore equivalent — reports summary) | `/api/business/reports/summary` and `/api/admin/reports/summary` | GET | ✅ `getReportSummary({from?, to?})` / `getAdminReportSummary()` — `{range, pos: {count, revenue, cogs, gross_profit}, marketplace_orders: {count, revenue}, expenses: {total}, net_profit, daily_sales: [{day, count, revenue, gross_profit}]}`. Read-only. |
| `banners` — `bannersStream` | `/api/banners` | GET | ✅ `getBanners()` — **Round 6**; active + in-window only, ≤10, ordered by `sort_order`; items carry only `id, title, image_url, target_url` (see §3). |
| `banners` — `allBannersStream`, `createBanner`, `updateBanner`, `deleteBanner` | — | — | ❌ **GAP — no endpoint.** Banner admin (incl. inactive banners) is web-only (`ContentController`). |
| `notifications` — `notificationsStream` | `/api/notifications` | GET | ✅ `listNotifications()` → `({page, unreadCount})` — `{notifications: <paginator>, unread_count}`. |
| `notifications` — `createNotification` | — | — | ❌ **GAP — no endpoint.** Notifications are created server-side only (order/chat events). Clients only read/mark. |
| `notifications` — `markNotificationRead` | `/api/notifications/{id}/read` | POST | ✅ `markNotificationRead()` — returns the updated notification. Plus `markAllNotificationsRead()` (`POST /api/notifications/read-all`). |
| `app_settings` — `settingsStream`, `updateSettings` | — | — | ❌ **GAP — no endpoint.** No `app_settings` API. |
| (no Firestore equivalent) | `/api/analytics/track` | POST | ✅ `trackAnalyticsEvent(eventName, {eventData?})` — allowed: `product_view, search, category_view, shop_view, checkout_started, order_placed, chat_started, favorite_added, offer_created, review_submitted`. Use `product_view` instead of a views counter. |
| (auth — Firebase Auth, not FirestoreService) | `/api/auth/*` | — | ✅ `LaravelAuthService`: `login`, `register`, `restoreSession` (`GET /api/auth/me`), `logout`, `requestPhoneOtp` (`POST /api/auth/send-otp`), `verifyPhoneOtp` (`POST /api/auth/verify-otp`), `verifyPhoneWithChallenge` (`POST /api/auth/phone/verify`), `forgotPassword`, `resetPassword`, `updateProfile` (PATCH), `changePassword`. See §5. |

## 3. Field-mismatch notes (Flutter model ↔ Laravel JSON)

- **Ids: int vs String.** Laravel ids are integers (`"id": 42`); every
  Flutter model keeps `String` ids. `fromJson` converts with
  `toString()` (`laravelIdFromJson`). When calling an endpoint, parse back
  with `int.tryParse` — the services do this for path/body ids.
- **Dates: ISO strings, not Timestamps.** `created_at` /
  `updated_at` / `read_at` / `last_message_at` / `expense_date` arrive as
  ISO-8601 strings; `fromJson` uses `DateTime.tryParse`. `read_at` is
  nullable — `AppNotification.read` and `ChatMessage.read` are derived
  from `read_at != null` (no boolean column).
- **Money: decimal strings.** `price`, `cost_price`, `subtotal`,
  `delivery_fee`, `discount`, `total`, `unit_price`, `line_total`,
  `amount` arrive as strings (`"250000.00"`); `fromJson` parses with
  `double.tryParse` (`laravelDoubleFromJson`).
- **`name` vs `title` (Product).** Laravel products have BOTH columns
  (`title` backfilled from `name`). `Product.fromJson` prefers `name`,
  falls back to `title`. The create/update API takes `name` only.
  POS sale lines use `name` too. `OrderItem` titles come from the nested
  product's `name`.
- **`logo_url` / `cover_url` vs `logo` / `coverImage` (Shop).**
  `Shop.fromJson` maps `logo_url → logo`, `cover_url → coverImage`;
  social links are flat `facebook_url` / `instagram_url` / `tiktok_url` /
  `website_url` fields. Shops have **no `city` / `region` / `email`
  columns** (those model fields stay empty; the nested `owner` on detail
  responses is `{id, name}` only) and no rating/review/sales/follower
  counts — only `active_products_count` on list responses (→
  `totalProducts`). `latitude`/`longitude` are decimal strings.
- **`delivery_address` vs `shippingAddress` (Order).** Laravel stores
  the object as `delivery_address: {name, phone, address}` (no city /
  region / label); `Order.fromJson` maps it onto `Address`. Orders have
  no `payment_status` or `note` column (payment status stays `pending`,
  note stays null) and no `rejected` status.
- **`recipient_name` vs `name` (Address).** Laravel's field is
  `recipient_name`; `Address.fromJson` maps it to `name`, and
  `createAddress`/`updateAddress` send `recipient_name`. Laravel also
  has `postal_code` / `latitude` / `longitude` on addresses — no Flutter
  model fields for those.
- **No `views` on products.** There is no views column; the old
  `featuredProductsStream` sorted by `views`. Use `featured=1` and/or
  `POST /api/analytics/track` (`product_view`).
- **Product create/update takes `name`, not `title`; `compare_price` /
  `sku` / `barcode` / `weight` do not exist on Laravel** (stay null in
  the model). `category_id` is a string column; `category_ref_id` (int)
  is the fallback.
- **Category:** `icon_url → icon`, `parent_id → parentId`,
  `sort_order → order`. No single-category endpoint.
- **Chat:** participants are two int columns
  (`participant_one_id`, `participant_two_id`), not a list. No
  `last_message` text, no `last_message_by`, no typing, no `read_by`.
  Messages are text-only (`body` → `content`); `read_at` marks reads.
  Message lists come back newest-first (reverse Firestore's order).
- **Inventory movements:** server `type` ∈
  `sale|purchase|adjustment|correction|return`, derived from the reason
  text — never sent by the client. `InventoryMovement.fromJson` maps
  `sale → decrement`, `purchase`/`return → increment`, the rest by the
  sign of `quantity_delta`; `quantity` is `|quantity_delta|`; there is
  no previous/new stock in the payload (both 0); actor is `actor_id`.
- **POS sale:** lines are `{product_id, name, quantity, unit_price,
  line_total}`; no per-line cost price, no customer name/phone/note on
  the sale (sent values are ignored). `payment_method` ∈
  `cash|kbzpay|wavepay|bank_transfer` (no COD).
- **Expense:** date field is `expense_date`, description is
  `description` (not `date`/`note`).
- **VerificationRequest:** document URLs live in the `evidence` object
  (`business_license`, `nrc_front`, `nrc_back`, `selfie`); submitter is
  `submitted_by`, reviewer `reviewed_by`; owner/phone/address/social
  fields are not on the request (read them from the shop); the admin
  review note lands in `note`.
- **AppBanner:** `image_url → image`, `target_url → link`,
  `is_active → active`, `sort_order → order`; no `subtitle`. The public
  endpoint selects only `id, title, image_url, target_url`, so `active`
  is always true and `order` always 0 from it.
- **AppUser:** `name → displayName`, `phone_number → phoneNumber`;
  `role` is `user|seller|admin` — **`seller` was added to the
  `UserRole` enum in this round** (`userRoleFromString` /
  `userRoleToString` round-trip all three; `AppUser.isSeller` added).
  No avatar / FCM-token / shop-verified fields on the user object.
- **Pagination envelope.** Most lists return the paginator as the whole
  body; `notifications` wraps it under `notifications` (+
  `unread_count`); `addresses`/`banners`/`coupons` (admin)/
  `delivery_fees` (admin) return plain lists under a key; `categories`
  is a paginator. `PaginatedResult.fromJson` parses the envelope.

## 4. Order rules (server-enforced)

- COD only (`payment_method` must be `"cod"`; anything else is a 422).
- Single-seller only: all items must share one `seller_id` (422
  otherwise) — the client must split multi-seller carts into separate
  orders, one per seller.
- `idempotency_key` is required on create; replays return the original
  order with `replayed: true`. Same for POS sales, stock adjustments and
  expenses.
- Strict status transitions (any other move is a 422):
  `pending → confirmed | cancelled`, `confirmed → preparing | cancelled`,
  `preparing → shipped | cancelled`, `shipped → out_for_delivery`,
  `out_for_delivery → delivered`, `delivered → completed`.
  Buyer cancel works only while `pending`; buyer complete only while
  `delivered` (repeats are idempotent replays).
- The server computes `subtotal`, `delivery_fee` (from the active
  delivery-fee rule), `discount` (coupon) and `total` — the client never
  sends them.
- `OrderStatus.rejected` exists in Flutter but not on Laravel — never
  send it.

## 5. Auth notes

- `POST /api/auth/send-otp {phone_number, purpose}` with
  `purpose ∈ login|verification|password_reset` returns only
  `{message, expires_in}` (10 min) — the code is never returned and, in
  production, **no SMS provider is configured yet**, so OTP login cannot
  actually deliver a code until one is wired up (local/testing logs it).
- `POST /api/auth/verify-otp {phone_number, code, purpose}`: `login` →
  `{user, token}`; `verification` → `{message}` only;
  `password_reset` → `{reset_token}` (a 15-min Sanctum token used to
  change the password). `verifyPhoneOtp()` only returns a session for
  `purpose=login` and throws otherwise.
- The authed challenge flow is separate: `POST /api/auth/phone/request
  {phone_number}` → `{message, challenge_id, expires_in, delivery}`,
  then `POST /api/auth/phone/verify {challenge_id, code}` → `{user}`
  (see `verifyPhoneWithChallenge()`).
- `forgot-password` sends an **email** reset link; `reset-password`
  takes `{token, email, password, password_confirmation}` from that link.
- `change-password` revokes **all** tokens and returns a fresh one —
  `changePassword()` persists it so the session survives.
- `PATCH /api/auth/profile` accepts `name`, `phone_number`, `region`
  only; changing `phone_number` resets `phone_verified` server-side.
- 401 anywhere clears the stored token in `LaravelApiClient`;
  `restoreSession()` returns null in that case.
- Throttling applies per endpoint (e.g. login 6/min, send-otp 5/min,
  verify-otp 10/min) — a 429 surfaces as `ApiException` with the
  server's message.

## 6. GAP list (no Laravel endpoint — do not invent one)

| # | Capability | Why there is no endpoint |
|---|---|---|
| 1 | Offers (`createOffer`, `respondToOffer`, offer streams) | No offers table/routes. |
| 2 | Reviews (create + list by product; shop/product ratings) | No reviews table/routes. |
| 3 | Chat typing indicator (`setTyping`) | No typing state on conversations. |
| 4 | FCM token registration | No endpoint; `AppUser.fcmToken` has no server field. |
| 5 | Image upload to storage (product images, shop logo, verification docs) | No upload endpoint — clients must supply already-hosted URLs (`images[]`, `logo_url`, `*_url` doc fields). |
| 6 | Public banners admin (list all incl. inactive, create/update/delete) | `GET /api/banners` is public-read only; banner admin is web-only. |
| 7 | `app_settings` read/write | No endpoint. |
| 8 | Cart persistence | By design client-side only. |
| 9 | Report creation / review / admin report list | Only the read-only summary (`/api/business/reports/summary`, `/api/admin/reports/summary`) exists. |
| 10 | Admin user/shop management (list users, suspend, change role, delete shop) | Web-only. |
| 11 | Category admin (create/update/delete) | Web-only. |
| 12 | Customer list for a shop | No endpoint (see §2). |
| 13 | POS sale history list | No `GET /api/business/pos/sales` (see §2). |
| 14 | Realtime streams (all Firestore `snapshots()`) | REST only — poll / refetch on focus / after mutations. |
| 15 | Single conversation GET, single category GET | No endpoints; re-list or keep the created object. |

## 7. Endpoint inventory (all routes used by this client)

Auth: `POST /auth/register`, `POST /auth/login`, `GET /auth/me`,
`POST /auth/logout`, `POST /auth/send-otp`, `POST /auth/verify-otp`,
`POST /auth/phone/verify`, `POST /auth/forgot-password`,
`POST /auth/reset-password`, `PATCH /auth/profile`,
`POST /auth/change-password`.
Catalog: `GET /products`, `GET /products/{id}`, `GET /categories`,
`GET /shops`, `GET /shops/{id}`, `GET /shop/me`, `POST /shop`,
`PATCH /shop/me`, `GET /banners` (Round 6).
Orders/favorites/addresses/follows/coupons/chat/notifications:
`GET|POST /orders`, `GET /orders/{id}`, `POST /orders/{id}/cancel`,
`POST /orders/{id}/complete`, `PATCH /orders/{id}/status`,
`GET|POST /favorites`, `POST /favorites/check`,
`DELETE /favorites/{id}`, `GET|POST|PUT|DELETE /addresses`,
`POST /addresses/{id}/default`, `GET /shops/followed`,
`POST /shops/follow`, `POST /shops/follow/check`,
`DELETE /shops/follow/{id}`, `POST /coupons/validate`.
Seller/business/verification/admin:
`GET|POST /seller/products`, `PATCH|DELETE /seller/products/{id}`,
`GET /seller/verification`, `POST /seller/verification`,
`GET /business/inventory`, `GET /business/inventory/movements`,
`POST /business/inventory/adjust`, `POST /business/pos/sales`,
`GET|POST /business/print-jobs`, `POST /business/print-jobs/{id}/retry`,
`POST /business/print-jobs/{id}/printed`,
`POST /business/print-jobs/{id}/discard`,
`GET|POST /business/expenses`, `DELETE /business/expenses/{id}`,
`GET /business/reports/summary`, `GET /admin/reports/summary`,
`GET /admin/verifications`, `GET /admin/verifications/{id}`,
`POST /admin/verifications/{id}/review`,
`GET|POST|PATCH|DELETE /admin/coupons`,
`GET|POST|PATCH|DELETE /admin/delivery-fees`,
`POST /analytics/track`.
