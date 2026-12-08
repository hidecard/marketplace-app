import 'package:cloud_firestore/cloud_firestore.dart';
import 'models_part1.dart';

class Category {
  final String id;
  final String name;
  final String slug;
  final String? icon;
  final String? parentId;
  final int order;
  Category({
    required this.id,
    this.name = '',
    this.slug = '',
    this.icon,
    this.parentId,
    this.order = 0,
  });
  factory Category.fromMap(Map<String, dynamic> m, String id) => Category(
        id: id,
        name: m['name'] as String? ?? '',
        slug: m['slug'] as String? ?? '',
        icon: m['icon'] as String?,
        parentId: m['parentId'] as String?,
        order: m['order'] as int? ?? 0,
      );

  /// Parse a Laravel category: `icon_url` → [icon], `parent_id` →
  /// [parentId], `sort_order` → [order]. (`is_active` is always true in
  /// list responses — the server filters inactive categories out.)
  factory Category.fromJson(Map<String, dynamic> m) => Category(
        id: laravelIdFromJson(m['id']),
        name: m['name'] as String? ?? '',
        slug: m['slug'] as String? ?? '',
        icon: m['icon_url'] as String?,
        parentId: m['parent_id'] == null
            ? null
            : laravelIdFromJson(m['parent_id']),
        order: laravelIntFromJson(m['sort_order']),
      );
  Map<String, dynamic> toMap() => {
        'name': name,
        'slug': slug,
        'icon': icon,
        'parentId': parentId,
        'order': order,
      };
}

class CartItem {
  final String productId;
  final String shopId;
  final String title;
  final String image;
  final double price;
  final int quantity;
  final double subtotal;
  final int stock;
  CartItem({
    required this.productId,
    required this.shopId,
    this.title = '',
    this.image = '',
    this.price = 0,
    this.quantity = 1,
    this.subtotal = 0,
    this.stock = 0,
  });
  factory CartItem.fromMap(Map<String, dynamic> m) => CartItem(
        productId: m['productId'] as String? ?? '',
        shopId: m['shopId'] as String? ?? '',
        title: m['title'] as String? ?? '',
        image: m['image'] as String? ?? '',
        price: (m['price'] as num?)?.toDouble() ?? 0,
        quantity: m['quantity'] as int? ?? 1,
        subtotal: (m['subtotal'] as num?)?.toDouble() ?? 0,
        stock: m['stock'] as int? ?? 0,
      );
  Map<String, dynamic> toMap() => {
        'productId': productId,
        'shopId': shopId,
        'title': title,
        'image': image,
        'price': price,
        'quantity': quantity,
        'subtotal': subtotal,
        'stock': stock,
      };
  CartItem copyWith({int? quantity, double? subtotal}) => CartItem(
        productId: productId,
        shopId: shopId,
        title: title,
        image: image,
        price: price,
        quantity: quantity ?? this.quantity,
        subtotal: subtotal ?? this.subtotal,
        stock: stock,
      );
}

enum OrderStatus {
  pending,
  confirmed,
  preparing,
  shipped,
  outForDelivery,
  delivered,
  completed,
  cancelled,
  rejected,
}

OrderStatus orderStatusFromString(String? s) {
  switch (s) {
    case 'confirmed':
      return OrderStatus.confirmed;
    case 'preparing':
      return OrderStatus.preparing;
    case 'shipped':
      return OrderStatus.shipped;
    case 'out_for_delivery':
      return OrderStatus.outForDelivery;
    case 'delivered':
      return OrderStatus.delivered;
    case 'completed':
      return OrderStatus.completed;
    case 'cancelled':
      return OrderStatus.cancelled;
    case 'rejected':
      return OrderStatus.rejected;
    default:
      return OrderStatus.pending;
  }
}

String orderStatusToString(OrderStatus s) {
  switch (s) {
    case OrderStatus.confirmed:
      return 'confirmed';
    case OrderStatus.preparing:
      return 'preparing';
    case OrderStatus.shipped:
      return 'shipped';
    case OrderStatus.outForDelivery:
      return 'out_for_delivery';
    case OrderStatus.delivered:
      return 'delivered';
    case OrderStatus.completed:
      return 'completed';
    case OrderStatus.cancelled:
      return 'cancelled';
    case OrderStatus.rejected:
      return 'rejected';
    default:
      return 'pending';
  }
}

enum PaymentMethod { cash, kbzpay, wavepay, bankTransfer, other, cod }

PaymentMethod paymentMethodFromString(String? s) {
  switch (s) {
    case 'kbzpay':
      return PaymentMethod.kbzpay;
    case 'wavepay':
      return PaymentMethod.wavepay;
    case 'bank_transfer':
      return PaymentMethod.bankTransfer;
    case 'other':
      return PaymentMethod.other;
    case 'cod':
      return PaymentMethod.cod;
    default:
      return PaymentMethod.cash;
  }
}

enum PaymentStatus { pending, paid, refunded }

PaymentStatus paymentStatusFromString(String? s) {
  switch (s) {
    case 'paid':
      return PaymentStatus.paid;
    case 'refunded':
      return PaymentStatus.refunded;
    default:
      return PaymentStatus.pending;
  }
}

String paymentStatusToString(PaymentStatus s) {
  switch (s) {
    case PaymentStatus.paid:
      return 'paid';
    case PaymentStatus.refunded:
      return 'refunded';
    default:
      return 'pending';
  }
}

class OrderItem {
  final String productId;
  final String title;
  final String image;
  final double price;
  final int quantity;
  final double subtotal;
  OrderItem({
    required this.productId,
    this.title = '',
    this.image = '',
    this.price = 0,
    this.quantity = 1,
    this.subtotal = 0,
  });
  factory OrderItem.fromMap(Map<String, dynamic> m) => OrderItem(
        productId: m['productId'] as String? ?? '',
        title: m['title'] as String? ?? '',
        image: m['image'] as String? ?? '',
        price: (m['price'] as num?)?.toDouble() ?? 0,
        quantity: m['quantity'] as int? ?? 1,
        subtotal: (m['subtotal'] as num?)?.toDouble() ?? 0,
      );

  /// Parse a Laravel order item: `unit_price` → [price] (decimal
  /// string), `line_total` → [subtotal]. The nested `product` object
  /// (when eager-loaded) supplies [title] (`name`, falling back to
  /// `title`) and [image] (first entry of its `images` array).
  factory OrderItem.fromJson(Map<String, dynamic> m) {
    final product = m['product'];
    final productMap = product is Map<String, dynamic> ? product : null;
    final images = laravelStringListFromJson(productMap?['images']);
    return OrderItem(
      productId: laravelIdFromJson(m['product_id']),
      title: (productMap?['name'] as String?) ??
          (productMap?['title'] as String?) ??
          (m['title'] as String?) ??
          '',
      image: images.isEmpty ? '' : images.first,
      price: laravelDoubleFromJson(m['unit_price']),
      quantity: laravelIntFromJson(m['quantity'], 1),
      subtotal: laravelDoubleFromJson(m['line_total']),
    );
  }
  Map<String, dynamic> toMap() => {
        'productId': productId,
        'title': title,
        'image': image,
        'price': price,
        'quantity': quantity,
        'subtotal': subtotal,
      };
}

class Order {
  final String id;
  final String orderNumber;
  final String buyerId;
  final String shopId;
  final List<OrderItem> items;
  final double subtotal;
  final double deliveryFee;
  final double discount;
  final double total;
  final PaymentMethod paymentMethod;
  final PaymentStatus paymentStatus;
  final OrderStatus status;
  final Address shippingAddress;
  final String? note;
  final int codRejectionCount;
  final DateTime? createdAt;
  final DateTime? updatedAt;

  Order({
    required this.id,
    this.orderNumber = '',
    this.buyerId = '',
    this.shopId = '',
    this.items = const [],
    this.subtotal = 0,
    this.deliveryFee = 0,
    this.discount = 0,
    this.total = 0,
    this.paymentMethod = PaymentMethod.cash,
    this.paymentStatus = PaymentStatus.pending,
    this.status = OrderStatus.pending,
    required this.shippingAddress,
    this.note,
    this.codRejectionCount = 0,
    this.createdAt,
    this.updatedAt,
  });

  factory Order.fromMap(Map<String, dynamic> m, String id) => Order(
        id: id,
        orderNumber: m['orderNumber'] as String? ?? '',
        buyerId: m['buyerId'] as String? ?? '',
        shopId: m['shopId'] as String? ?? '',
        items: (m['items'] as List?)
                ?.map((e) => OrderItem.fromMap(e as Map<String, dynamic>))
                .toList() ??
            const [],
        subtotal: (m['subtotal'] as num?)?.toDouble() ?? 0,
        deliveryFee: (m['deliveryFee'] as num?)?.toDouble() ?? 0,
        discount: (m['discount'] as num?)?.toDouble() ?? 0,
        total: (m['total'] as num?)?.toDouble() ?? 0,
        paymentMethod: paymentMethodFromString(m['paymentMethod'] as String?),
        paymentStatus: paymentStatusFromString(m['paymentStatus'] as String?),
        status: orderStatusFromString(m['status'] as String?),
        shippingAddress: Address.fromMap(
            (m['shippingAddress'] as Map<String, dynamic>?) ?? {}, 'shipping'),
        note: m['note'] as String?,
        codRejectionCount: m['codRejectionCount'] as int? ?? 0,
        createdAt: (m['createdAt'] as Timestamp?)?.toDate(),
        updatedAt: (m['updatedAt'] as Timestamp?)?.toDate(),
      );

  /// Parse a Laravel order: integer ids → String, money fields are
  /// decimal strings, and the shipping address is the
  /// `delivery_address` object (`{name, phone, address}`) mapped onto
  /// [Address]. Laravel has no `payment_status` or `note` column on
  /// orders (those stay pending / null) and no `rejected` status — the
  /// server status set is `pending|confirmed|preparing|shipped|
  /// out_for_delivery|delivered|completed|cancelled`.
  factory Order.fromJson(Map<String, dynamic> m) {
    final address = m['delivery_address'];
    return Order(
      id: laravelIdFromJson(m['id']),
      orderNumber: m['order_number'] as String? ?? '',
      buyerId: laravelIdFromJson(m['buyer_id']),
      shopId: laravelIdFromJson(m['shop_id']),
      items: (m['items'] as List?)
              ?.whereType<Map<String, dynamic>>()
              .map(OrderItem.fromJson)
              .toList() ??
          const [],
      subtotal: laravelDoubleFromJson(m['subtotal']),
      deliveryFee: laravelDoubleFromJson(m['delivery_fee']),
      discount: laravelDoubleFromJson(m['discount']),
      total: laravelDoubleFromJson(m['total']),
      paymentMethod: paymentMethodFromString(m['payment_method'] as String?),
      paymentStatus: PaymentStatus.pending,
      status: orderStatusFromString(m['status'] as String?),
      shippingAddress: address is Map<String, dynamic>
          ? Address.fromJson(address)
          : Address(id: 'shipping'),
      note: null,
      codRejectionCount: laravelIntFromJson(m['cod_rejection_count']),
      createdAt: laravelDateFromJson(m['created_at']),
      updatedAt: laravelDateFromJson(m['updated_at']),
    );
  }

  Map<String, dynamic> toMap() => {
        'orderNumber': orderNumber,
        'buyerId': buyerId,
        'shopId': shopId,
        'items': items.map((e) => e.toMap()).toList(),
        'subtotal': subtotal,
        'deliveryFee': deliveryFee,
        'discount': discount,
        'total': total,
        'paymentMethod': paymentMethodToStringForModel(paymentMethod),
        'paymentStatus': paymentStatusToString(paymentStatus),
        'status': orderStatusToString(status),
        'shippingAddress': shippingAddress.toMap(),
        'note': note,
        'codRejectionCount': codRejectionCount,
        'createdAt': createdAt != null ? Timestamp.fromDate(createdAt!) : null,
        'updatedAt': updatedAt != null ? Timestamp.fromDate(updatedAt!) : null,
      };

  static String statusToString(OrderStatus s) => orderStatusToString(s);
  static String paymentMethodToString(PaymentMethod p) =>
      paymentMethodToStringForModel(p);
  static String paymentStatusToString(PaymentStatus p) =>
      paymentStatusToString(p);
}

String paymentMethodToStringForModel(PaymentMethod p) {
  switch (p) {
    case PaymentMethod.kbzpay:
      return 'kbzpay';
    case PaymentMethod.wavepay:
      return 'wavepay';
    case PaymentMethod.bankTransfer:
      return 'bank_transfer';
    case PaymentMethod.other:
      return 'other';
    case PaymentMethod.cod:
      return 'cod';
    default:
      return 'cash';
  }
}

class Review {
  final String id;
  final String productId;
  final String shopId;
  final String userId;
  final String? userName;
  final String? orderId;
  final int rating;
  final String comment;
  final List<String> images;
  final DateTime? createdAt;
  Review({
    required this.id,
    this.productId = '',
    this.shopId = '',
    this.userId = '',
    this.userName,
    this.orderId,
    this.rating = 5,
    this.comment = '',
    this.images = const [],
    this.createdAt,
  });
  factory Review.fromMap(Map<String, dynamic> m, String id) => Review(
        id: id,
        productId: m['productId'] as String? ?? '',
        shopId: m['shopId'] as String? ?? '',
        userId: m['userId'] as String? ?? (m['buyerId'] as String? ?? ''),
        userName: m['userName'] as String?,
        orderId: m['orderId'] as String?,
        rating: m['rating'] as int? ?? 5,
        comment: m['comment'] as String? ?? '',
        images:
            (m['images'] as List?)?.map((e) => e.toString()).toList() ?? const [],
        createdAt: (m['createdAt'] as Timestamp?)?.toDate(),
      );
  Map<String, dynamic> toMap() => {
        'productId': productId,
        'shopId': shopId,
        'userId': userId,
        'userName': userName,
        'orderId': orderId,
        'rating': rating,
        'comment': comment,
        'images': images,
        'createdAt': createdAt != null ? Timestamp.fromDate(createdAt!) : null,
      };
}

enum OfferStatus { pending, accepted, rejected, countered, expired }

OfferStatus offerStatusFromString(String? s) {
  switch (s) {
    case 'accepted':
      return OfferStatus.accepted;
    case 'rejected':
      return OfferStatus.rejected;
    case 'countered':
      return OfferStatus.countered;
    case 'expired':
      return OfferStatus.expired;
    default:
      return OfferStatus.pending;
  }
}

String offerStatusToString(OfferStatus s) {
  switch (s) {
    case OfferStatus.accepted:
      return 'accepted';
    case OfferStatus.rejected:
      return 'rejected';
    case OfferStatus.countered:
      return 'countered';
    case OfferStatus.expired:
      return 'expired';
    default:
      return 'pending';
  }
}

class Offer {
  final String id;
  final String chatId;
  final String productId;
  final String buyerId;
  final String sellerId;
  final double price;
  final double? counterPrice;
  final OfferStatus status;
  final DateTime? createdAt;
  final DateTime? updatedAt;
  Offer({
    required this.id,
    this.chatId = '',
    this.productId = '',
    this.buyerId = '',
    this.sellerId = '',
    this.price = 0,
    this.counterPrice,
    this.status = OfferStatus.pending,
    this.createdAt,
    this.updatedAt,
  });
  factory Offer.fromMap(Map<String, dynamic> m, String id) => Offer(
        id: id,
        chatId: m['chatId'] as String? ?? '',
        productId: m['productId'] as String? ?? '',
        buyerId: m['buyerId'] as String? ?? '',
        sellerId: m['sellerId'] as String? ?? '',
        price: (m['price'] as num?)?.toDouble() ?? 0,
        counterPrice: (m['counterPrice'] as num?)?.toDouble(),
        status: offerStatusFromString(m['status'] as String?),
        createdAt: (m['createdAt'] as Timestamp?)?.toDate(),
        updatedAt: (m['updatedAt'] as Timestamp?)?.toDate(),
      );
  Map<String, dynamic> toMap() => {
        'chatId': chatId,
        'productId': productId,
        'buyerId': buyerId,
        'sellerId': sellerId,
        'price': price,
        'counterPrice': counterPrice,
        'status': offerStatusToString(status),
        'createdAt': createdAt != null ? Timestamp.fromDate(createdAt!) : null,
        'updatedAt': updatedAt != null ? Timestamp.fromDate(updatedAt!) : null,
      };
  static String statusToString(OfferStatus s) => offerStatusToString(s);
}

enum MessageType { text, image, product, offer }

MessageType messageTypeFromString(String? s) {
  switch (s) {
    case 'image':
      return MessageType.image;
    case 'product':
      return MessageType.product;
    case 'offer':
      return MessageType.offer;
    default:
      return MessageType.text;
  }
}

String messageTypeToString(MessageType t) {
  switch (t) {
    case MessageType.image:
      return 'image';
    case MessageType.product:
      return 'product';
    case MessageType.offer:
      return 'offer';
    default:
      return 'text';
  }
}

class ChatMessage {
  final String id;
  final String chatId;
  final String senderId;
  final String content;
  final MessageType type;
  final bool read;
  final DateTime? createdAt;
  ChatMessage({
    required this.id,
    this.chatId = '',
    this.senderId = '',
    this.content = '',
    this.type = MessageType.text,
    this.read = false,
    this.createdAt,
  });
  factory ChatMessage.fromMap(Map<String, dynamic> m, String id) => ChatMessage(
        id: id,
        chatId: m['chatId'] as String? ?? '',
        senderId: m['senderId'] as String? ?? '',
        content: m['content'] as String? ?? '',
        type: messageTypeFromString(m['type'] as String?),
        read: m['read'] as bool? ?? false,
        createdAt: (m['createdAt'] as Timestamp?)?.toDate(),
      );

  /// Parse a Laravel message: `conversation_id` → [chatId], `body` →
  /// [content], `read` is `read_at != null`. Laravel messages are text
  /// only — there is no `type` column, so [type] is always text.
  factory ChatMessage.fromJson(Map<String, dynamic> m) => ChatMessage(
        id: laravelIdFromJson(m['id']),
        chatId: laravelIdFromJson(m['conversation_id']),
        senderId: laravelIdFromJson(m['sender_id']),
        content: m['body'] as String? ?? '',
        type: MessageType.text,
        read: m['read_at'] != null,
        createdAt: laravelDateFromJson(m['created_at']),
      );
  Map<String, dynamic> toMap() => {
        'chatId': chatId,
        'senderId': senderId,
        'content': content,
        'type': messageTypeToString(type),
        'read': read,
        'createdAt': createdAt != null ? Timestamp.fromDate(createdAt!) : null,
      };
  static String typeToString(MessageType t) => messageTypeToString(t);
}

class Chat {
  final String id;
  final List<String> participants;
  final String? productId;
  final String? orderId;
  final String? lastMessage;
  final DateTime? lastMessageAt;
  final String? lastMessageBy;
  final DateTime? createdAt;
  final Map<String, dynamic>? typing;
  final List<String> readBy;
  Chat({
    required this.id,
    this.participants = const [],
    this.productId,
    this.orderId,
    this.lastMessage,
    this.lastMessageAt,
    this.lastMessageBy,
    this.createdAt,
    this.typing,
    this.readBy = const [],
  });
  factory Chat.fromMap(Map<String, dynamic> m, String id) => Chat(
        id: id,
        participants:
            (m['participants'] as List?)?.map((e) => e.toString()).toList() ??
                const [],
        productId: m['productId'] as String?,
        orderId: m['orderId'] as String?,
        lastMessage: m['lastMessage'] as String?,
        lastMessageAt: (m['lastMessageAt'] as Timestamp?)?.toDate(),
        lastMessageBy: m['lastMessageBy'] as String?,
        createdAt: (m['createdAt'] as Timestamp?)?.toDate(),
        typing: m['typing'] is Map
            ? Map<String, dynamic>.from(m['typing'] as Map)
            : null,
        readBy: (m['readBy'] as List?)?.map((e) => e.toString()).toList() ?? const [],
      );

  /// Parse a Laravel conversation: participants are the two integer
  /// columns `participant_one_id` / `participant_two_id` (not a list),
  /// `order_id` / `product_id` / `shop_id` are the context. Laravel has
  /// no `last_message` text, no `last_message_by`, no typing indicator
  /// and no `read_by` list — those stay null / empty (only
  /// `last_message_at` and `messages_count` exist server-side).
  factory Chat.fromJson(Map<String, dynamic> m) => Chat(
        id: laravelIdFromJson(m['id']),
        participants: [
          laravelIdFromJson(m['participant_one_id']),
          laravelIdFromJson(m['participant_two_id']),
        ].where((id) => id.isNotEmpty).toList(growable: false),
        productId: m['product_id'] == null
            ? null
            : laravelIdFromJson(m['product_id']),
        orderId: m['order_id'] == null
            ? null
            : laravelIdFromJson(m['order_id']),
        lastMessage: null,
        lastMessageAt: laravelDateFromJson(m['last_message_at']),
        lastMessageBy: null,
        createdAt: laravelDateFromJson(m['created_at']),
        typing: null,
        readBy: const [],
      );
  Map<String, dynamic> toMap() => {
        'participants': participants,
        'productId': productId,
        'orderId': orderId,
        'lastMessage': lastMessage,
        'lastMessageAt':
            lastMessageAt != null ? Timestamp.fromDate(lastMessageAt!) : null,
        'lastMessageBy': lastMessageBy,
        'createdAt': createdAt != null ? Timestamp.fromDate(createdAt!) : null,
        'typing': typing,
        'readBy': readBy,
      };
}
