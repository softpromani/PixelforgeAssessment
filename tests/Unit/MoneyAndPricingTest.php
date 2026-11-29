<?php

namespace Tests\Unit;

use App\Contracts\ImageProviderInterface;
use App\Services\Pixelforge\PricingService;
use App\Services\Pixelforge\WebhookSignatureVerifier;
use App\Support\Money;
use InvalidArgumentException;
use Tests\TestCase;

class MoneyAndPricingTest extends TestCase
{
    public function test_exact_nanodollar_conversions_avoid_float_drift(): void
    {
        $this->assertSame(169_080_000, Money::usdToNanodollars('0.169080000'));
        $this->assertSame('0.169080000', Money::toExactUsd(169_080_000));
        $this->assertSame(5_000, Money::ratePer1MToNanodollarsPerToken('5.00'));
        $this->assertSame(12_500, Money::ratePer1MToNanodollarsPerToken('12.50'));
        $this->assertSame(46_125_000, Money::applyMarkup(36_900_000, 25));
    }

    public function test_pricing_estimate_matches_pixelforge_docs_worked_example(): void
    {
        $provider = $this->createMock(ImageProviderInterface::class);
        $provider->method('getPricing')->willReturn(config('pixelforge.fallback_pricing'));

        $pricingService = new PricingService($provider);

        // Docs worked example: 400-char prompt, high quality, 1536x1024, 2 reference images
        $prompt = str_repeat('a', 400);
        $estimate = $pricingService->estimate($prompt, '1536x1024', 'high', 2);

        $this->assertSame(400, $estimate['tokens']['characters']);
        $this->assertSame(115, $estimate['tokens']['input_text_max']);
        $this->assertSame(1530, $estimate['tokens']['input_image']);
        $this->assertSame(6450, $estimate['tokens']['output']);
        $this->assertSame(8000, $estimate['tokens']['reasoning_max']);

        // Maximum total in docs: 0.373875000 ($0.373875)
        $this->assertSame('0.373875000', Money::toExactUsd($estimate['provider_nanodollars']['max']));
        // With 25% markup: 373,875,000 * 1.25 = 467,343,750
        $this->assertSame(467_343_750, $estimate['user_nanodollars']['max']);
    }

    public function test_unicode_characters_are_counted_instead_of_utf8_bytes(): void
    {
        $provider = $this->createMock(ImageProviderInterface::class);
        $provider->method('getPricing')->willReturn(config('pixelforge.fallback_pricing'));
        $pricingService = new PricingService($provider);

        // 4 multi-byte emojis = 4 Unicode characters = 1 estimated token (not 16 bytes -> 4 tokens)
        $estimate = $pricingService->estimate('🎨🚀🌟✨', '1024x1024', 'low', 0);

        $this->assertSame(4, $estimate['tokens']['characters']);
        $this->assertSame(1, $estimate['tokens']['input_text_estimated']);
    }

    public function test_actual_cost_calculation_uses_exact_rates_and_25_percent_markup(): void
    {
        $provider = $this->createMock(ImageProviderInterface::class);
        $pricingService = new PricingService($provider);

        $usage = [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
        ];
        $rates = [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ];

        $costs = $pricingService->calculateActualCosts($usage, $rates);

        // 12*5000 + 765*10000 + 6450*40000 + 3184*12500 = 60,000 + 7,650,000 + 258,000,000 + 39,800,000 = 305,510,000
        $this->assertSame(305_510_000, $costs['provider_nanodollars']);
        $this->assertSame(381_887_500, $costs['user_nanodollars']);
        $this->assertSame(76_377_500, $costs['profit_nanodollars']);
    }

    public function test_webhook_signature_verifier_validates_hmac_and_replay_window(): void
    {
        config(['pixelforge.webhook_secret' => 'whsec_test_secret']);
        $verifier = new WebhookSignatureVerifier;

        $payload = '{"id":"evt_123","type":"ping"}';
        $now = 1762265009;
        $sig = hash_hmac('sha256', "{$now}.{$payload}", 'whsec_test_secret');

        $verifier->verify($payload, "t={$now},v1={$sig}", $now + 10);

        $this->expectException(InvalidArgumentException::class);
        $verifier->verify($payload, "t={$now},v1=deadbeef", $now + 10);
    }

    public function test_webhook_signature_verifier_rejects_expired_timestamps(): void
    {
        config(['pixelforge.webhook_secret' => 'whsec_test_secret', 'pixelforge.webhook_tolerance_seconds' => 300]);
        $verifier = new WebhookSignatureVerifier;

        $payload = '{"id":"evt_123","type":"ping"}';
        $timestamp = 1762265009;
        $sig = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test_secret');

        $this->expectException(InvalidArgumentException::class);
        $verifier->verify($payload, "t={$timestamp},v1={$sig}", $timestamp + 301);
    }
}
