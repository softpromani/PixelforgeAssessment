<?php

namespace App\Services;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\Pixelforge\PricingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class GenerationSyncService
{
    public function __construct(
        private readonly PricingService $pricingService,
        private readonly WalletService $walletService,
    ) {}

    /**
     * Apply a Pixelforge generation object (from POST response, GET poll, or webhook)
     * idempotently and monotonically so out-of-order or duplicate updates never corrupt state.
     *
     * @param  array<string, mixed>  $payload
     */
    public function applyProviderPayload(array $payload, ?Generation $knownGeneration = null): ?Generation
    {
        $providerId = isset($payload['id']) ? (string) $payload['id'] : null;
        $appUuid = isset($payload['metadata']['app_generation_id'])
            ? (string) $payload['metadata']['app_generation_id']
            : null;

        if ($knownGeneration === null && $providerId === null && $appUuid === null) {
            return null;
        }

        return DB::transaction(function () use ($payload, $knownGeneration, $providerId, $appUuid): ?Generation {
            $query = Generation::query()->lockForUpdate();

            $generation = match (true) {
                $knownGeneration !== null => $query->whereKey($knownGeneration->id)->first(),
                $providerId !== null => $query->where('pixelforge_id', $providerId)
                    ->when($appUuid !== null, fn ($q) => $q->orWhere('uuid', $appUuid))
                    ->first(),
                default => $query->where('uuid', $appUuid)->first(),
            };

            if ($generation === null) {
                return null;
            }

            if ($providerId !== null && $generation->pixelforge_id === null) {
                $generation->pixelforge_id = $providerId;
            }

            $generation->last_synced_at = CarbonImmutable::now('UTC');
            $generation->provider_created_at ??= $this->parseTimestamp($payload['created_at'] ?? null);
            $generation->provider_started_at ??= $this->parseTimestamp($payload['started_at'] ?? null);

            $incomingStatus = GenerationStatus::tryFrom((string) ($payload['status'] ?? ''));

            if ($incomingStatus === null) {
                $generation->save();

                return $generation;
            }

            // Refresh signed URL metadata even if already succeeded (within expiration window).
            if ($generation->status === GenerationStatus::Succeeded && $incomingStatus === GenerationStatus::Succeeded) {
                if (! empty($payload['image_url'])) {
                    $generation->image_url = (string) $payload['image_url'];
                    $generation->image_url_expires_at = $this->parseTimestamp($payload['image_url_expires_at'] ?? null);
                }
                $generation->save();

                return $generation;
            }

            // Never allow out-of-order payloads to regress a terminal or more advanced state.
            if (! $generation->status->canTransitionTo($incomingStatus)) {
                $generation->save();

                return $generation;
            }

            if (is_array($payload['rates'] ?? null)) {
                $generation->rates_snapshot = $payload['rates'];
            }

            $generation->status = $incomingStatus;

            if ($incomingStatus === GenerationStatus::Succeeded) {
                $this->applySucceededState($generation, $payload);
            } elseif ($incomingStatus === GenerationStatus::Failed) {
                $this->applyFailedState(
                    $generation,
                    (string) ($payload['error']['code'] ?? 'generation_failed'),
                    (string) ($payload['error']['message'] ?? 'The generation failed.'),
                    $this->parseTimestamp($payload['completed_at'] ?? null) ?? CarbonImmutable::now('UTC'),
                );
            }

            $generation->save();

            return $generation;
        });
    }

    /**
     * Mark a generation as failed locally (e.g. rejected at submission or exhausted retries)
     * and ensure any held credits are released at $0 cost.
     */
    public function markLocallyFailed(Generation $generation, string $errorCode, string $errorMessage): Generation
    {
        return DB::transaction(function () use ($generation, $errorCode, $errorMessage): Generation {
            /** @var Generation $locked */
            $locked = Generation::query()->whereKey($generation->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                return $locked;
            }

            $locked->status = GenerationStatus::Failed;
            $this->applyFailedState($locked, $errorCode, $errorMessage, CarbonImmutable::now('UTC'));
            $locked->save();

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applySucceededState(Generation $generation, array $payload): void
    {
        $usage = is_array($payload['usage'] ?? null) ? $payload['usage'] : [];
        $rates = is_array($payload['rates'] ?? null) ? $payload['rates'] : $generation->rates_snapshot;

        $costs = $this->pricingService->calculateActualCosts($usage, $rates);

        $generation->input_text_tokens = (int) ($usage['input_text_tokens'] ?? 0);
        $generation->input_image_tokens = (int) ($usage['input_image_tokens'] ?? 0);
        $generation->output_tokens = (int) ($usage['output_tokens'] ?? 0);
        $generation->reasoning_tokens = (int) ($usage['reasoning_tokens'] ?? 0);
        $generation->total_tokens = (int) ($usage['total_tokens'] ?? (
            $generation->input_text_tokens
            + $generation->input_image_tokens
            + $generation->output_tokens
            + $generation->reasoning_tokens
        ));

        $generation->actual_provider_cost_nanodollars = $costs['provider_nanodollars'];
        $generation->actual_user_cost_nanodollars = $costs['user_nanodollars'];
        $generation->profit_nanodollars = $costs['profit_nanodollars'];

        $generation->image_url = isset($payload['image_url']) ? (string) $payload['image_url'] : null;
        $generation->image_url_expires_at = $this->parseTimestamp($payload['image_url_expires_at'] ?? null);
        $generation->provider_completed_at = $this->parseTimestamp($payload['completed_at'] ?? null) ?? CarbonImmutable::now('UTC');
        $generation->error_code = null;
        $generation->error_message = null;

        $this->walletService->settleSucceededGeneration($generation, $costs['user_nanodollars']);
    }

    private function applyFailedState(
        Generation $generation,
        string $errorCode,
        string $errorMessage,
        CarbonImmutable $completedAt,
    ): void {
        $generation->actual_provider_cost_nanodollars = 0;
        $generation->actual_user_cost_nanodollars = 0;
        $generation->profit_nanodollars = 0;
        $generation->error_code = $errorCode;
        $generation->error_message = $errorMessage;
        $generation->provider_completed_at = $completedAt;

        $this->walletService->releaseHoldForFailedGeneration($generation);
    }

    private function parseTimestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->utc();
    }
}
