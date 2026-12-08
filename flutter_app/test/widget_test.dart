// Smoke test: the app boots to the login page for a signed-out user and
// shows the localised app title. Auth state is restored from the Laravel
// API (SharedPreferences token); no Firebase is touched by the widget
// itself, so this runs without Firebase plugins or network.

import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:marketplace_app/main.dart';

void main() {
  testWidgets('Marketplace app smoke test', (WidgetTester tester) async {
    // No stored Sanctum token, so auth restore resolves to signed-out.
    SharedPreferences.setMockInitialValues({});

    // Build our app and let the router + auth restore settle.
    await tester.pumpWidget(const MarketplaceApp());
    await tester.pumpAndSettle();

    // Guests land on /login, whose title is the localised app title.
    expect(find.text('Padaytharpin Marketplace'), findsOneWidget);
    expect(find.text('Sign In'), findsOneWidget);
  });
}
