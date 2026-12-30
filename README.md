# Marketplace + Business Management Platform
# Easy Zay — Marketplace + Business Management Platform
A comprehensive marketplace application with integrated business management tools for sellers. Laravel + Inertia web app with a Flutter mobile app connected through the Laravel API.

> **CI status (2026-12-30):** the security workflow is green. The backup workflow is **not running yet** — its secrets are not configured, so do not rely on automated backups until they are set and a backup run is verified.

## Project Structure

```
marketplace-app/
├── firebase/              # Firebase configuration, functions, and rules
│   ├── functions/         # Cloud Functions (backend logic)
│   ├── firestore.rules    # Firestore security rules
│   ├── firestore.indexes.json
│   └── storage.rules      # Firebase Storage security rules
marketplace-app/
├── backend/               # Laravel application (API + Inertia web, Hostinger deploy)
├── flutter_app/           # Flutter mobile app (talks to the Laravel API)
├── web/                   # Web frontend assets
├── admin/                 # Admin web app
├── shared/                # Shared constants and utilities
└── firebase/              # Legacy only — NOT the backend; do not build on it
## Tech Stack

- **Backend**: Laravel (API + Inertia), deployed to Hostinger; push to `main` runs tests/build in GitHub Actions and deploys
- **Web frontend**: Inertia + React, TypeScript, Vite, Tailwind CSS
- **Mobile**: Flutter, connected through the Laravel API (no direct Firebase data path)
- **Payments**: COD checkout (KBZPay/Wave are not claimed as integrated)

## Getting Started

### Prerequisites

- Node.js 18+
- Firebase CLI (`npm install -g firebase-tools`)
- A Firebase project

### Installation

1. Clone the repository
2. Install dependencies:
   ```bash
   npm install
   ```

3. Set up environment variables:
   ```bash
   # For web app
   cp .env.example web/.env
   # Edit web/.env with your Firebase config

   # For admin app
   cp .env.example admin/.env
   # Edit admin/.env with your Firebase config
   ```

4. Set up Firebase:
   ```bash
   cd firebase
   firebase login
   firebase use --add
   ```

### Development

```bash
# Start web app (port 3000)
npm run dev:web

# Start admin app (port 3001)
npm run dev:admin

# Start Firebase emulators
cd firebase
firebase emulators:start
```

### Build

```bash
# Build web app
npm run build:web

# Build admin app
npm run build:admin

# Build all
npm run build:all
```

### Deploy

The production Laravel application is deployed to Hostinger. Push to `main` to run tests, build Composer dependencies and frontend assets in GitHub Actions, and deploy the release. Uploaded media is kept in Hostinger's external persistent storage directory and is not replaced by normal Git pushes.

See [HOSTINGER_DEPLOYMENT.md](HOSTINGER_DEPLOYMENT.md) for the one-time Hostinger setup and required GitHub Secrets.

```bash
git add .
git commit -m "describe the change"
git push origin main
```

Cloudflare Workers deployment has been removed from this repository.

## Features

### Marketplace (Buyer)
- Browse products by category
- Search with filters
- Product details and shop profiles
- Add to favorites
- COD checkout
- Order tracking
- P2P chat with sellers
- Reviews and ratings

### Business Mode (Seller)
- Dashboard with analytics
- Point of Sale (POS) system
- Product and inventory management
- Sales and profit tracking
- Expense management
- Customer management
- Receipt printing (Bluetooth on Android)

### Admin Panel
- Open the production Admin panel from the Hostinger deployment domain.
- The account must have the admin role and active status in the Laravel user record; a normal User or Seller account is intentionally rejected.
- Platform analytics dashboard
- User management
- Shop verification approvals
- Product moderation
- Order monitoring
- Report handling
- Banner management

## Security

- Laravel authorization (policies/gates) enforces data access control; security CI workflow green (2026-12-30)
- Server-side validation for critical operations
- Role-based access control (user/admin)
- Protected routes on both web apps
- Automated backups are not yet active: backup-workflow secrets are missing, so no backup claim is made until a verified run exists

## License

All Rights Reserved - Hein Ko Ko Aung (2026)
Prerequisites: PHP/Composer for `backend/`, Node.js 18+ for frontend assets, Flutter SDK for `flutter_app/`. Copy `.env.example`, configure the database, run migrations/seeders locally, then `php artisan serve` (backend) and the Vite dev server for assets. Production secrets live in GitHub/Hostinger configuration — never commit them. See HOSTINGER_DEPLOYMENT.md for the one-time setup and required GitHub Secrets (including the still-missing backup-workflow secrets).
