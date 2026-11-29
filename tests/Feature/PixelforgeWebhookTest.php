<?php

namespace Tests\Feature;

use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\PixelforgeWebhookEvent;
use App\Models\User;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PixelforgeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pixelforge.webhook_secret' => self::SECRET,
            'pixelforge.webhook_tolerance_seconds' => 300,
        ]);
    }

    public function test_invalid_signature_is_rejected_with_400(): void
    {
        $payload = json_encode(['id' => 'evt_bad', 'type' => 'ping']);

        $this->postWebhook($payload, 't='.time().',v1=invalid')
            ->assertStatus(400);

        $this->assertDatabaseCount('pixelforge_webhook_events', 0);
    }

    public function test_duplicate_and_out_of_order_webhooks_never_double_charge_or_regress_status(): void
    {
        [$user, $generation] = $this->createInFlightGeneration('gen_01WEBHOOK01');

        $succeededPayload = json_encode([
            'id' => 'evt_succeeded_1',
            'object' => 'event',
            'type' => 'generation.succeeded',
            'created_at' => '2026-11-29T10:01:00Z',
            'data' => [
                'object' => [
                    'id' => 'gen_01WEBHOOK01',
                    'object' => 'generation',
                    'status' => 'succeeded',
                    'image_url' => 'https://pixelforge.test/images/gen_01WEBHOOK01.png',
                    'image_url_expires_at' => '2026-11-30T10:01:00Z',
                    'usage' => [
                        'input_text_tokens' => 10,
                        'input_image_tokens' => 0,
                        'output_tokens' => 1100,
                        'reasoning_tokens' => 400,
                        'total_tokens' => 1510,
                    ],
                    'rates' => config('pixelforge.fallback_pricing.rates'),
                    'created_at' => '2026-11-29T10:00:00Z',
                    'started_at' => '2026-11-29T10:00:05Z',
                    'completed_at' => '2026-11-29T10:01:00Z',
                ],
            ],
        ]);

        // 1. First delivery succeeds
        $this->postSignedWebhook($succeededPayload)->assertNoContent();

        // 2. Duplicate delivery of exact same evt_succeeded_1 must be ignored
        $this->postSignedWebhook($succeededPayload, 2)->assertNoContent();

        // 3. Out-of-order late generation.processing must NOT revert status from succeeded
        $lateProcessing = json_encode([
            'id' => 'evt_processing_late',
            'object' => 'event',
            'type' => 'generation.processing',
            'created_at' => '2026-11-29T10:00:05Z',
            'data' => [
                'object' => [
                    'id' => 'gen_01WEBHOOK01',
                    'object' => 'generation',
                    'status' => 'processing',
                    'started_at' => '2026-11-29T10:00:05Z',
                ],
            ],
        ]);

        $this->postSignedWebhook($lateProcessing)->assertNoContent();

        $generation->refresh();
        $user->refresh();

        // Provider: 10*5000 + 1100*40000 + 400*12500 = 50,000 + 44,000,000 + 5,000,000 = 49,050,000
        // User (+25%): 61,312,500
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(49_050_000, $generation->actual_provider_cost_nanodollars);
        $this->assertSame(61_312_500, $generation->actual_user_cost_nanodollars);
        $this->assertSame(0, $user->reserved_nanodollars);
        $this->assertSame(Money::usdToNanodollars('10.00') - 61_312_500, $user->balance_nanodollars);

        // Exactly 1 webhook row for evt_succeeded_1 and 1 charge transaction
        $this->assertSame(1, PixelforgeWebhookEvent::where('event_id', 'evt_succeeded_1')->count());
        $this->assertSame(1, $user->creditTransactions()->where('type', CreditTransactionType::GenerationCharge)->count());
    }

    public function test_failed_webhook_releases_hold_and_costs_nothing(): void
    {
        [$user, $generation] = $this->createInFlightGeneration('gen_01FAIL01');

        $failedPayload = json_encode([
            'id' => 'evt_failed_1',
            'object' => 'event',
            'type' => 'generation.failed',
            'created_at' => '2026-11-29T10:01:00Z',
            'data' => [
                'object' => [
                    'id' => 'gen_01FAIL01',
                    'object' => 'generation',
                    'status' => 'failed',
                    'error' => [
                        'code' => 'generation_failed',
                        'message' => 'Could not render image.',
                    ],
                    'completed_at' => '2026-11-29T10:01:00Z',
                ],
            ],
        ]);

        $this->postSignedWebhook($failedPayload)->assertNoContent();

        $generation->refresh();
        $user->refresh();

        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->actual_user_cost_nanodollars);
        $this->assertSame(0, $user->reserved_nanodollars);
        $this->assertSame(Money::usdToNanodollars('10.00'), $user->balance_nanodollars);
        $this->assertSame(0, $user->creditTransactions()->where('type', CreditTransactionType::GenerationCharge)->count());
    }

    public function test_webhook_arriving_before_pixelforge_id_is_saved_matches_by_metadata_uuid(): void
    {
        [$user, $generation] = $this->createInFlightGeneration(null, GenerationStatus::Submitting);

        $earlySucceeded = json_encode([
            'id' => 'evt_early_1',
            'object' => 'event',
            'type' => 'generation.succeeded',
            'created_at' => '2026-11-29T10:01:00Z',
            'data' => [
                'object' => [
                    'id' => 'gen_01RACE99',
                    'object' => 'generation',
                    'status' => 'succeeded',
                    'metadata' => ['app_generation_id' => $generation->uuid],
                    'image_url' => 'https://pixelforge.test/images/gen_01RACE99.png',
                    'image_url_expires_at' => '2026-11-30T10:01:00Z',
                    'usage' => [
                        'input_text_tokens' => 4,
                        'input_image_tokens' => 0,
                        'output_tokens' => 280,
                        'reasoning_tokens' => 0,
                        'total_tokens' => 284,
                    ],
                    'rates' => config('pixelforge.fallback_pricing.rates'),
                    'completed_at' => '2026-11-29T10:01:00Z',
                ],
            ],
        ]);

        $this->postSignedWebhook($earlySucceeded)->assertNoContent();

        $generation->refresh();
        $this->assertSame('gen_01RACE99', $generation->pixelforge_id);
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
    }

    /**
     * @return array{0: User, 1: Generation}
     */
    private function createInFlightGeneration(
        ?string $pixelforgeId,
        GenerationStatus $status = GenerationStatus::Queued,
    ): array {
        $user = User::factory()->create();
        app(WalletService::class)->credit(
            $user,
            Money::usdToNanodollars('10.00'),
            CreditTransactionType::TopUp,
            'Seed balance',
        );

        $reserve = 100_000_000; // $0.10 hold
        $user->update(['reserved_nanodollars' => $reserve]);

        $uuid = (string) Str::uuid();
        $generation = Generation::query()->create([
            'uuid' => $uuid,
            'user_id' => $user->id,
            'pixelforge_id' => $pixelforgeId,
            'idempotency_key' => "pf_{$uuid}",
            'prompt' => 'Test prompt',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'status' => $status,
            'rates_snapshot' => config('pixelforge.fallback_pricing.rates'),
            'estimated_provider_cost_nanodollars' => 50_000_000,
            'estimated_user_cost_nanodollars' => 62_500_000,
            'min_user_cost_nanodollars' => 40_000_000,
            'max_user_cost_nanodollars' => $reserve,
            'reserved_user_cost_nanodollars' => $reserve,
        ]);

        return [$user->fresh(), $generation];
    }

    private function postSignedWebhook(string $rawPayload, int $attempt = 1)
    {
        $ts = time();
        $sig = hash_hmac('sha256', "{$ts}.{$rawPayload}", self::SECRET);

        return $this->postWebhook($rawPayload, "t={$ts},v1={$sig}", $attempt);
    }

    private function postWebhook(string $rawPayload, string $signatureHeader, int $attempt = 1)
    {
        return $this->call(
            'POST',
            '/webhooks/pixelforge',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_PIXELFORGE_SIGNATURE' => $signatureHeader,
                'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => (string) $attempt,
            ],
            $rawPayload,
        );
    }
}
