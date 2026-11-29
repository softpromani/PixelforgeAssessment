<?php

namespace App\Contracts;

interface ImageProviderInterface
{
    /**
     * Fetch live token pricing and token rules from the provider.
     *
     * @return array<string, mixed>
     */
    public function getPricing(): array;

    /**
     * Submit a new generation request with an idempotency key.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createGeneration(array $payload, string $idempotencyKey): array;

    /**
     * Retrieve a single generation by its provider ID.
     *
     * @return array<string, mixed>
     */
    public function getGeneration(string $providerGenerationId): array;

    /**
     * Fetch daily provider usage report between two UTC dates (YYYY-MM-DD, inclusive).
     *
     * @return array<string, mixed>
     */
    public function getUsage(string $startDate, string $endDate): array;
}
