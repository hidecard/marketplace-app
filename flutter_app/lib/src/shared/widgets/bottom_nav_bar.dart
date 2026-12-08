import 'package:flutter/material.dart';
import '../../l10n/gen/app_localizations.dart';

class BottomNavBar extends StatelessWidget {
  final int currentIndex;
  final ValueChanged<int> onTap;
  final int cartCount;
  final int notificationCount;

  const BottomNavBar({
    super.key,
    required this.currentIndex,
    required this.onTap,
    this.cartCount = 0,
    this.notificationCount = 0,
  });

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    return SafeArea(
      top: false,
      child: BottomNavigationBar(
        currentIndex: currentIndex,
        onTap: onTap,
        type: BottomNavigationBarType.fixed,
        selectedFontSize: 11,
        unselectedFontSize: 11,
        selectedLabelStyle: const TextStyle(fontWeight: FontWeight.w600),
        items: [
          BottomNavigationBarItem(
            icon: const _NavIcon(icon: Icons.home_outlined, activeIcon: Icons.home, isActive: false),
            activeIcon: const _NavIcon(icon: Icons.home, activeIcon: Icons.home, isActive: true),
            label: l10n.home,
          ),
          BottomNavigationBarItem(
            icon: const Icon(Icons.search),
            activeIcon: const Icon(Icons.search, size: 28),
            label: l10n.search,
          ),
          BottomNavigationBarItem(
            icon: _BadgedIcon(icon: Icons.favorite_border, count: 0, isActive: false),
            activeIcon: _BadgedIcon(icon: Icons.favorite, count: 0, isActive: true),
            label: l10n.favorites,
          ),
          BottomNavigationBarItem(
            icon: _BadgedIcon(icon: Icons.shopping_bag_outlined, count: cartCount, isActive: false),
            activeIcon: _BadgedIcon(icon: Icons.shopping_bag, count: cartCount, isActive: true),
            label: l10n.orders,
          ),
          BottomNavigationBarItem(
            icon: const Icon(Icons.person_outline),
            activeIcon: const Icon(Icons.person, size: 28),
            label: l10n.profile,
          ),
        ],
      ),
    );
  }
}

class _NavIcon extends StatelessWidget {
  final IconData icon;
  final IconData activeIcon;
  final bool isActive;
  const _NavIcon({required this.icon, required this.activeIcon, required this.isActive});

  @override
  Widget build(BuildContext context) {
    return Icon(isActive ? activeIcon : icon, size: isActive ? 26 : 24);
  }
}

class _BadgedIcon extends StatelessWidget {
  final IconData icon;
  final int count;
  final bool isActive;
  const _BadgedIcon({required this.icon, required this.count, required this.isActive});

  @override
  Widget build(BuildContext context) {
    final base = Icon(icon, size: isActive ? 26 : 24);
    if (count <= 0) return base;
    return Stack(
      clipBehavior: Clip.none,
      children: [
        base,
        Positioned(
          right: -6,
          top: -4,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
            decoration: BoxDecoration(
              color: Colors.red,
              borderRadius: BorderRadius.circular(10),
            ),
            constraints: const BoxConstraints(minWidth: 16, minHeight: 16),
            child: Text(
              count > 99 ? '99+' : '$count',
              style: const TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.bold),
              textAlign: TextAlign.center,
            ),
          ),
        ),
      ],
    );
  }
}

class NavRoutes {
  static const home = '/';
  static const search = '/search';
  static const favorites = '/favorites';
  static const orders = '/orders';
  static const profile = '/profile';

  static int indexFor(String location) {
    if (location.startsWith('/search')) return 1;
    if (location.startsWith('/favorites')) return 2;
    if (location.startsWith('/orders') || location.startsWith('/cart')) return 3;
    if (location.startsWith('/profile') || location.startsWith('/offers') || location.startsWith('/notifications') || location.startsWith('/business')) return 4;
    return 0;
  }
}
