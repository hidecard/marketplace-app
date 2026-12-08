import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:marketplace_app/l10n/gen/app_localizations.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_app_check/firebase_app_check.dart';
import 'src/core/constants/app_constants.dart';
import 'src/core/firebase/firebase_options.dart';
import 'src/core/theme/app_theme.dart';
import 'src/features/auth/presentation/cubit/auth_cubit.dart';
import 'src/features/products/presentation/cubit/products_cubit.dart';
import 'src/features/categories/presentation/cubit/categories_cubit.dart';
import 'src/features/cart/presentation/cubit/cart_cubit.dart';
import 'src/features/orders/presentation/cubit/orders_cubit.dart';
import 'src/features/chat/presentation/cubit/chat_cubit.dart';
import 'src/features/business/presentation/cubit/business_cubit.dart';
import 'src/features/pos/presentation/cubit/pos_cubit.dart';
import 'src/features/expenses/presentation/cubit/expenses_cubit.dart';
import 'src/features/inventory/presentation/cubit/inventory_cubit.dart';
import 'src/features/customers/presentation/cubit/customers_cubit.dart';
import 'src/features/reports/presentation/cubit/reports_cubit.dart';
import 'src/core/router/app_router.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  // Firebase still backs chat/offline-era features that have not moved to
  // the Laravel API yet (see FLUTTER_API_CONTRACT.md). If Firebase is
  // unavailable (no config, no Play Integrity provider, no network), the
  // app must still start — Laravel auth and browsing work without it.
  try {
    if (Firebase.apps.isEmpty) {
      await Firebase.initializeApp(
        options: DefaultFirebaseOptions.currentPlatform,
      );
    }
    await FirebaseAppCheck.instance.activate(
      androidProvider: AndroidProvider.playIntegrity,
      appleProvider: AppleProvider.deviceCheck,
    );
  } on FirebaseException catch (e) {
    if (e.code != 'duplicate-app') {
      debugPrint('Firebase unavailable, continuing without it: $e');
    }
  } catch (e) {
    debugPrint('Firebase unavailable, continuing without it: $e');
  }

  runApp(const MarketplaceApp());
}

class MarketplaceApp extends StatelessWidget {
  const MarketplaceApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MultiBlocProvider(
      providers: [
        BlocProvider(create: (_) => AuthCubit()..checkAuthStatus()),
        BlocProvider(create: (_) => ProductsCubit()),
        BlocProvider(create: (_) => CategoriesCubit()),
        BlocProvider(create: (_) => CartCubit()),
        BlocProvider(create: (_) => OrdersCubit()),
        BlocProvider(create: (_) => ChatCubit()),
        BlocProvider(create: (_) => BusinessCubit()),
        BlocProvider(create: (_) => POSCubit()),
        BlocProvider(create: (_) => ExpensesCubit()),
        BlocProvider(create: (_) => InventoryCubit()),
        BlocProvider(create: (_) => CustomersCubit()),
        BlocProvider(create: (_) => ReportsCubit()),
      ],
      child: MaterialApp.router(
        title: AppConstants.appName,
        debugShowCheckedModeBanner: false,
        theme: AppTheme.lightTheme,
        routerConfig: appRouter,
        localizationsDelegates: const [
          AppLocalizations.delegate,
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        supportedLocales: const [Locale('en'), Locale('my')],
        localeResolutionCallback: (locale, supportedLocales) {
          if (locale == null) return supportedLocales.first;
          for (final supported in supportedLocales) {
            if (supported.languageCode == locale.languageCode) return supported;
          }
          return supportedLocales.first;
        },
      ),
    );
  }
}
