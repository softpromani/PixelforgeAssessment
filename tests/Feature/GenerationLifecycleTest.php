<?php

namespace Tests\Feature;

use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Jobs\RetryGenerationSubmissionJob;
use App\Models\Generation;
use App\Models\User;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GenerationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pixelforge.base_url' => 'https://pixelforge.test/v1',
            'pixelforge.api_key' => 'pf_test_key',
            'pixelforge.webhook_secret' => 'whsec_test_secret',
        ]);
    }

    public function test_user_can_buy_credits_and_is_blocked_when_balance_is_insufficient(): void
    {
        $user = User::factory()->create();

        Http::fake([
            'https://pixelforge.test/v1/pricing' => Http::response(config('pixelforge.fallback_pricing'), 200),
        ]);

        // With $0.00 balance, generation must be blocked before calling POST /generations
        $response = $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => 'A sunset over alpine lakes',
            'size' => '1024x1024',
            'quality' => 'medium',
        ]);

        $response->assertSessionHasErrors('credits');
        $this->assertDatabaseCount('generations', 0);

        // Buy $5.00 in credits
        $this->actingAs($user)
            ->post(route('credits.store'), ['amount_usd' => 5])
            ->assertRedirect();

        $user->refresh();
        $this->assertSame(Money::usdToNanodollars('5.00'), $user->balance_nanodollars);
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $user->id,
            'type' => CreditTransactionType::TopUp->value,
            'amount_nanodollars' => Money::usdToNanodollars('5.00'),
        ]);
    }

    public function test_creating_generation_reserves_max_cost_and_retries_503_with_same_idempotency_key(): void
    {
        $user = User::factory()->create();
        app(WalletService::class)->credit(
            $user,
            Money::usdToNanodollars('10.00'),
            CreditTransactionType::TopUp,
            'Test seed',
        );

        $capturedKeys = [];

        Http::fake([
            'https://pixelforge.test/v1/pricing' => Http::response(config('pixelforge.fallback_pricing'), 200),
            'https://pixelforge.test/v1/generations' => Http::sequence()
                ->push([
                    'error' => [
                        'type' => 'api_error',
                        'code' => 'overloaded',
                        'message' => 'Temporarily overloaded.',
                    ],
                ], 503, ['Retry-After' => '1'])
                ->push([
                    'id' => 'gen_01TESTSUBMIT01',
                    'object' => 'generation',
                    'status' => 'queued',
                    'prompt' => 'A cyberpunk greenhouse',
                    'size' => '1024x1024',
                    'quality' => 'low',
                    'reference_images' => [],
                    'metadata' => ['user_id' => (string) $user->id],
                    'image_url' => null,
                    'image_url_expires_at' => null,
                    'usage' => null,
                    'rates' => config('pixelforge.fallback_pricing.rates'),
                    'error' => null,
                    'created_at' => '2026-11-29T10:00:00Z',
                    'started_at' => null,
                    'completed_at' => null,
                ], 202),
        ]);

        $this->actingAs($user)
            ->post(route('generations.store'), [
                'prompt' => 'A cyberpunk greenhouse',
                'size' => '1024x1024',
                'quality' => 'low',
            ])
            ->assertRedirect();

        $requests = Http::recorded(fn ($req) => str_ends_with($req->url(), '/generations'));
        $this->assertCount(2, $requests);
        foreach ($requests as [$request, $response]) {
            $capturedKeys[] = $request->header('Idempotency-Key')[0] ?? null;
        }
        $this->assertNotNull($capturedKeys[0]);
        $this->assertSame($capturedKeys[0], $capturedKeys[1]);

        $generation = Generation::query()->firstOrFail();
        $this->assertSame('gen_01TESTSUBMIT01', $generation->pixelforge_id);
        $this->assertSame(GenerationStatus::Queued, $generation->status);

        $user->refresh();
        $this->assertSame($generation->max_user_cost_nanodollars, $user->reserved_nanodollars);
        $this->assertSame(Money::usdToNanodollars('10.00'), $user->balance_nanodollars);
    }

    public function test_content_policy_rejection_releases_hold_and_charges_nothing(): void
    {
        $user = User::factory()->create();
        app(WalletService::class)->credit(
            $user,
            Money::usdToNanodollars('10.00'),
            CreditTransactionType::TopUp,
            'Test seed',
        );

        Http::fake([
            'https://pixelforge.test/v1/pricing' => Http::response(config('pixelforge.fallback_pricing'), 200),
            'https://pixelforge.test/v1/generations' => Http::response([
                'error' => [
                    'type' => 'invalid_request_error',
                    'code' => 'content_policy_violation',
                    'message' => 'The prompt was rejected.',
                ],
            ], 400),
        ]);

        $this->actingAs($user)
            ->post(route('generations.store'), [
                'prompt' => 'Test [blocked] prompt',
                'size' => '1024x1024',
                'quality' => 'low',
            ])
            ->assertSessionHas('error');

        $generation = Generation::query()->firstOrFail();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->actual_user_cost_nanodollars);
        $this->assertSame('content_policy_violation', $generation->error_code);

        $user->refresh();
        $this->assertSame(0, $user->reserved_nanodollars);
        $this->assertSame(Money::usdToNanodollars('10.00'), $user->balance_nanodollars);
    }

    public function test_status_polling_syncs_active_generation_and_settles_credits(): void
    {
        $user = User::factory()->create();
        app(WalletService::class)->credit(
            $user,
            Money::usdToNanodollars('10.00'),
            CreditTransactionType::TopUp,
            'Test seed',
        );

        Http::fake([
            'https://pixelforge.test/v1/pricing' => Http::response(config('pixelforge.fallback_pricing'), 200),
            'https://pixelforge.test/v1/generations' => Http::response([
                'id' => 'gen_01POLL001',
                'object' => 'generation',
                'status' => 'queued',
                'rates' => config('pixelforge.fallback_pricing.rates'),
                'created_at' => '2026-11-29T10:00:00Z',
            ], 202),
            'https://pixelforge.test/v1/generations/gen_01POLL001' => Http::response([
                'id' => 'gen_01POLL001',
                'object' => 'generation',
                'status' => 'succeeded',
                'image_url' => 'https://pixelforge.test/images/gen_01POLL001.png',
                'image_url_expires_at' => '2026-11-30T10:00:20Z',
                'usage' => [
                    'input_text_tokens' => 4,
                    'input_image_tokens' => 0,
                    'output_tokens' => 280,
                    'reasoning_tokens' => 100,
                    'total_tokens' => 384,
                ],
                'rates' => config('pixelforge.fallback_pricing.rates'),
                'created_at' => '2026-11-29T10:00:00Z',
                'started_at' => '2026-11-29T10:00:04Z',
                'completed_at' => '2026-11-29T10:00:20Z',
            ], 200),
        ]);

        $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => 'Minimalist ceramic vase',
            'size' => '1024x1024',
            'quality' => 'low',
        ]);

        $generation = Generation::query()->firstOrFail();

        $this->actingAs($user)
            ->getJson(route('generations.status', ['ids' => $generation->id]))
            ->assertOk()
            ->assertJsonPath('generations.0.status', 'succeeded');

        $generation->refresh();
        $user->refresh();

        // Provider: 4*5000 + 280*40000 + 100*12500 = 20,000 + 11,200,000 + 1,250,000 = 12,470,000
        // User (+25%): 15,587,500
        $this->assertSame(12_470_000, $generation->actual_provider_cost_nanodollars);
        $this->assertSame(15_587_500, $generation->actual_user_cost_nanodollars);
        $this->assertSame(0, $user->reserved_nanodollars);
        $this->assertSame(Money::usdToNanodollars('10.00') - 15_587_500, $user->balance_nanodollars);
    }

    public function test_429_concurrency_limit_dispatches_retry_job_under_async_queue(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();

        $user = User::factory()->create();
        app(WalletService::class)->credit(
            $user,
            Money::usdToNanodollars('10.00'),
            CreditTransactionType::TopUp,
            'Seed balance',
        );

        Http::fake([
            'https://pixelforge.test/v1/pricing' => Http::response(config('pixelforge.fallback_pricing'), 200),
            'https://pixelforge.test/v1/generations' => Http::response([
                'error' => [
                    'type' => 'rate_limit_error',
                    'code' => 'concurrency_limit_exceeded',
                    'message' => 'Too many generations queued or processing.',
                ],
            ], 429, ['Retry-After' => '5']),
        ]);

        $this->actingAs($user)
            ->post(route('generations.store'), [
                'prompt' => 'Queued during concurrency spike',
                'size' => '1024x1024',
                'quality' => 'low',
            ])
            ->assertRedirect();

        Queue::assertPushed(RetryGenerationSubmissionJob::class);

        $generation = Generation::query()->firstOrFail();
        $this->assertSame(GenerationStatus::Submitting, $generation->status);
        $this->assertSame($generation->max_user_cost_nanodollars, $user->fresh()->reserved_nanodollars);
    }
}
