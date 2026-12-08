# Padetha Marketplace Project Todo List

> **Last updated:** 2026-10-21
>
> **Current priority:** Laravel + MySQL backend migration with Inertia React TypeScript as the only Web/Admin target. Flutter/Android work remains preserved and deferred until the Web release is stable.
> **Status rule:** `[x]` means implemented and locally verified in this repository. `[ ]` means deployment, credentials, automated coverage, staging validation, or implementation is still required.

## 0. Laravel + MySQL Migration

- [x] Pull the latest `main` branch before starting the Inertia migration.
- [x] Install Laravel Inertia v2, React, TypeScript, Vite, and Tailwind build dependencies.
- [x] Add the Inertia Blade root, shared auth/flash props, React TypeScript entrypoint, layout, home, login, register, dashboard, and product-list pages.
- [x] Add Laravel session login/register/logout routes and server-owned role/status defaults for the Inertia frontend.
- [x] Configure the supplied `easyzaymm.com` URL and MySQL environment locally in ignored `backend/.env`.
- [x] Replace the Firebase/Cloudflare CI workflow with Laravel test/build artifact CI.
- [ ] Finish migrating every existing Web/Admin screen and interaction from Firebase SPA code to Inertia pages/controllers.
- [ ] Remove the legacy Web/Admin Firebase packages, services, env variables, and source after feature parity is verified.
- [ ] Add production PHP hosting/deploy credentials for `https://easyzaymm.com/`; Cloudflare Worker deployment is no longer the target.
- [x] Add production environment validation that blocks deploys with missing keys, debug mode, HTTP URLs, or incomplete MySQL credentials.
- [ ] Configure the real Hostinger/GitHub production secrets and verify a production deploy with the owner.
- [x] Audit Firebase coupling across Web, Admin, and Functions before migration.
- [x] Scaffold `backend/` as a Laravel 13 API with Sanctum token authentication.
- [x] Add MySQL-compatible users, shops, products, orders, and order-items migrations.
- [x] Enforce server-owned registration defaults: `role=user`, `status=active`, `phone_verified=false`.
- [x] Add active-admin middleware requiring exactly `role=admin` and `status=active`.
- [x] Validate Laravel migrations, API route registration, and the full backend test suite.
- [x] Create idempotent Admin, Seller, and User seed data with environment-controlled passwords.
- [x] Seed a verified demo Seller shop and active demo product for local checkout testing.
- [x] Add the Web API client boundary and migrate authentication without breaking Firebase fallback.
- [x] Add Laravel `user`, `seller`, and `admin` roles with active-status enforcement middleware and feature tests.
- [x] Add Laravel authentication endpoints for register, login, current user, profile update, password change, logout, and logout-all.
- [x] Add login throttling, Sanctum role abilities, inactive-account rejection, and authentication endpoint tests.
- [x] Add Laravel product browsing, seller-owned product management, and transaction-based server-authoritative checkout endpoints.
- [x] Add admin bypass for inventory/POS/product operations and authorized expense deletion with feature tests.
- [x] Scope idempotency uniqueness to buyer/shop for orders, inventory, POS, and expenses with regression tests.
- [x] Connect the Web product/order screens to the Laravel API without breaking Firebase fallback.
- [x] Add Laravel shop creation, server-side seller promotion, verification submission, rejection/resubmission, and Admin approval endpoints.
- [x] Add Laravel verified-seller inventory, transactional POS, and idempotent expense APIs.
- [x] Add seller-scoped and admin-wide Laravel report summaries for POS, marketplace orders, expenses, and net profit.
- [x] Add Laravel participant-scoped chat, message read state, notification inbox, unread counts, and read APIs.
- [x] Create a Firebase-to-MySQL data migration and reconciliation script.
- [ ] Configure staging MySQL, run critical-flow QA, rehearse rollback, then cut production over.
- [x] Add a read-only staging smoke script and GitHub Actions workflow for public health, assets, login, and authenticated API checks.
- [ ] Rehearse the backup restore on a disposable staging copy and record the rollback result.
- [ ] Add staging-only GitHub secrets, run the complete critical-flow checklist, and record a rollback rehearsal.

### Current cutover checkpoint

- [x] Laravel Inertia React TypeScript shell builds successfully with Vite.
- [x] Inertia home, auth, dashboard, and product-list pages are backed by Laravel routes/controllers.
- [x] Laravel session auth shares active user role/status through Inertia props.
- [x] Legacy Firebase/Cloudflare workflow is disabled; Laravel artifact CI is now the repository workflow.
- [x] Backend suite passes: 36 tests and 128 assertions; Inertia production build passes.
- [x] Add Inertia seller shop creation and verification submission pages with role-protected Laravel routes.
- [x] Add Inertia Admin verification moderation page with evidence links and approve/reject actions.
- [x] Add verified-seller Inertia product list, create, edit, hide, pagination, and catalog image URL flows.
- [x] Add Inertia public product detail pages with Laravel product-field/search compatibility.
- [x] Add session cart, quantity updates, remove actions, COD checkout, stock locking, and idempotent order creation.
- [x] Add buyer order history and order detail pages with delivery and line-item summaries.
- [x] Add verified-seller Inertia inventory page with server-side stock adjustments.
- [x] Add verified-seller Inertia POS page using server-authoritative stock, payment, COGS, and gross-profit logic.
- [x] Add verified-seller Inertia expense entry/list page with idempotent backend writes.
- [x] Add verified-seller Inertia reports page backed by date-aware Laravel report aggregation.
- [x] Port the main User, Seller, and Admin navigation shells and parity screens into Firebase-blue Inertia layouts.
- [x] Add a dedicated seller dashboard with Firebase-style metrics, quick actions, low-stock alert, and recent orders.
- [x] Add a dedicated user profile page with account card, order/favorite stats, verification prompts, and menu actions.
- [x] Add dedicated buyer/seller offers screens with seller accept, reject, and counter actions.
- [x] Add a dedicated customer reviews page with completed-order eligibility and server-side review creation.
- [x] Add dedicated Admin banner management and platform settings pages.
- [x] Add dedicated Seller shop settings page with server-side shop profile updates.
- [x] Complete the Reviews, Banners, and App Settings database columns with a forward-compatible migration and apply it to the configured database.
- [x] Add Laravel multipart product image uploads with public storage URLs while preserving external image URLs.
- [x] Add responsive Admin mobile navigation and keep verification moderation inside the Admin layout.
- [x] Add participant-authorized Inertia chat detail and message-send flow from the conversation list.
- [x] Port Firebase-specific chat creation to a participant-authorized Laravel endpoint with product context and deterministic conversation reuse.
- [x] Fix the production blank page: restore zero-byte Home/Admin pages, pin React to 19.2.3, version Vite assets, and correct Hostinger JavaScript MIME handling.
- [x] Replace generic parity GET screens with dedicated server-backed User, Seller, and Admin operations pages.
- [x] Add Admin user search data and protected active/suspend/ban status actions through Laravel routes.
- [x] Align Login/Register with the Firebase auth card: email/phone tabs, buyer/seller selector, icon fields, forgot-password flow, phone/shop registration data, and responsive mobile spacing.
- [x] Add server-authoritative Admin shop approval/rejection, product hide/show/delete, and order status actions.
- [x] Add server-authoritative Seller order fulfillment status actions with seller ownership checks.
- [x] Remove remaining web Favorites, Addresses, Notifications, and Offer-create mutations from the legacy parity controller.
- [x] Add buyer offer creation with product status, seller ownership, and amount validation.
- [x] Allow unverified sellers to reach the seller dashboard and verification screen while restricting business operations to verified shops.
- [x] Make the product-detail favorite heart functional with server-backed state and guest login fallback.
- [x] Add Admin category creation, slug/order fields, and active/hidden visibility actions.
- [x] Replace the non-functional shop listing links with a dedicated shop detail page matching the legacy Firebase layout.
- [x] Add server-authoritative shop follow/unfollow, follower count, seller message start, shop contact details, and active product browsing.
- [x] Fix Admin Dashboard Lucide icon typing, Seller verification form submission, and Inertia bootstrap TypeScript errors.
- [x] Allow Seller/Admin role order links to open scoped order details with the correct layout and buyer/seller context.
- [x] Add the missing User buyer-order relationship used by Seller customer counts.
- [x] Replace remaining shared Operations screens with role-specific visual pages where legacy Firebase layouts materially differ.
- [x] Complete Seller and Admin Category CRUD plus Seller/Admin Product CRUD with server-authoritative Laravel forms and routes.
- [x] Add automated feature coverage for Seller/Admin order-detail authorization and all role status-action boundaries.
- [x] Replace User Categories, Favorites, Notifications, and Addresses screens with dedicated Inertia pages matching the legacy mobile layout.
- [x] Add server-side address edit/default actions and single-notification read ownership checks.
- [x] Add dedicated User Messages list and Help & Support pages with Firebase-style empty states, FAQ cards, and navigation.
- [x] Fix product image delivery by normalizing legacy storage URLs, adding a Laravel media stream route, and updating all User/Shop/Product responses.
- [x] Improve Seller product create/edit UI with existing-image thumbnails and instant previews for newly selected files.
- [x] Normalize Seller catalog image URLs and protect inventory adjustments with seller ownership authorization.
- [x] Add a reusable image fallback so deleted legacy assets show a neutral placeholder instead of a broken-image icon across Marketplace, Shop, Product Detail, and Seller catalog pages.
- [x] Match the legacy User Home carousel with rotating banners, manual dots, legacy Burmese messaging, and the same fallback treatment in Cart product cards.
- [x] Preserve `storage/app/public` outside source deployments with a persistent Hostinger storage directory and recreate the public symlink on every release; backups/restores include upload contents and new Laravel uploads use `/media/...`.
- [x] Add a deployment guard that detects an incomplete Laravel vendor tree, including the exception renderer asset, before reusing the cache.
- [x] Restore normalized public shop logo/cover URLs, add Seller logo and cover uploads with previews, and deploy the repaired shop profile message flow.
- [x] Add a POST-compatible Seller settings route so multipart logo/cover uploads do not fail with HTTP 405 while the existing PUT route remains supported.
- [x] Make User order status tabs server-filtered and add buyer-only pending-order cancellation with transactional stock restoration.
- [x] Add saved-address selection to checkout while retaining manual delivery entry.
- [x] Apply graceful ProductImage fallback to User categories and favorites so missing legacy files no longer show broken image icons.
- [x] Repair Review page legacy-schema failures by avoiding explicit `products.title/name` query selects and loading eligible products through the Product model.
- [x] Store the delivered order reference on each buyer review for safer authorization and moderation traceability.
- [x] Restore the missing User Checkout page with saved-address selection, manual delivery entry, order summary, COD confirmation, and validation errors.
- [x] Clear the shared Inertia PageProps TypeScript errors across User Checkout/Chat/Addresses, Product Detail, Dashboard, Seller Verification, and Admin Product Form.
- [x] Fix shared Admin/Seller operations actions to honor GET, POST, and DELETE methods, including category edit/delete and Admin product deletion.
- [x] Restore Hostinger's missing Laravel exception-renderer CSS resource so protected Admin/Seller 403 responses no longer cascade into HTTP 500 errors.
- [x] Add dedicated Admin/Seller web feature tests for Seller POS, expense creation, inventory/product ownership, Admin shop/product/category moderation, and regular-user denial.
- [x] Fix role middleware response behavior: web requests redirect to `/dashboard` or `/seller/verification` with a flash error, while API requests retain JSON 403 responses.
- [x] Extend web authorization tests for regular-user Admin denial and unverified-Seller verification redirects; full suite now passes 51 tests and 209 assertions.
- [x] Replace static User header notification/cart dots with server-backed unread-notification and session-cart badges on desktop and mobile navigation.
- [x] Align the shared Inertia shell with the Firebase layout: server-backed seller mode destinations and no mobile bottom nav on Seller routes.
- [x] Replace the generic User `/shops` screen with a dedicated verified-shops page: search, server-side sorting, pagination, grid/list views, shop counts, and empty states.
- [x] Redesign User product search/listing to match the legacy Firebase flow: mobile filter drawer, clear-all filters, shop/city filter, price/condition/category filters, grid/list modes, result counts, pagination, and improved empty state.
- [x] Add buyer order-detail completion for delivered orders, delivery progress steps, product thumbnails, direct review action, and seller messaging entry point.
- [x] Align User Home horizontal shop/product rails with the Firebase edge-to-edge mobile pattern.
- [x] Align User Shops grid/list cards and Cart delivery preview with server-owned saved addresses and the active delivery-fee rule.
- [x] Add client-side conversation search and a proper no-results state to the User Messages page.
- [x] Repair the User Profile edit control: add a normal `/profile` update route, region persistence, inline edit form, Notifications menu link, and success/error feedback.
- [x] Make Product Detail Share functional with native mobile share and clipboard fallback.
- [x] Add a direct Make an Offer entry from Product Detail and preselect the originating product on the Offers page.
- [x] Make User Checkout server-authoritative for the active delivery-fee rule, final total, COD payment method, saved-address ownership, stock locking, and multi-seller rejection.
- [x] Add Checkout/payment feature tests covering successful COD placement, delivery fee calculation, stock decrement, invalid payment methods, cross-user addresses, and multi-seller carts.
- [x] Add User Dashboard live summary cards for total orders, in-progress orders, favorites, unread alerts, messages, seller onboarding, and role-aware quick links.
- [x] Improve User Order History with live per-status counts, preparing-order filtering, safe cancellation confirmation, and complete order-item previews.
- [x] Improve User Order Detail with delivery progress, subtotal/delivery/total breakdown, buyer completion, direct review entry, and direct seller chat creation.
- [x] Clear the remaining Shop Detail and User Notifications shared Inertia prop type errors found during the User-first UI validation pass.
- [x] Fix Seller Expenses form to submit the required expense date, validate amount/category client-side, and show Laravel validation errors.
- [x] Improve Seller POS mobile spacing and keep Seller operational forms server-backed.
- [x] Complete Seller category management UI with create, edit, delete, and visibility-aware operations controls.
- [x] Make Admin Dashboard recent orders clickable and label the platform reports action accurately.
- [ ] Remove legacy Firebase migration-only tooling and delete `web/`/`admin/` only after production parity and rollback verification.
- [ ] Delete `web/`, `admin/`, Firebase env variables/packages/services, and Firebase deployment code only after the parity checklist passes.

## 1. Completed in This Web-First Pass

### Web Build, Hosting, and CI

- [x] Clone and audit the repository against the supplied project PDF.
- [x] Configure the supplied Firebase Web values in local ignored `web/.env` and `admin/.env` files.
- [x] Fix the missing `addProduct` English/Burmese translation that blocked the Web build.
- [x] Fix the Web Vite output path from the incorrect root `dist/` directory to `web/dist/`.
- [x] Retired the old Cloudflare Worker packaging configuration; Hostinger is now the deployment target.
- [x] Removed the obsolete Cloudflare deployment workflow.
- [x] Run Web and admin typecheck, lint, and production builds in CI.
- [x] Build, lint, and unit-test Firebase Functions in CI.
- [x] Compile Firestore and Storage Rules with Firebase emulators in CI.
- [x] Keep Firebase Functions, Firestore indexes/rules, and Storage rules deployment independent of the Hostinger web deployment.
- [x] Upload and reuse the validated Web artifact instead of rebuilding during deployment.
- [x] Add deployment concurrency so an older workflow cannot overwrite a newer `main` build.
- [x] Document required GitHub secrets and the hosted URL in `README.md`.
- [x] Confirm local Web production build succeeds.
- [x] Confirm local admin production build succeeds.
- [x] Removed the obsolete Wrangler dry-run from the deployment checklist.
- [x] Smoke-test the fresh Web production preview and confirm the Marketplace page loads.

### Authentication and Identity Safety

- [x] Keep email/password authentication and phone OTP entry flows.
- [x] Change phone verification from signing into a separate phone account to linking the phone credential to the current account.
- [x] Add `syncPhoneVerification` so the backend updates `phoneVerified` only when Firebase Auth confirms a linked phone number.
- [x] Remove the unused client-authoritative `phoneVerified` update path.
- [x] Prevent normal users from changing protected role, status, phone-verification, and shop-verification fields in Firestore Rules.
- [x] Add an authenticated User boundary that preserves the intended destination and rejects suspended/banned accounts.
- [x] Add a Seller/onboarding boundary that lets shop owners reach the dashboard and verification flow before approval.
- [x] Keep seller operations behind the approved-and-verified shop middleware.
- [x] Add an active Firestore `admin` role in both Admin login and Admin protected routes.
- [x] Retired the separate Cloudflare Admin Worker; Admin is now served from the Hostinger deployment.
- [x] Fix Admin Tailwind/PostCSS configuration so production CSS utilities are emitted and loaded.
- [x] Verify new users default to `role: user`, `status: active`; Firestore Rules reject client-created admin roles and protect role/status updates.

### Shop Creation, Verification, and Business Access

- [x] Move shop creation from direct client writes to the `onCreateShop` callable.
- [x] Add transactional one-shop-per-owner and unique-slug lock documents.
- [x] Preserve shop logo, cover, address, contact, and social-link data during callable creation.
- [x] Preserve existing custom claims when adding a shop claim.
- [x] Move verification submission to the `submitVerification` callable.
- [x] Standardize verification data on the canonical `verification_requests` collection used by Web, admin, rules, and triggers.
- [x] Make one pending verification request per shop atomic and deterministic.
- [x] Validate and limit verification image type, size, and count.
- [x] Move admin approval/rejection to the transactional `reviewVerification` callable.
- [x] Keep Firebase Auth custom-claim updates outside Firestore transactions.
- [x] Set `verified`, `verificationStatus`, `businessModeEnabled`, and user `shopVerified` consistently on approval/rejection.
- [x] Support resubmission after rejection and show the admin rejection note.
- [x] Add a verified-business route guard for dashboard, POS, products, inventory, orders, analytics, reports, expenses, customers, and settings.
- [x] Keep shop creation and verification-status routes available before approval.
- [x] Update the sidebar to distinguish no shop, pending/rejected verification, and approved business access.
- [x] Remove unsupported seller access to global marketplace category management.

### Products, Orders, Stock, POS, and Profit

- [x] Add server-authoritative `saveProduct` create/update callable.
- [x] Require phone verification for individual listings and approved-shop ownership for business listings.
- [x] Prevent products from being reassigned between seller accounts.
- [x] Validate price, stock, condition, images, and seller identity on the server.
- [x] Record initial and edited stock movements for shop products.
- [x] Remove the Firestore-sized base64 image fallback; failed uploads now fail visibly.
- [x] Store pre-creation/shop/product images under authenticated user-owned Storage paths.
- [x] Make marketplace order creation server-authoritative for product price, stock, seller identity, totals, and COD-only payment.
- [x] Add support for individual-seller order identity independently of shop ownership.
- [x] Make POS sales server-authoritative and remove the insecure direct Firestore transaction fallback.
- [x] Require an approved verified shop for POS and manual stock changes.
- [x] Validate POS payment method and product status on the server.
- [x] Calculate POS subtotal, discount, tax, COGS, and gross profit on the server.
- [x] Render POS receipts and analytics from the server sale result.
- [x] Add caller-scoped idempotency for marketplace orders, POS sales, stock changes, expenses, and product saves.
- [x] Make order and POS idempotency checks transactionally race-safe.
- [x] Enforce the server order-state transition machine.
- [x] Route expense creation through its authorized callable.
- [x] Improve POS layout for mobile/tablet widths.
- [x] Record receipt-print intent and keep failed print payloads in a bounded local retry queue.
- [x] Fix marketplace checkout for legacy products without sellerId by resolving the shop owner server-side.
- [x] Split carts containing products from different sellers into separate COD orders.
- [x] Return a JSON-safe createOrder response so Firestore timestamp sentinels cannot surface as callable internal errors.
- [x] Return a JSON-safe onCreateShop response so shop creation cannot fail after the transaction commits.
- [x] Keep shop creation successful when optional Auth custom-claim propagation is temporarily unavailable.
- [x] Store new product images in a public marketplace-read namespace while retaining owner-only validated uploads.
- [x] Show actionable upload/save errors in the product form instead of generic failure messages.

### Chat, Notifications, and Trust Boundaries

- [x] Add server-authoritative deterministic `createChat` callable.
- [x] Resolve the real seller from the order, product, or shop instead of using a product ID as a chat participant.
- [x] Migrate order, product, and shop chat creation to the callable.
- [x] Remove arbitrary client notification document creation.
- [x] Remove insecure legacy `updateStock` and `sendPushNotification` callable endpoints.
- [x] Restrict analytics ingestion to authenticated callers and an event allowlist.
- [x] Trigger verification notifications from committed canonical verification writes.

### Firestore and Storage Security

- [x] Replace invalid `request.app` rule checks with supported authorization rules and documented App Check service enforcement.
- [x] Deny direct client writes to protected shops, products, orders, POS sales, chats/messages, offers, reviews, reports, expenses, verification requests, inventory movements, and backend operation locks.
- [x] Allow only safe owner-editable shop profile fields from the Web settings page.
- [x] Restrict notification updates to the owner and the `read` field only.
- [x] Preserve safe favorites, addresses, and admin-management paths.
- [x] Tighten Storage to authenticated owners, shop members, chat participants, and admins.
- [x] Enforce image MIME type and a 5 MB upload limit in both Web validation and Storage Rules.
- [x] Confirm Firestore and Storage Rules compile successfully in the emulator suite.
- [x] Confirm no service-account key or private deployment credential is committed.

### Local Verification Completed

- [x] Web TypeScript check.
- [x] Admin TypeScript check.
- [x] Web ESLint with zero warnings.
- [x] Admin ESLint with zero warnings.
- [x] Web production build and PWA generation.
- [x] Admin production build.
- [x] Firebase Functions TypeScript build.
- [x] Firebase Functions ESLint.
- [x] Existing Functions unit suite: 19 tests passing.
- [x] Firestore and Storage Rules emulator compilation.
- [x] `git diff --check`.
- [x] Removed the obsolete Wrangler deployment check.
- [x] Laravel migration validation against MySQL and SQLite.
- [x] Laravel Pint formatting for changed PHP files.
- [x] Laravel full test suite: 36 tests, 128 assertions.

## 2. Still Pending — Required Before Production Sign-Off

### Credentials and Actual Deployment

- [ ] Remove the unused `CLOUDFLARE_API_TOKEN` GitHub secret after confirming no other workflow needs it.
- [ ] Remove the unused `CLOUDFLARE_ACCOUNT_ID` GitHub secret after confirming no other workflow needs it.
- [x] Add GitHub secret `FIREBASE_SERVICE_ACCOUNT` with Firebase deployment permissions.
- [ ] Add `VITE_FIREBASE_VAPID_KEY` for production Web push notifications.
- [ ] Add `VITE_FIREBASE_APP_CHECK_KEY` for the Web PWA.
- [ ] Add the admin Web App Check key/provider configuration.
- [x] Push the workflow to `main` and confirm the GitHub Actions quality job passes.
- [x] Pass the production deployment-secret preflight in GitHub Actions.
- [x] Confirm Firebase Functions, Firestore indexes/rules, and Storage rules deploy from CI.
- [x] Initialize the Firebase Storage bucket and deploy hardened Storage Rules.
- [x] Removed the obsolete Cloudflare Worker deploy check.
- [x] Retired the old Worker asset URL check; production assets are now served by Hostinger.
- [ ] Revoke every Cloudflare token and R2 access credential exposed during setup, create replacements, and update only the GitHub secrets/integrations that actually use them.
- [ ] Confirm the Hostinger domain/document root and HTTPS certificate before production sign-off.

### App Check Rollout

- [ ] Register reCAPTCHA Enterprise/App Check providers for the Web PWA and admin app.
- [ ] Verify App Check tokens in staging for Firestore, Storage, Authentication, and callable Functions.
- [ ] Set repository variable `ENFORCE_APP_CHECK=true` only after both Web clients are configured.
- [ ] Enable App Check enforcement in Firebase Console for Firestore, Storage, and supported services.
- [ ] Restrict Firebase/Google API keys to the final production domains and APIs.
- [ ] Enable Android Play Integrity later when app work resumes.

### Automated Tests Still Missing

- [ ] Add Firestore Rules authorization tests for buyer, individual seller, shop owner, non-member, and admin roles.
- [ ] Add Storage Rules tests for user drafts, shop images, verification evidence, and unauthorized access.
- [x] Add duplicate order submission integration test with idempotent replay and single stock decrement.
- [x] Add MySQL-only process-level concurrent last-stock order test; local SQLite skips it and staging/MySQL execution remains required.
- [x] Add duplicate POS submission integration test with idempotent replay and single stock decrement.
- [x] Add buyer cancellation permission test.
- [x] Add completed-order-only review test.
- [x] Add one-review-per-product test.
- [x] Add own-product offer restriction test.
- [x] Add MySQL-only process-level one-shop-per-user concurrency test; local SQLite skips it and staging/MySQL execution remains required.
- [x] Add unique-shop-slug uniqueness test; true concurrent race rehearsal remains a staging requirement.
- [x] Add one-pending-verification-per-shop concurrency test (MySQL-only process-level test in `backend/tests/Feature/ConcurrentCriticalFlowTest.php`; skips on SQLite, needs staging MySQL to execute).
- [x] Add Web critical-flow tests for sign-up, phone link, listing, checkout, verification, and POS.
- [x] Add admin critical-flow tests for verification, reports, orders, users, and products (`backend/tests/Feature/AdminCriticalFlowTest.php`).

### Backend Follow-Up

- [x] Add caller-scoped idempotency to offer creation/response.
- [x] Add caller-scoped idempotency to review and report creation.
- [x] Complete a second callable-by-callable authorization audit, including all admin-only paths.
- [x] Scope idempotency uniqueness to buyer/shop for orders, inventory, POS, and expenses, with regression tests.
- [x] Add admin bypasses for inventory/POS/product operations and authorized expense deletion.
- [x] Add server-owned delivery-fee configuration with admin management endpoints.
- [x] Add explicit promotion/coupon models with order discount support (percentage/fixed, usage limits, validation).
- [x] Add retention/cleanup jobs for operation locks, analytics events, old notifications, rejected evidence, and local print retries.
- [x] Add rate limits/abuse controls for chat, offers, reports, reviews, follows, and analytics events.
- [x] Add pagination to large Web and admin collection screens.

### Web and Admin Product Work

- [x] Fix mobile BottomNav overlap with Cart/Product fixed action bars using shared safe-area-aware offsets and content spacing.
- [x] Add a full admin verification detail view with evidence-photo gallery rather than list-only review.
- [x] Replace the rejection `prompt()` with a designed moderation dialog.
- [ ] Complete Burmese/English coverage for remaining hard-coded Web and admin strings.
- [x] Add locale-aware date, number, and Myanmar kyat formatting.
- [ ] Add Web/admin error reporting such as Sentry.
- [ ] Monitor FCM delivery and provide a production notification-permission UX.
- [x] Add deployment rollback documentation and test the restore procedure with disposable database/storage fixtures.
- [x] Reduce the current large Web/admin JavaScript bundles with route-level code splitting.
- [ ] Complete manual staging QA on phone linking, individual selling, shop verification, business unlock, orders, chat, offers, POS, expenses, and admin moderation.
- [x] Add a CI release security baseline with tracked-secret checks and Composer/npm dependency audits.
- [ ] Complete manual release security review and owner QA sign-off on staging/production.

## 3. Flutter/Android App — Deferred Until Web Is Stable

- [ ] Run Flutter/Dart analyze and tests in CI. NOTE (Round 6, 2026-12-08, branch flutter-app-1): `.github/workflows/flutter.yml` created (flutter-action stable, pub get + gen-l10n + analyze + test, path-filtered to flutter_app/**), but `flutter pub get` still needs the user's approval in this VM (an earlier approval timed out unanswered) so analyze/test have NOT run yet — no `.dart_tool/package_config.json`. Static checks done instead: `dart format` parses all 96 Dart files clean, all relative imports resolve, all 105 l10n keys used exist in the ARBs. Widget smoke test updated for the localised login title; `flutter test` still to be run after `flutter pub get`.
- [x] Create and complete `app_en.arb` and `app_my.arb` localization files. NOTE (Round 6): expanded 36 → 150 keys each, key sets match exactly, valid JSON, wired via `l10n.yaml` + delegates in `main.dart`.
- [ ] Replace remaining hard-coded Flutter strings. NOTE (Round 6): replaced on home, cart, checkout, orders, order detail, profile, bottom nav, product card, search, login (105 of 150 keys used in Dart). Still hard-coded: most admin/business/chat/verification screens, `Qty: n`, `Ks` suffixes, `ORD-` prefix, `99+`.
- [x] Align Flutter callable contracts with the hardened Web/backend schemas. NOTE (Round 6): new Laravel API client (`lib/src/core/api/` — `LaravelApiClient`, `LaravelAuthService`, `LaravelCatalogService`) + `FLUTTER_API_CONTRACT.md` mapping every callable/Firestore collection to Laravel endpoints; AuthCubit, Products/Categories/Shops cubits, BannerCarousel, login and phone-verification pages migrated to the Laravel API (hashed PhoneOtp challenge flow; fake client-side demo OTP removed). Backend gaps (no endpoint — not invented): offers, reviews, chat typing, FCM token registration, image upload, app_settings, cart API, reports creation, admin category write endpoints, admin shop detail for unverified shops. Tiny backend additions on the same branch: `GET /api/banners` + `shop_id`/`featured` product filters (2 new tests, 10 assertions passing; full Laravel suite 198 tests, 1058 assertions, 3 skipped).
- [ ] Configure Android App Check with Play Integrity.
- [ ] Configure Crashlytics or Sentry for Flutter.
- [ ] Create and protect the real Android release signing key.
- [ ] Build a signed APK/AAB and upload it to internal testing.
- [ ] Perform Android buyer, seller, business, notification, offline, and low-end-device QA.

## 4. Explicitly Out of Scope for V1

- [x] Wallet, escrow, and online payment gateway.
- [x] Courier API integration.
- [x] Paid subscription and paid boost.
- [x] Multi-branch and staff-role management.
- [x] Advanced CRM.
- [x] AI recommendation system.
- [x] Native iOS release.

## 5. Current Definition of Done

The Web-first source is substantially hardened, all automated checks pass (Web TypeScript/lint/build, Admin TypeScript/lint/build, Firebase Functions TypeScript/lint/tests, Laravel backend full test suite 36/36, Laravel migrations validated on MySQL and SQLite, Pint formatting), the Firebase backend/rules are deployed, and the Hostinger deployment workflow is configured to serve the Laravel application. Laravel backend now includes password reset endpoints, delivery fee configuration, and coupon/promotion models with discount support. Full production sign-off still requires rotating the setup credentials exposed outside GitHub Secrets, configuring and enforcing App Check, adding the listed authorization/concurrency tests, and completing staging QA.
- [x] Fix responsive shared layout parity: Seller now has Seller-specific mobile bottom navigation, while User retains Marketplace navigation.
- [x] Add safe-area-aware mobile content padding so bottom navigation no longer covers page actions.
- [x] Improve Admin mobile sidebar behavior, active nested navigation states, compact headers, and responsive content padding.
- [x] Make local/testing OTP verification genuinely usable: generated code is returned to the profile UI and auto-filled only for the configured demo/log driver; production without an SMS provider fails honestly instead of claiming a code was sent.
- [x] Preserve the OTP challenge hash, expiry, attempt limit, user ownership check, and verified phone persistence.
- [x] Make completed/delivered Order Detail open the selected product directly in the eligible Reviews flow.
- [x] Add end-to-end web coverage for OTP request/verify and selected-product Review submission.
- [x] Pull the latest Laravel/Inertia UI refactor from GitHub and repair the two broken numeric-card formatters so TypeScript compiles again.
- [x] Add shared SEO head metadata with canonical, Open Graph, Twitter, and JSON-LD support for marketplace, product, and shop pages.
- [x] Add global SEO defaults, dynamic robots.txt, and public sitemap.xml routes for active products and verified shops.
- [x] Add dedicated Seller Customers/Analytics and Admin Users/Orders/Reports Inertia pages (previously generic Operations screens) with server-backed rows/cards; Admin Shops/Products/Categories and Seller Orders/Categories still use the generic Operations pages.
- [x] Add a shared Burmese/English helper (`backend/resources/js/lib/i18n.ts`, en/my dictionaries on the existing `marketplace-locale` key) and use it for the User/Seller and Admin navigation, language toggle, and the new dedicated pages; full per-page string coverage is still open.
- [x] Remove the unrouted legacy `ParityController` and `Parity/Screen` fallback; all live routes already render dedicated or Operations pages.
- [x] Clear the remaining TypeScript errors in Admin Settings, Cart, and Reviews pages; `tsc --noEmit` and the Vite production build pass.
- [x] Full Laravel suite passes locally: 71 tests, 310 assertions (3 MySQL-only concurrency tests skip on SQLite and still need staging MySQL).
- [x] Add individual listing `/sell` outside `verified.seller` with phone-verification gate, server-owned seller/shop, idempotent replay, owner edit, plus `GET /search`, standalone `GET /verify-phone`, Inertia 404 page, and per-order review route (`POST /orders/{order}/reviews`).
- [x] Deepen Seller POS to a multi-item cart with discount/tax, server-authoritative totals, printable receipt, and a bounded local print retry queue; add seller-scoped inventory movement history (web + API).
- [x] Add abuse reporting: user report form at `/report/:type/:id`, `POST /reports`, and an admin report queue with resolve/dismiss; the `reports` table previously had only an `id` column, so a migration adds the report fields.
- [x] Add Admin verification detail page with evidence-photo gallery and status-history timeline; add a Seller Reports from/to date picker (API already accepted `from`/`to`).
- [x] Replace the remaining generic Operations screens with dedicated Seller Orders/Categories and Admin Shops/Products/Categories Inertia pages; all live Seller/Admin routes now render dedicated pages.
- [x] Extend shared Burmese/English coverage to 564 keys in both `en` and `my` and 745 `t()` call sites across 45 of 51 TSX files (Home, Products, Cart/Checkout, Auth first); SEO meta, server-supplied strings, and the new POS/receipt strings are still English-only.
- [x] Full Laravel suite passes locally after the merge: 108 tests, 519 assertions (3 MySQL-only concurrency tests skip on SQLite and still need staging MySQL); `tsc --noEmit` clean and Vite production build passes. NOTE: this work is on local `main` only — `git push origin main` is blocked in this environment (`fatal: could not read Username for 'https://github.com'`, no credential helper, `gh` not logged in), so it is NOT on GitHub yet.
- [x] Audit remaining work (responsive, middleware/routes, features, per-role UI, live-site findings) and build the fixes on branch laravel-remaining-2: seller global-category CRUD removed (admin-only), web password-reset flow added (GET/POST /reset-password), unknown category slug now 404, duplicate admin product-delete removed, API seller products now verified.seller.or.admin, API shop creation role:user,admin, API inventory admin-safe, web seller routes admin-bypass, throttling on register/verification/offers/reviews/reports, web idempotency keys on checkout/POS/expense/inventory/offer/review/report, public API shops/categories/search + seller product index + admin verification show.
- [x] Admin shop suspend: shops.status active/suspended migration, suspended shops hidden from listings/checkout and seller ops blocked; inventory movement type column (sale/purchase/adjustment/correction/return) with server-side derivation and filter; Report buttons on product and shop pages; dead Operations/Index, Seller/Admin Operations and RoleOperationsPage removed; Admin coupons + delivery-fees web UI; SeoHead on categories page; shop_followers stub-table fix (was 500ing public shop pages).
- [x] Phone-size responsive + UI: Home grid min-width overflow, Cart bar safe-area offset, chat composer bound, Categories sticky rail, POS/inventory row touch targets (44px), row action buttons, cart stepper, category grid, view toggles, header icons, text-4xl/p-14 phone sizes; footer added to AppLayout/AdminLayout; app name defaults changed from Laravel to Easy Zay Mm (config, .env.example, blade, app.tsx) + og-default.svg; shop logo/cover and category image fallbacks; nav now includes /dashboard, /seller/offers, /seller/inventory/movements and renders the business mobile bottom nav; AdminLayout bell links to /notifications; error display added on Banners/Settings/CategoryForm/Offers/Shops/Addresses forms; OTP code no longer displayed or auto-filled on VerifyPhone or ProfileComplete (challenge ID auto-fill kept, it is not secret).
- [x] Burmese/English coverage extended to 667 keys in both en and my (was 569): Sell, VerifyPhone, Reports/Create, Seller POS/expenses/reports, InventoryMovements, Admin Reports/VerificationDetail, Error page and brand/social strings localised.
- [x] Full Laravel suite passes locally after the merge: 144 tests, 774 assertions (3 MySQL-only concurrency tests skip on SQLite and still need staging MySQL); tsc --noEmit clean and Vite production build passes. NOTE: this work is on local branch laravel-remaining-2 only — NOT pushed to GitHub in this run, for the main agent to push via snapshot.
- [x] Round 3 re-audit (branch laravel-remaining-3): every still-open item was checked against current code; none is flipped to done. Still open and owner-gated: production/Hostinger secrets, staging MySQL QA + rollback rehearsal, staging-only secrets, App Check / Firebase credentials, Cloudflare secret/token cleanup (verified: no workflow in .github/workflows references CLOUDFLARE_API_TOKEN or CLOUDFLARE_ACCOUNT_ID — removal itself is a GitHub-settings action for the owner), Firestore/Storage Rules tests, Sentry, FCM, manual staging QA + owner sign-off, Flutter (deferred), and deleting web/ + admin/ (gated on parity + rollback verification). The Burmese/English item stays open: client-rendered Laravel strings are covered (see below), but server-supplied flash/validation strings are still English and the legacy Web/Admin Firebase strings are untouched.
- [x] POS print queue is now server-side: print_jobs table (migration 2026_12_08_000001, unique per sale), PrintJob model, API endpoints (list/create/retry/mark-printed/discard, seller-scoped, admin bypass) and web endpoints delegating to them; the POS page loads pending server jobs and merges them with the localStorage fallback cache (server wins on duplicates), queues failures server-side on print failure, and marks jobs printed on a successful print/retry.
- [x] Demo OTP exposure removed: Web AuthController no longer flashes otp_code (the OTP_EXPOSE_CODE config option is gone) and no longer logs the code; API send-otp no longer returns dev_code. Tests assert the code is absent from the session/response and verify the flow through a challenge created with a known code. NOTE: this supersedes the older checkpoint line claiming the generated code "is returned to the profile UI and auto-filled" — that behaviour is intentionally gone. PhoneOtp still stores the code in plaintext in the database (pre-existing design, not changed here).
- [x] Shop approve/reject consolidated to the canonical verification review: OperationsController::updateShopStatus now delegates approved/rejected to RoleController::reviewVerification via the shop's pending VerificationRequest (422 when none exists); suspend/reactivate remain on the separate status column. Tests cover delegation, rejection with a note, and the no-pending-request 422.
- [x] API order cancel/complete added: POST /api/orders/{order}/cancel (buyer-only, pending only, transactional stock restore) and POST /api/orders/{order}/complete (buyer-only, delivered only), mirroring the web flows; repeat calls are idempotent replays. Tests cover both endpoints, authorization, and double-cancel stock safety.
- [x] i18n: SEO meta on Home, Products/Index/Show, Shops/Index/Show, and User/Categories now uses the shared en/my dictionaries (11 new seo* keys, 683 keys in both languages, parity verified by script); POS receipt labels were already translated. Server-side locale path added: SetLocale middleware reads the marketplace-locale cookie (written by the client toggle) or Accept-Language, sets the app locale, and shares it as the `locale` Inertia prop (tested). Server-supplied flash/validation strings stay English because there are no lang/en + lang/my files yet — that is the remaining work for full coverage.
- [x] Dead references cleaned: header comments in the 9 dedicated Admin/Seller/Category pages no longer mention the deleted generic Operations/RoleOperationsPage screens. The vendor autoload classmap still maps the deleted ParityController (generated file; cleans itself on the next composer dump-autoload). The Firebase-to-MySQL migration command (app/Console/Commands/MigrateFirebaseToMySQL.php) is intentionally kept: todo.md gates removing Firebase migration tooling on parity + rollback verification.
- [x] Round 3 verified locally (branch laravel-remaining-3, NOT pushed): full Laravel suite 160 tests, 855 assertions passing, 3 MySQL-only concurrency tests skipped on SQLite (was 144 tests / 774 assertions on main e792506); tsc --noEmit clean; Vite production build passes (artifacts restored after); Pint clean; git diff --check clean; 225 routes (was 215). Fixes found by running the tests: PrintJob scoping test corrected to the verified.seller.or.admin middleware behaviour, and backend/config/inertia.php published with pages path js/Pages (the Inertia default js/pages is lowercase and can never match this app's pages, so assertInertia page-existence checks always failed). PHP in this VM had to be restored from the apt cache (php8.3-cli/mbstring/xml/sqlite3/curl/zip/bcmath); php8.3-intl and php8.3-gd are not installed and are not needed by the suite.
