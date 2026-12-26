import 'package:flutter/material.dart';
import '../../../../../l10n/gen/app_localizations.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import '../../../auth/presentation/cubit/auth_cubit.dart';
import '../../../cart/presentation/cubit/cart_cubit.dart';
import '../../../orders/presentation/cubit/orders_cubit.dart';
import '../../../shared/models/models.dart';
import '../../../shared/services/firestore_service.dart';

class CheckoutPage extends StatefulWidget {
  const CheckoutPage({super.key});

  @override
  State<CheckoutPage> createState() => _CheckoutPageState();
}

class _CheckoutPageState extends State<CheckoutPage> {
  final FirestoreService _fs = FirestoreService();
  final _formKey = GlobalKey<FormState>();
  List<Address> _addresses = [];
  Address? _selectedAddress;
  PaymentMethod _paymentMethod = PaymentMethod.cod;
  bool _isPlacing = false;
  final _noteController = TextEditingController();
  final _labelController = TextEditingController();
  final _nameController = TextEditingController();
  final _phoneController = TextEditingController();
  final _addrController = TextEditingController();
  final _cityController = TextEditingController();
  final _regionController = TextEditingController();

  @override
  void initState() {
    super.initState();
    _loadAddresses();
  }

  @override
  void dispose() {
    _noteController.dispose();
    _labelController.dispose();
    _nameController.dispose();
    _phoneController.dispose();
    _addrController.dispose();
    _cityController.dispose();
    _regionController.dispose();
    super.dispose();
  }

  Future<void> _loadAddresses() async {
    final auth = context.read<AuthCubit>().state;
    final uid = auth.appUser?.uid;
    if (uid == null) return;
    final addrs = await _fs.addressesStream(uid).first;
    if (mounted) setState(() => _addresses = addrs);
    if (addrs.any((a) => a.isDefault)) {
      setState(() => _selectedAddress = addrs.firstWhere((a) => a.isDefault));
    } else if (addrs.isNotEmpty) {
      setState(() => _selectedAddress = addrs.first);
    }
  }

  Future<void> _placeOrder() async {
    final l10n = AppLocalizations.of(context)!;
    if (_selectedAddress == null && !_formKey.currentState!.validate()) return;
    final auth = context.read<AuthCubit>().state;
    final user = auth.appUser;
    final shop = auth.shop;
    final cart = context.read<CartCubit>().state;
    if (user == null || cart.items.isEmpty) return;

    setState(() => _isPlacing = true);
    try {
      Address shipping;
      if (_selectedAddress != null) {
        shipping = _selectedAddress!;
      } else {
        shipping = Address(
          id: user.uid,
          userId: user.uid,
          label: _labelController.text.trim(),
          name: _nameController.text.trim(),
          phone: _phoneController.text.trim(),
          address: _addrController.text.trim(),
          city: _cityController.text.trim(),
          region: _regionController.text.trim(),
        );
        await _fs.addAddress(user.uid, shipping);
      }

      final subtotal = cart.subtotal;
      const delivery = 500.0;
      const discount = 0.0;
      final total = subtotal + delivery - discount;
      final items = cart.items
          .map((i) => OrderItem(
                productId: i.productId,
                title: i.title,
                image: i.image,
                price: i.price,
                quantity: i.quantity,
                subtotal: i.subtotal,
              ))
          .toList();

      final order = Order(
        id: DateTime.now().millisecondsSinceEpoch.toString(),
        orderNumber: 'ORD-${DateTime.now().millisecondsSinceEpoch}',
        buyerId: user.uid,
        shopId: shop?.id ?? '',
        items: items,
        subtotal: subtotal,
        deliveryFee: delivery,
        discount: discount,
        total: total,
        paymentMethod: _paymentMethod,
        paymentStatus: PaymentStatus.pending,
        status: OrderStatus.pending,
        shippingAddress: shipping,
        note: _noteController.text.trim().isEmpty ? null : _noteController.text.trim(),
      );

      await _placeOrderInternal(order);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('${l10n.failed}: $e')));
      }
    } finally {
      if (mounted) setState(() => _isPlacing = false);
    }
  }

  Future<void> _placeOrderInternal(Order order) async {
    final l10n = AppLocalizations.of(context)!;
    final ordersCubit = context.read<OrdersCubit>();
    final cartCubit = context.read<CartCubit>();
    await ordersCubit.create(
      items: order.items
          .map((i) => {
                'productId': i.productId,
                'quantity': i.quantity,
              })
          .toList(),
      address: {
        'label': order.shippingAddress.label,
        'name': order.shippingAddress.name,
        'phone': order.shippingAddress.phone,
        'address': order.shippingAddress.address,
        'city': order.shippingAddress.city,
        'region': order.shippingAddress.region,
      },
      deliveryFee: order.deliveryFee.toInt(),
      discount: order.discount.toInt(),
      paymentMethod: Order.paymentMethodToString(order.paymentMethod),
      note: order.note,
    );
    await cartCubit.clear();
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(l10n.orderPlaced)));
      context.go('/orders');
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    final cart = context.watch<CartCubit>().state;
    final subtotal = cart.subtotal;
    const delivery = 500.0;
    const discount = 0.0;
    final total = subtotal + delivery - discount;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.checkout)),
      body: _isPlacing
          ? const Center(child: CircularProgressIndicator())
          : Form(
              key: _formKey,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  Text(l10n.address, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 12),
                  if (_addresses.isEmpty)
                    Column(
                      children: [
                        TextFormField(
                          controller: _labelController,
                          decoration: InputDecoration(labelText: l10n.addressLabel),
                          validator: (v) => (v == null || v.isEmpty) ? l10n.required : null,
                        ),
                        TextFormField(
                          controller: _nameController,
                          decoration: InputDecoration(labelText: l10n.fullName),
                          validator: (v) => (v == null || v.isEmpty) ? l10n.required : null,
                        ),
                        TextFormField(
                          controller: _phoneController,
                          decoration: InputDecoration(labelText: l10n.phone),
                          validator: (v) => (v == null || v.isEmpty) ? l10n.required : null,
                        ),
                        TextFormField(
                          controller: _addrController,
                          decoration: InputDecoration(labelText: l10n.address),
                          validator: (v) => (v == null || v.isEmpty) ? l10n.required : null,
                        ),
                        Row(
                          children: [
                            Expanded(
                              child: TextFormField(
                                controller: _cityController,
                                decoration: InputDecoration(labelText: l10n.city),
                                validator: (v) => (v == null || v.isEmpty) ? l10n.required : null,
                              ),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: TextFormField(
                                controller: _regionController,
                                decoration: InputDecoration(labelText: l10n.region),
                                validator: (v) => (v == null || v.isEmpty) ? l10n.required : null,
                              ),
                            ),
                          ],
                        ),
                      ],
                    )
                  else
                    Column(
                      children: _addresses
                          .map(
                            (a) => InkWell(
                              onTap: () => setState(() => _selectedAddress = a),
                              child: Container(
                                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                                decoration: BoxDecoration(
                                  border: Border.all(color: Colors.grey[300]!),
                                  borderRadius: BorderRadius.circular(8),
                                  color: _selectedAddress == a ? Colors.blue[50] : null,
                                ),
                                child: Row(
                                  children: [
                                    Icon(
                                      _selectedAddress == a ? Icons.radio_button_checked : Icons.radio_button_unchecked,
                                      color: _selectedAddress == a ? Colors.blue : Colors.grey,
                                    ),
                                    const SizedBox(width: 12),
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          Text(a.label, style: const TextStyle(fontWeight: FontWeight.bold)),
                                          const SizedBox(height: 4),
                                          Text('${a.name} \u00b7 ${a.phone}'),
                                          Text('${a.address}, ${a.city}, ${a.region}'),
                                        ],
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          )
                          .toList(),
                    ),
                  const SizedBox(height: 24),
                  Text(l10n.paymentMethod, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 12),
                  Wrap(
                    spacing: 12,
                    children: [
                      // COD-only at launch (backend enforces in:cod);
                      // wallet methods are not offered until supported.
                      ...[PaymentMethod.cod].map((m) {
                        final label = switch (m) {
                          PaymentMethod.cash => l10n.paymentCash,
                          PaymentMethod.kbzpay => l10n.paymentKbzPay,
                          PaymentMethod.wavepay => l10n.paymentWavePay,
                          PaymentMethod.bankTransfer => l10n.paymentBankTransfer,
                          PaymentMethod.cod => l10n.paymentCod,
                          PaymentMethod.other => l10n.paymentOther,
                        };
                        return ChoiceChip(
                          label: Text(label),
                          selected: _paymentMethod == m,
                          onSelected: (_) => setState(() => _paymentMethod = m),
                        );
                      }),
                    ],
                  ),
                  const SizedBox(height: 24),
                  Text(l10n.orderSummary, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 12),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        children: [
                          _SummaryRow(label: l10n.subtotal, value: '$subtotal Ks'),
                          const SizedBox(height: 8),
                          _SummaryRow(label: l10n.deliveryFee, value: '$delivery Ks'),
                          const SizedBox(height: 8),
                          _SummaryRow(label: l10n.discount, value: '-$discount Ks'),
                          const Divider(),
                          _SummaryRow(label: l10n.total, value: '$total Ks', isBold: true),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _noteController,
                    decoration: InputDecoration(labelText: l10n.noteOptional),
                  ),
                  const SizedBox(height: 24),
                  SizedBox(
                    width: double.infinity,
                    child: ElevatedButton(
                      onPressed: _placeOrder,
                      style: ElevatedButton.styleFrom(backgroundColor: Theme.of(context).colorScheme.primary, foregroundColor: Colors.white),
                      child: Text(l10n.placeOrder),
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}

class _SummaryRow extends StatelessWidget {
  final String label;
  final String value;
  final bool isBold;
  const _SummaryRow({required this.label, required this.value, this.isBold = false});

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(label, style: TextStyle(fontWeight: isBold ? FontWeight.bold : FontWeight.normal)),
        Text(value, style: TextStyle(fontWeight: isBold ? FontWeight.bold : FontWeight.normal)),
      ],
    );
  }
}
