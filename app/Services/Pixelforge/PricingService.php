<?php

namespace App\Services\Pixelforge;

use App\Contracts\ImageProviderInterface;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Throwable;

class PricingService
{
    private const string CACHE_KEY = 'pixelforge:pricing:v1';

    public function __construct(
        private readonly ImageProviderInterface $provider,
    ) {}

    /**
     * Fetch live pricing from Pixelforge (cached), falling back cleanly if unreachable.
     *
     * @return array<string, mixed>
     */
    public function getPricing(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::CACHE_KEY);
        }

        $ttl = (int) config('pixelforge.pricing_cache_ttl_seconds', 300);

        return Cache::remember(self::CACHE_KEY, $ttl, function (): array {
            try {
                $pricing = $this->provider->getPricing();

                if (isset($pricing['rates'], $pricing['tokens'])) {
                    return $pricing;
                }
            } catch (Throwable) {
                // Fall back to configured baseline schema so UI and estimates stay resilient.
            }

            return config('pixelforge.fallback_pricing');
        });
    }

    /**
     * Estimate min, expected, and max provider + user costs before generation starts.
     *
     * @param  array<string, mixed>|null  $pricing
     * @return array<string, mixed>
     */
    public function estimate(
        string $prompt,
        string $size,
        string $quality,
        int $referenceImageCount,
        ?array $pricing = null,
    ): array {
        $pricing ??= $this->getPricing();
        $rates = $pricing['rates'];
        $tokens = $pricing['tokens'];

        $charsPerToken = max(1, (int) ($tokens['characters_per_text_token'] ?? 4));
        $variance = (float) ($tokens['text_token_variance'] ?? 0.15);
        $perRefImage = (int) ($tokens['per_reference_image'] ?? 765);

        // Pixelforge counts Unicode characters, not bytes.
        $charCount = mb_strlen($prompt, 'UTF-8');
        $estimatedTextTokens = (int) ceil($charCount / $charsPerToken);
        $minTextTokens = (int) floor($estimatedTextTokens * (1 - $variance));
        $maxTextTokens = (int) ceil($estimatedTextTokens * (1 + $variance));

        $imageTokens = max(0, $referenceImageCount) * $perRefImage;
        $outputTokens = (int) ($tokens['output'][$quality][$size] ?? 0);

        $reasoningMin = (int) ($tokens['reasoning'][$quality]['min'] ?? 0);
        $reasoningMax = (int) ($tokens['reasoning'][$quality]['max'] ?? 0);
        $reasoningMid = intdiv($reasoningMin + $reasoningMax, 2);

        $markupPercent = (int) config('pixelforge.markup_percent', 25);

        $minProvider = $this->calculateProviderNanodollars([
            'input_text_tokens' => $minTextTokens,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoningMin,
        ], $rates);

        $expectedProvider = $this->calculateProviderNanodollars([
            'input_text_tokens' => $estimatedTextTokens,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoningMid,
        ], $rates);

        $maxProvider = $this->calculateProviderNanodollars([
            'input_text_tokens' => $maxTextTokens,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoningMax,
        ], $rates);

        $minUser = Money::applyMarkup($minProvider, $markupPercent);
        $expectedUser = Money::applyMarkup($expectedProvider, $markupPercent);
        $maxUser = Money::applyMarkup($maxProvider, $markupPercent);

        return [
            'rates' => $rates,
            'markup_percent' => $markupPercent,
            'tokens' => [
                'characters' => $charCount,
                'input_text_min' => $minTextTokens,
                'input_text_estimated' => $estimatedTextTokens,
                'input_text_max' => $maxTextTokens,
                'input_image' => $imageTokens,
                'output' => $outputTokens,
                'reasoning_min' => $reasoningMin,
                'reasoning_estimated' => $reasoningMid,
                'reasoning_max' => $reasoningMax,
            ],
            'provider_nanodollars' => [
                'min' => $minProvider,
                'estimated' => $expectedProvider,
                'max' => $maxProvider,
            ],
            'user_nanodollars' => [
                'min' => $minUser,
                'estimated' => $expectedUser,
                'max' => $maxUser,
            ],
        ];
    }

    /**
     * Compute exact provider cost, user cost (+25%), and profit from actual usage and creation-time rates.
     *
     * @param  array<string, int|string>  $usage
     * @param  array<string, string>  $rates
     * @return array{provider_nanodollars: int, user_nanodollars: int, profit_nanodollars: int}
     */
    public function calculateActualCosts(array $usage, array $rates): array
    {
        $providerNanodollars = $this->calculateProviderNanodollars($usage, $rates);
        $markupPercent = (int) config('pixelforge.markup_percent', 25);
        $userNanodollars = Money::applyMarkup($providerNanodollars, $markupPercent);

        return [
            'provider_nanodollars' => $providerNanodollars,
            'user_nanodollars' => $userNanodollars,
            'profit_nanodollars' => $userNanodollars - $providerNanodollars,
        ];
    }

    /**
     * @param  array<string, int|string>  $usage
     * @param  array<string, string>  $rates
     */
    private function calculateProviderNanodollars(array $usage, array $rates): int
    {
        $sum = 0;

        foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $key) {
            $count = (int) ($usage[$key] ?? 0);
            $rate = (string) ($rates[$key] ?? '0.00');
            $sum += Money::tokenCostNanodollars($count, $rate);
        }

        return $sum;
    }
}
