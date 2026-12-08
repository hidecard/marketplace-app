import 'dart:async';

import 'package:flutter/material.dart';

import '../../features/shared/models/models.dart';
import '../../core/api/laravel_api_client.dart';
import '../../core/api/laravel_catalog_service.dart';

/// Home hero carousel.
///
/// Loads the active admin banners from the Laravel API
/// (`GET /api/banners`) and falls back to the built-in gradient banners
/// when the API returns none or is unreachable (e.g. offline), mirroring
/// the web Home page behaviour.
class BannerCarousel extends StatefulWidget {
  const BannerCarousel({super.key});

  @override
  State<BannerCarousel> createState() => _BannerCarouselState();
}

class _BannerCarouselState extends State<BannerCarousel> {
  int _currentBanner = 0;
  Timer? _timer;
  List<AppBanner> _serverBanners = [];

  static const List<BannerData> _fallbackBanners = [
    BannerData(
      title: 'Welcome to Marketplace',
      subtitle: 'Buy and sell with trusted verified shops',
      gradientColors: [Colors.blue, Colors.lightBlue],
    ),
    BannerData(
      title: 'Free POS for Sellers',
      subtitle: 'Manage your business with our free tools',
      gradientColors: [Colors.green, Colors.lightGreen],
    ),
    BannerData(
      title: 'Shop with Confidence',
      subtitle: 'All verified shops are trusted and reliable',
      gradientColors: [Colors.orange, Colors.amber],
    ),
  ];

  @override
  void initState() {
    super.initState();
    _startAutoRotation();
    _loadBanners();
  }

  Future<void> _loadBanners() async {
    try {
      final banners =
          await LaravelCatalogService(LaravelApiClient()).getBanners();
      if (mounted) {
        setState(() {
          _serverBanners = banners;
          _currentBanner = 0;
        });
      }
    } catch (_) {
      // Offline or API error: keep the built-in fallback banners.
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  void _startAutoRotation() {
    _timer = Timer.periodic(const Duration(seconds: 5), (timer) {
      if (mounted) {
        final count = _itemCount;
        if (count > 1) {
          setState(() => _currentBanner = (_currentBanner + 1) % count);
        }
      }
    });
  }

  int get _itemCount =>
      _serverBanners.isNotEmpty ? _serverBanners.length : _fallbackBanners.length;

  @override
  Widget build(BuildContext context) {
    final count = _itemCount;
    return Container(
      height: 120,
      margin: const EdgeInsets.only(bottom: 24),
      child: Stack(
        children: [
          // Banner Content
          PageView.builder(
            itemCount: count,
            onPageChanged: (index) {
              setState(() => _currentBanner = index);
              _timer?.cancel();
              _startAutoRotation();
            },
            itemBuilder: (context, index) {
              if (_serverBanners.isNotEmpty) {
                return _ServerBannerTile(banner: _serverBanners[index]);
              }
              final banner = _fallbackBanners[index];
              return Container(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    colors: banner.gradientColors,
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                ),
                child: Center(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Text(
                          banner.title,
                          style: const TextStyle(
                            fontSize: 20,
                            fontWeight: FontWeight.bold,
                            color: Colors.white,
                          ),
                          textAlign: TextAlign.center,
                        ),
                        const SizedBox(height: 8),
                        Text(
                          banner.subtitle,
                          style: const TextStyle(
                            fontSize: 14,
                            color: Colors.white70,
                          ),
                          textAlign: TextAlign.center,
                        ),
                      ],
                    ),
                  ),
                ),
              );
            },
          ),
          // Indicator Dots
          if (count > 1)
            Positioned(
              bottom: 12,
              left: 0,
              right: 0,
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: List.generate(count, (i) {
                  return GestureDetector(
                    onTap: () {
                      setState(() => _currentBanner = i);
                      _timer?.cancel();
                      _startAutoRotation();
                    },
                    child: Container(
                      width: 8,
                      height: 8,
                      margin: const EdgeInsets.symmetric(horizontal: 4),
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color: i == _currentBanner
                            ? Colors.white
                            : Colors.white.withValues(alpha: 0.5),
                      ),
                    ),
                  );
                }),
              ),
            ),
        ],
      ),
    );
  }
}

class _ServerBannerTile extends StatelessWidget {
  final AppBanner banner;
  const _ServerBannerTile({required this.banner});

  @override
  Widget build(BuildContext context) {
    final hasImage = banner.image.isNotEmpty;
    return Stack(
      fit: StackFit.expand,
      children: [
        if (hasImage)
          Image.network(
            banner.image,
            fit: BoxFit.cover,
            errorBuilder: (_, _, _) => Container(
              decoration: const BoxDecoration(
                gradient: LinearGradient(
                  colors: [Colors.blue, Colors.lightBlue],
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                ),
              ),
            ),
          )
        else
          Container(
            decoration: const BoxDecoration(
              gradient: LinearGradient(
                colors: [Colors.blue, Colors.lightBlue],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
            ),
          ),
        Container(
          decoration: BoxDecoration(
            gradient: LinearGradient(
              colors: [Colors.black.withValues(alpha: 0.45), Colors.transparent],
              begin: Alignment.bottomCenter,
              end: Alignment.topCenter,
            ),
          ),
        ),
        Center(
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Text(
              banner.title,
              style: const TextStyle(
                fontSize: 20,
                fontWeight: FontWeight.bold,
                color: Colors.white,
              ),
              textAlign: TextAlign.center,
            ),
          ),
        ),
      ],
    );
  }
}

class BannerData {
  final String title;
  final String subtitle;
  final List<Color> gradientColors;

  const BannerData({
    required this.title,
    required this.subtitle,
    required this.gradientColors,
  });
}
