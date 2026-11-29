# Pixelforge Studio

A production-grade **Laravel 12 + Vue 3 + Inertia.js v2 + Tailwind CSS** AI image generation workbench built for the PromptEdit Senior Product Engineer assessment.

---

## Table of Contents

1. [Overview](#overview)
2. [Architecture & Design Principles](#architecture--design-principles)
3. [Database Schema & Invariants](#database-schema--invariants)
4. [Money Precision & Pricing Engine](#money-precision--pricing-engine)
5. [Generation Lifecycle, Retries & Webhook Guarantees](#generation-lifecycle-retries--webhook-guarantees)
6. [Use Cases](#use-cases)
7. [HTTP Routes & Endpoints](#http-routes--endpoints)
8. [Local Setup & Webhook Tunneling](#local-setup--webhook-tunneling)
9. [Production Deployment (Laravel Cloud)](#production-deployment-laravel-cloud)
10. [Testing & Quality Checks](#testing--quality-checks)

---

## Overview

Pixelforge Studio wraps the asynchronous [Pixelforge API](https://pixelforge.promptedit.dev/docs) with:
- **Upfront token-based price estimation** (provider cost + 25% studio markup) before a user submits.
- **Exact nanodollar accounting** ($1\text{ USD} = 10^9\text{ nanodollars}$) with zero floating-point drift.
- **Atomic worst-case credit holds** and an immutable financial ledger (`credit_transactions`).
- **Idempotent, out-of-order-safe webhook ingestion** and fallback polling.
- **Operator P&L reporting** grouped by UTC completion day and reconciled 1:1 against `GET /v1/usage`.

---

## Architecture & Design Principles

The codebase follows **SOLID** separation of concerns with thin HTTP controllers, dedicated domain services, and shared UI composables:

| Layer | Responsibility | Key Files |
| --- | --- | --- |
| **Contracts** | Dependency inversion for AI image providers | `app/Contracts/ImageProviderInterface.php` |
| **Provider Client** | HTTP communication, `Idempotency-Key`, structured error & `Retry-After` parsing | `app/Services/Pixelforge/PixelforgeClient.php`, `app/Exceptions/PixelforgeApiException.php` |
| **Pricing Engine** | Live `/v1/pricing` caching, Unicode token counting, min/expected/max estimation, +25% markup | `app/Services/Pixelforge/PricingService.php`, `app/Support/Money.php` |
| **Wallet & Ledger** | Pessimistic row locking (`lockForUpdate`), worst-case holds, single-charge settlement | `app/Services/WalletService.php`, `app/Exceptions/InsufficientCreditsException.php` |
| **Submission & Sync** | Pre-request DB record creation, `429`/`503` backoff & queued retries, monotonic state transitions | `app/Services/GenerationSubmissionService.php`, `app/Services/GenerationSyncService.php`, `app/Jobs/RetryGenerationSubmissionJob.php` |
| **Webhooks** | Raw-body HMAC-SHA256 verification, replay window guard, `event_id` deduplication | `app/Http/Controllers/PixelforgeWebhookController.php`, `app/Services/Pixelforge/WebhookSignatureVerifier.php` |
| **Operator Reporting** | UTC completion-day aggregation, per-user P&L, live `/v1/usage` diffing | `app/Services/AdminReportService.php`, `app/Http/Controllers/AdminReportController.php` |
| **Presentation** | Unified generation serialization across Inertia & JSON polling | `app/Support/GenerationPresenter.php` |
| **Frontend (Vue 3 + TS)** | Shared real-time estimator, shared polling composable, reusable cards & badges | `resources/js/composables/usePricingEstimator.ts`, `resources/js/composables/useGenerationPolling.ts`, `resources/js/components/GenerationCard.vue`, `resources/js/components/StatusBadge.vue` |

### End-to-End Request & Settlement Flow

```mermaid
sequenceDiagram
    autonumber
    actor User
    participant Studio as StudioController
    participant Wallet as WalletService
    participant Sub as GenerationSubmissionService
    participant PF as Pixelforge API
    participant WH as PixelforgeWebhookController
    participant Sync as GenerationSyncService

    User->>Studio: POST /generations (prompt, size, quality, refs)
    Studio->>Wallet: lockForUpdate + reserve max_user_cost_nanodollars
    Studio->>Sub: Create local Generation (uuid, idempotency_key)
    Sub->>PF: POST /v1/generations (Idempotency-Key + metadata.app_generation_id)
    alt 202 Accepted
        PF-->>Sub: Generation object (id: gen_..., status: queued)
        Sub->>Sync: Store pixelforge_id & rates_snapshot
    else 429 / 503 Retryable
        PF-->>Sub: Retry-After header
        Sub->>Sub: Dispatch RetryGenerationSubmissionJob with same Idempotency-Key
    else 400 / 422 Client Rejection
        Sub->>Sync: Mark failed ($0.00) & release hold
    end
    PF->>WH: POST /webhooks/pixelforge (generation.succeeded / failed)
    WH->>WH: Verify HMAC-SHA256 raw body + insertOrIgnore(event_id)
    WH->>Sync: Apply payload monotonically
    Sync->>Wallet: Release hold & debit exact actual_user_cost_nanodollars once
```

---

## Database Schema & Invariants

### 1. `users` (extended in `2026_11_29_000001_add_wallet_and_role_to_users_table`)
- `is_admin` (`boolean`): grants access to `/admin/report` via `EnsureUserIsAdmin`.
- `balance_nanodollars` (`unsignedBigInteger`): settled wallet balance; always equals $\sum \text{credit\_transactions.amount\_nanodollars}$.
- `reserved_nanodollars` (`unsignedBigInteger`): total held across active (`submitting`, `queued`, `processing`) generations.
- **Available Spendable Credits**: `max(0, balance_nanodollars - reserved_nanodollars)`.

### 2. `generations` (`2026_11_29_000002_create_generations_table`)
- `uuid` (`unique`): generated *before* calling Pixelforge and sent as `metadata.app_generation_id`.
- `pixelforge_id` (`nullable unique`): `gen_...` assigned by Pixelforge.
- `idempotency_key` (`unique`): `pf_{uuid}`, fixed across initial request and all retries.
- `rates_snapshot` (`json`): rates active when the generation was created.
- Cost columns (all in nanodollars): `estimated_provider_cost_nanodollars`, `estimated_user_cost_nanodollars`, `min_user_cost_nanodollars`, `max_user_cost_nanodollars`, `reserved_user_cost_nanodollars`, `actual_provider_cost_nanodollars`, `actual_user_cost_nanodollars`, `profit_nanodollars`.
- `provider_completed_at` (`timestamp`, indexed): UTC completion timestamp used by `AdminReportService` to match `GET /v1/usage` day-for-day.

### 3. `credit_transactions` (`2026_11_29_000003_create_credit_transactions_table`)
- Immutable ledger (`UPDATED_AT = null`).
- `type`: `top_up`, `generation_charge`, or `admin_adjustment`.
- `idempotency_key` (`nullable unique`, e.g., `gen_charge:{generation_id}`): database-level guarantee that a generation can never be billed twice.

### 4. `pixelforge_webhook_events` (`2026_11_29_000004_create_pixelforge_webhook_events_table`)
- `event_id` (`unique`): `evt_...` inserted atomically via `insertOrIgnore`. Duplicate deliveries return `0` affected rows and short-circuit immediately.

---

## Money Precision & Pricing Engine

Pixelforge prices tokens per 1M tokens (`$5.00` text input, `$10.00` image input, `$40.00` output, `$12.50` reasoning) and returns unrounded 9-decimal USD strings.

- **Unit**: `1 USD = 1,000,000,000 nanodollars` (`Money::NANODOLLARS_PER_DOLLAR`).
- **Rate Conversion**: Since $1.00 per 1M tokens equals $0.000001 per token (`1,000` nanodollars), `Money::ratePer1MToNanodollarsPerToken()` converts `"12.50"` to `12,500` nanodollars/token using pure integer math.
- **25% Markup**: `Money::applyMarkup($providerNanodollars, 25)` computes `intdiv($providerNanodollars * 125 + 50, 100)`.
- **Unicode Counting**: Prompt text tokens are estimated from **Unicode characters** (`mb_strlen($prompt, 'UTF-8')` in PHP and `[...prompt.trim()].length` in TypeScript), matching Pixelforge's character counting rule rather than UTF-8 byte length.
- **Upfront Estimation Range**:
  - Text tokens: $\text{ceil}(\text{chars} / 4)$ with $\pm 15\%$ variance (`min` / `max`).
  - Image tokens: exact `765 * reference_images.length`.
  - Output tokens: exact lookup by `(quality, size)`.
  - Reasoning tokens: quality-specific `[min, max]` range (`0–500` low, `200–2000` medium, `1000–8000` high).

---

## Generation Lifecycle, Retries & Webhook Guarantees

1. **Duplicate Webhooks (`[duplicate]`)**:
   - `PixelforgeWebhookController` inserts `(event_id, ...)` using `DB::table('pixelforge_webhook_events')->insertOrIgnore(...)`. If `0` rows are inserted, it immediately returns `204 No Content`.
2. **Out-of-Order Events**:
   - `GenerationStatus` assigns monotonic ranks: `Submitting (0) -> Queued (1) -> Processing (2) -> Succeeded (3) | Failed (3)`.
   - `GenerationStatus::canTransitionTo()` rejects any backward transition or modification once a generation reaches a terminal state (`succeeded` or `failed`).
3. **Webhook Arriving Before `POST /v1/generations` Returns**:
   - Because the local `generations` row is created *before* the HTTP call and `uuid` is passed in `metadata.app_generation_id`, `GenerationSyncService::applyProviderPayload()` locates the row by `pixelforge_id` **or** `metadata.app_generation_id`, populates `pixelforge_id`, and settles it immediately. When `POST` later returns `queued`, the monotonic guard ignores the stale `queued` status.
4. **Overloads & Concurrency/Rate Limits (`429` / `503`)**:
   - On `503 overloaded`, `429 rate_limit_exceeded`, or `429 concurrency_limit_exceeded`, `GenerationSubmissionService` backs off using `max(Retry-After, 2^(attempt-1))` and dispatches `RetryGenerationSubmissionJob` (when an async queue driver is active) reusing the exact same `Idempotency-Key`. If retries are exhausted, the generation is marked `failed` and the credit hold is released.
5. **Fallback Polling**:
   - While any displayed generation is non-terminal, `useGenerationPolling` polls `GET /generations/status` every 3 seconds, and `GenerationSubmissionService::syncFromProviderIfStale()` syncs up to 5 active records per poll with a per-generation cache cooldown (`PIXELFORGE_POLL_COOLDOWN_SECONDS=3`) to respect Pixelforge's 60 req/min account limit.

---

## Use Cases

### Use Case 1: Authenticated Creator Generates an Image with Live Cost Transparency
1. User signs in and opens `/studio`.
2. As the user types a prompt, selects `1536x1024` + `high` quality, and attaches up to 4 reference image URLs, `usePricingEstimator` calculates and displays the expected price, min–max range, token breakdown, and worst-case hold in real time.
3. On submit (`POST /generations`), `WalletService` reserves `max_user_cost_nanodollars`, submits to Pixelforge, and `Studio.vue` polls `/generations/status` while webhooks process in the background.
4. Once `succeeded`, the image renders in the card, the hold is released, only the exact final user cost (`provider_cost * 1.25`) is debited from `balance_nanodollars`, and the card shows **Estimated vs. Actual Charged** side by side.

### Use Case 2: Insufficient Credits Block & Simulated Top-Up
1. A newly registered user starts with `$0.00` (or exhausts their balance).
2. The Studio UI compares `wallet.available_nanodollars` against `estimate.userMaxNano`, disables **Generate Image**, and shows an inline **"Buy $10 credits"** quick button alongside a link to `/credits`.
3. Even if a request bypasses the UI, `StudioController::store()` catches `InsufficientCreditsException` inside the `lockForUpdate()` transaction, rejects the request cleanly with a validation error, and never calls Pixelforge.
4. Clicking a preset (`$5`, `$10`, `$25`, `$50`) or submitting a custom amount on `/credits` appends a `top_up` row in `credit_transactions` and unlocks generation immediately.

### Use Case 3: Handling `[overloaded]` (`503`), `429` Concurrency Limits & `[slow]` (`60–90s`)
1. Submitting a prompt containing `[overloaded]` or firing >3 concurrent generations triggers `503 overloaded` or `429 concurrency_limit_exceeded`.
2. `GenerationSubmissionService` preserves the local record and credit hold, respects `Retry-After`, and retries with the **identical `Idempotency-Key`** (`RetryGenerationSubmissionJob`), preventing duplicate provider jobs or double charges.
3. For `[slow]` prompts (`60–90s`), the UI continues showing live `queued` → `processing` status until the webhook (or throttled poll) finalizes the generation.

### Use Case 4: Policy Rejection (`[blocked]`) & Processing Failure (`[fail]`)
1. A prompt with `[blocked]` fails synchronously with `400 content_policy_violation`; a prompt with `[fail]` is accepted (`202`) and later receives `generation.failed`.
2. In both cases, `GenerationSyncService` sets `actual_provider_cost_nanodollars = 0`, `actual_user_cost_nanodollars = 0`, `profit_nanodollars = 0`, releases the entire `reserved_nanodollars` hold, records **no** charge transaction, and displays `$0.00 (Free)` with the error reason in the UI.

### Use Case 5: Duplicate (`[duplicate]`) & Out-of-Order Webhooks
1. Pixelforge delivers `generation.succeeded` twice (`evt_123` with `Pixelforge-Delivery-Attempt: 1` and `2`), or delivers a retried `generation.processing` after `generation.succeeded`.
2. `PixelforgeWebhookController` verifies the HMAC signature on raw bytes, ignores the duplicate `evt_123` via the `event_id` unique constraint, and `GenerationSyncService` refuses to downgrade `succeeded` back to `processing`. The user is charged **exactly once**.

### Use Case 6: Operator Profit Report & `/v1/usage` Reconciliation
1. An operator (`is_admin = true`) opens `/admin/report` and selects a UTC date range (up to 92 days).
2. `AdminReportService` aggregates all `succeeded` generations by **UTC `provider_completed_at` date** (matching Pixelforge's billing day boundary) and by user.
3. It calls `GET /v1/usage?start_date=...&end_date=...` and displays a live reconciliation status showing whether local `provider_cost_usd` and generation count match Pixelforge's ledger with `$0.000000000` variance.

---

## HTTP Routes & Endpoints

| Method & Path | Middleware | Purpose |
| --- | --- | --- |
| `GET /` | Public | Landing page (redirects authenticated users to `/studio`) |
| `GET /studio` | `auth, verified` | Main image generation workbench & live pricing estimator |
| `POST /generations` | `auth, verified` | Reserve worst-case hold, create local record, submit to Pixelforge |
| `GET /generations/status` | `auth, verified` | JSON live status & wallet sync for active user generations |
| `GET /history` | `auth, verified` | Paginated, filterable generation history (`all`, `queued`, `processing`, `succeeded`, `failed`) |
| `GET /credits` | `auth, verified` | Wallet summary & immutable transaction ledger |
| `POST /credits` | `auth, verified` | Simulated credit purchase (`$1.00` – `$1,000.00`) |
| `GET /admin/report` | `auth, verified, admin` | Operator revenue/cost/profit report + live `/v1/usage` reconciliation |
| `POST /webhooks/pixelforge` | Stateless (no CSRF) | Verified Pixelforge webhook receiver (`204 No Content`) |

---

## Local Setup & Webhook Tunneling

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

## Production Deployment (Hostinger Shared Hosting / CI-CD / Laravel Cloud)

### Option A: Hostinger Shared Hosting + GitHub Actions CI/CD (`.github/workflows/deploy.yml`)
1. `composer.json` locks `config.platform.php` to `8.2.28`, ensuring `composer.lock` installs cleanly across **PHP 8.2, 8.3, 8.4, and 8.5** on shared hosting build containers.
2. On every push to `main`, [`.github/workflows/deploy.yml`](.github/workflows/deploy.yml) runs:
   - PHP 8.2 `composer install`, `npm ci`, Pint style check, ESLint, `npm run build`, and full PHPUnit suite.
   - Automated deployment to Hostinger when you configure any of these repository secrets in **GitHub → Settings → Secrets and variables → Actions**:
     - **SSH (`rsync`, recommended if SSH is enabled on Hostinger)**: `HOSTINGER_SSH_HOST`, `HOSTINGER_SSH_PORT` (default `65002`), `HOSTINGER_SSH_USER`, `HOSTINGER_SSH_PRIVATE_KEY`, `HOSTINGER_DEPLOY_PATH` — uploads code + `vendor/` + built `public/build/`, then runs `migrate --force`, `db:seed --force`, and `optimize`.
     - **FTP**: `HOSTINGER_FTP_SERVER`, `HOSTINGER_FTP_USERNAME`, `HOSTINGER_FTP_PASSWORD`, `HOSTINGER_FTP_DIR` — uploads code + `vendor/` + built `public/build/`.
     - **Hostinger Git Auto-Deploy Webhook**: `HOSTINGER_WEBHOOK_URL` — triggers Hostinger's Git pull after CI passes.
3. Configure your Hostinger MySQL credentials & Pixelforge **Production** API key in `.env` on Hostinger (`QUEUE_CONNECTION=database`, `APP_URL=https://<your-domain>`).
4. Add a 1-minute Hostinger Cron Job to drain queued `429`/`503` retry jobs via `routes/console.php`:
   ```bash
   * * * * * /usr/bin/php /path/to/your/app/artisan schedule:run >> /dev/null 2>&1
   ```
5. Set the production Pixelforge key's webhook URL to `https://<your-domain>/webhooks/pixelforge` and verify delivery with Pixelforge's **"Send test event"** (`ping`) button.

### Option B: Laravel Cloud
1. Create a **separate** Pixelforge API key for production so local and deployed usage reports stay isolated.
2. Set production environment variables (`APP_URL`, `PIXELFORGE_API_KEY`, `PIXELFORGE_WEBHOOK_SECRET`, `PIXELFORGE_MARKUP_PERCENT=25`, `QUEUE_CONNECTION=database`).
3. Run `php artisan migrate --force` and optionally `php artisan db:seed --force`.

---

## Testing & Quality Checks

```bash
php artisan test
./vendor/bin/pint --test
npm run lint
npm run build
```

Test suites in `tests/`:
- `tests/Unit/MoneyAndPricingTest.php` — Nanodollar arithmetic, docs worked example (`$0.373875000`), Unicode character counting, 25% markup, HMAC signature & replay-window verification.
- `tests/Feature/GenerationLifecycleTest.php` — Credit blocking & top-up, `503` retries with fixed `Idempotency-Key`, `429` async retry job dispatch, `400` content policy refund, status polling settlement.
- `tests/Feature/PixelforgeWebhookTest.php` — `400` invalid signature rejection, duplicate `event_id` deduplication, out-of-order `processing` after `succeeded`, `generation.failed` `$0.00` settlement, pre-response webhook correlation via `metadata.app_generation_id`.
- `tests/Feature/AdminReportTest.php` — `403` non-admin guard, UTC `provider_completed_at` boundary grouping, exact 9-decimal reconciliation against mocked `GET /v1/usage`.
