# Pixelforge Studio

A production-grade **Laravel 12 + Vue 3 + Inertia.js + Tailwind CSS** image-generation workbench built for the PromptEdit Senior Product Engineer assessment.

## Implemented Features

### Core Requirements
- **Image Generation Studio (`/studio`)**: Prompt composer (up to 4,000 Unicode chars), size (`1024x1024`, `1536x1024`, `1024x1536`), quality (`low`, `medium`, `high`), and up to 4 optional `http(s)` reference image URLs.
- **Live Upfront Pricing Estimator**: Reads live token rates & rules from `GET /v1/pricing` (cached, with fallback schema) and shows exact min/expected/max user cost (**Pixelforge cost + 25% markup**) before submission.
- **Exact Money Precision (`App\Support\Money`)**: Uses 64-bit integer **nanodollars** (`1 USD = 1,000,000,000` nanodollars) with zero floating-point drift, preserving 9-decimal precision matching `GET /v1/usage`.
- **History & Live Updates (`/history`)**: Filterable, searchable generation history displaying `queued`, `processing`, `succeeded`, and `failed` states, upfront estimated vs. actual billed cost, token breakdown, and graceful handling of expired image URLs.
- **Resilient Webhooks (`/webhooks/pixelforge`)**:
  - Registered outside the `web` middleware group (no CSRF/session overhead).
  - Verifies `Pixelforge-Signature` HMAC-SHA256 over `"{$timestamp}.{$rawBody}"` with constant-time `hash_equals` and a 300-second replay window.
  - Atomic deduplication via `pixelforge_webhook_events.event_id` unique constraint (`insertOrIgnore`).
  - Monotonic status state machine (`submitting -> queued -> processing -> succeeded | failed`) so out-of-order events never revert terminal states.
  - Correlation via both `pixelforge_id` and `metadata.app_generation_id` UUID so webhooks arriving before `POST /v1/generations` returns still match and settle accurately.
- **Error, Overload, & Rate-Limit Handling**:
  - Sends fixed `Idempotency-Key` per generation on every submission & retry.
  - Respects `Retry-After` on `429` (`rate_limit_exceeded`, `concurrency_limit_exceeded`) and `503` (`overloaded`) with exponential backoff / queued `RetryGenerationSubmissionJob`.
  - Immediately settles `$0.00` and releases credit holds on `400 content_policy_violation` or `generation.failed`.

### Stretch Goals (Both Implemented)
1. **Credit Balances & Immutable Ledger (`/credits`)**:
   - Tracks `balance_nanodollars` and `reserved_nanodollars` (`available = balance - reserved`).
   - Reserves worst-case user cost (`max_user_cost_nanodollars`) inside a `lockForUpdate()` transaction before calling Pixelforge, preventing overdrafts under concurrent requests.
   - Settles exact actual user cost on `succeeded` (with unique `credit_transactions.idempotency_key`) and releases 100% of the hold on `failed`.
   - Includes simulated **"Buy credits"** presets (`$5`, `$10`, `$25`, `$50`) and custom USD top-ups.
2. **Operator Report & Reconciliation (`/admin/report`)**:
   - Admin-gated report showing user spend, Pixelforge provider cost, and profit (`+25%`) grouped by **UTC completion date** (`provider_completed_at`) and by **user**.
   - Live side-by-side reconciliation against `GET /v1/usage` showing exact 9-decimal diff (`$0.000000000`).

---

## Local Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run build
```

Configure Pixelforge credentials in `.env`:
```env
PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
PIXELFORGE_API_KEY=your_local_api_key
PIXELFORGE_WEBHOOK_SECRET=whsec_your_local_webhook_secret
PIXELFORGE_MARKUP_PERCENT=25
```

Start the dev server, queue worker, logs, and Vite:
```bash
composer dev
```

Expose your local app for Pixelforge webhooks using a tunnel (e.g. Cloudflare Tunnel or ngrok):
```bash
cloudflared tunnel --url http://127.0.0.1:8000
```
Set the webhook URL on your local Pixelforge API key to `https://<your-tunnel-domain>/webhooks/pixelforge`.

### Seeded Accounts
- **Creator Account**: `demo@pixelforge-studio.test` / `password` (`$10.00` initial credits)
- **Operator Admin**: `admin@pixelforge-studio.test` / `password` (`$25.00` initial credits, access to `/admin/report`)

---

## Deployment (Laravel Cloud / Production)
1. Create a **separate** Pixelforge API key for production.
2. Set environment variables:
   - `APP_URL=https://your-deployed-url`
   - `PIXELFORGE_API_KEY=...`
   - `PIXELFORGE_WEBHOOK_SECRET=...`
   - `QUEUE_CONNECTION=database` (ensure a queue worker is enabled so `RetryGenerationSubmissionJob` runs asynchronously on `429`/`503`).
3. Run `php artisan migrate --force` and optionally `php artisan db:seed --force`.
4. Set your production Pixelforge key's webhook URL to `https://your-deployed-url/webhooks/pixelforge`.

---

## Running Tests

```bash
php artisan test
```
Includes unit and feature coverage for nanodollar precision, Pixelforge docs worked cost example, Unicode character counting, HMAC signature & replay verification, duplicate/out-of-order/early webhooks, `503`/`429` retries with fixed `Idempotency-Key`, credit holds & blocking, and UTC completion-day `/v1/usage` reconciliation.
