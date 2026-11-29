<?php

namespace App\Services;

use App\Contracts\ImageProviderInterface;
use App\Enums\GenerationStatus;
use App\Exceptions\PixelforgeApiException;
use App\Jobs\RetryGenerationSubmissionJob;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PricingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GenerationSubmissionService
{
    public function __construct(
        private readonly ImageProviderInterface $provider,
        private readonly PricingService $pricingService,
        private readonly WalletService $walletService,
        private readonly GenerationSyncService $syncService,
    ) {}

    /**
     * Estimate cost, reserve max worst-case credits, create the local record,
     * and submit to Pixelforge with an idempotency key and correlation metadata.
     *
     * @param  list<string>  $referenceImages
     */
    public function createAndSubmit(
        User $user,
        string $prompt,
        string $size,
        string $quality,
        array $referenceImages = [],
    ): Generation {
        $pricing = $this->pricingService->getPricing();
        $estimate = $this->pricingService->estimate(
            $prompt,
            $size,
            $quality,
            count($referenceImages),
            $pricing,
        );

        $maxUserCost = (int) $estimate['user_nanodollars']['max'];

        $generation = DB::transaction(function () use (
            $user,
            $prompt,
            $size,
            $quality,
            $referenceImages,
            $estimate,
            $maxUserCost,
        ): Generation {
            $this->walletService->reserveForGeneration($user, $maxUserCost);

            $uuid = (string) Str::uuid();

            return Generation::query()->create([
                'uuid' => $uuid,
                'user_id' => $user->id,
                'idempotency_key' => "pf_{$uuid}",
                'prompt' => $prompt,
                'size' => $size,
                'quality' => $quality,
                'reference_images' => array_values($referenceImages),
                'status' => GenerationStatus::Submitting,
                'rates_snapshot' => $estimate['rates'],
                'estimated_provider_cost_nanodollars' => $estimate['provider_nanodollars']['estimated'],
                'estimated_user_cost_nanodollars' => $estimate['user_nanodollars']['estimated'],
                'min_user_cost_nanodollars' => $estimate['user_nanodollars']['min'],
                'max_user_cost_nanodollars' => $maxUserCost,
                'reserved_user_cost_nanodollars' => $maxUserCost,
            ]);
        });

        return $this->attemptProviderSubmission($generation);
    }

    /**
     * Submit or retry a generation against POST /v1/generations using its fixed Idempotency-Key.
     */
    public function attemptProviderSubmission(Generation $generation): Generation
    {
        $maxRetries = (int) config('pixelforge.max_submission_retries', 5);
        $isSyncQueue = config('queue.default') === 'sync';

        while (true) {
            $generation->refresh();

            if ($generation->isTerminal() || $generation->pixelforge_id !== null) {
                return $generation;
            }

            $generation->increment('submission_attempts');
            $attempt = $generation->submission_attempts;

            try {
                $payload = [
                    'prompt' => $generation->prompt,
                    'size' => $generation->size,
                    'quality' => $generation->quality,
                    'metadata' => [
                        'app_generation_id' => $generation->uuid,
                        'user_id' => (string) $generation->user_id,
                    ],
                ];

                if (! empty($generation->reference_images)) {
                    $payload['reference_images'] = $generation->reference_images;
                }

                $response = $this->provider->createGeneration($payload, $generation->idempotency_key);

                return $this->syncService->applyProviderPayload($response, $generation) ?? $generation;
            } catch (PixelforgeApiException $exception) {
                if (! $exception->isRetryable()) {
                    return $this->syncService->markLocallyFailed(
                        $generation,
                        $exception->errorCode,
                        $exception->getMessage(),
                    );
                }

                if ($attempt >= $maxRetries) {
                    return $this->syncService->markLocallyFailed(
                        $generation,
                        $exception->errorCode,
                        "{$exception->getMessage()} (exhausted {$maxRetries} attempts; you were not charged).",
                    );
                }

                $delaySeconds = $this->computeBackoffSeconds($attempt, $exception->retryAfterSeconds);

                if (! $isSyncQueue) {
                    RetryGenerationSubmissionJob::dispatch($generation->id)
                        ->delay(now()->addSeconds($delaySeconds));

                    return $generation->refresh();
                }

                // Under sync queue, perform short bounded backoff only if delay is small.
                if ($delaySeconds > 3 || $attempt >= 3) {
                    return $this->syncService->markLocallyFailed(
                        $generation,
                        $exception->errorCode,
                        "{$exception->getMessage()} Please retry shortly.",
                    );
                }

                sleep($delaySeconds);
            } catch (ConnectionException $exception) {
                if ($attempt >= $maxRetries) {
                    return $this->syncService->markLocallyFailed(
                        $generation,
                        'provider_unreachable',
                        'Could not reach Pixelforge after multiple attempts. You were not charged.',
                    );
                }

                $delaySeconds = $this->computeBackoffSeconds($attempt, 2);

                if (! $isSyncQueue) {
                    RetryGenerationSubmissionJob::dispatch($generation->id)
                        ->delay(now()->addSeconds($delaySeconds));

                    return $generation->refresh();
                }

                if ($attempt >= 2) {
                    return $this->syncService->markLocallyFailed(
                        $generation,
                        'provider_unreachable',
                        'Could not reach Pixelforge right now. Please try again.',
                    );
                }

                sleep(min(2, $delaySeconds));
            }
        }
    }

    /**
     * Poll Pixelforge for a non-terminal generation (throttled per generation to respect rate limits).
     */
    public function syncFromProviderIfStale(Generation $generation, bool $force = false): Generation
    {
        if ($generation->isTerminal() || $generation->pixelforge_id === null) {
            return $generation;
        }

        $cooldown = (int) config('pixelforge.poll_cooldown_seconds', 3);
        $lockKey = "pixelforge:poll_cooldown:{$generation->id}";

        if (! $force && ! Cache::add($lockKey, true, $cooldown)) {
            return $generation;
        }

        try {
            $payload = $this->provider->getGeneration($generation->pixelforge_id);

            return $this->syncService->applyProviderPayload($payload, $generation) ?? $generation;
        } catch (PixelforgeApiException|ConnectionException) {
            return $generation;
        }
    }

    private function computeBackoffSeconds(int $attempt, ?int $retryAfterSeconds): int
    {
        $exponential = (int) min(60, 2 ** max(0, $attempt - 1));

        return max($retryAfterSeconds ?? 1, $exponential);
    }
}
