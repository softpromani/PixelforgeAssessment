<?php

namespace App\Services\Pixelforge;

use App\Contracts\ImageProviderInterface;
use App\Exceptions\PixelforgeApiException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class PixelforgeClient implements ImageProviderInterface
{
    public function getPricing(): array
    {
        $response = $this->unauthenticatedRequest()->get('/pricing');

        return $this->unwrap($response);
    }

    public function createGeneration(array $payload, string $idempotencyKey): array
    {
        $response = $this->authenticatedRequest()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/generations', $payload);

        return $this->unwrap($response);
    }

    public function getGeneration(string $providerGenerationId): array
    {
        $response = $this->authenticatedRequest()
            ->get("/generations/{$providerGenerationId}");

        return $this->unwrap($response);
    }

    public function getUsage(string $startDate, string $endDate): array
    {
        $response = $this->authenticatedRequest()->get('/usage', [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        return $this->unwrap($response);
    }

    private function unauthenticatedRequest(): PendingRequest
    {
        return Http::baseUrl((string) config('pixelforge.base_url'))
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('pixelforge.http_timeout_seconds', 15));
    }

    private function authenticatedRequest(): PendingRequest
    {
        $apiKey = (string) config('pixelforge.api_key');

        if ($apiKey === '') {
            throw new PixelforgeApiException(
                message: 'Pixelforge API key is not configured. Set PIXELFORGE_API_KEY in your environment.',
                statusCode: 500,
                errorCode: 'missing_api_key',
                errorType: 'configuration_error',
            );
        }

        return $this->unauthenticatedRequest()->withToken($apiKey);
    }

    /**
     * @return array<string, mixed>
     */
    private function unwrap(Response $response): array
    {
        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $body = $response->json();
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $retryAfter = $response->header('Retry-After');

        throw new PixelforgeApiException(
            message: (string) ($error['message'] ?? "Pixelforge API request failed with HTTP {$response->status()}."),
            statusCode: $response->status(),
            errorCode: (string) ($error['code'] ?? 'api_error'),
            errorType: (string) ($error['type'] ?? 'api_error'),
            param: isset($error['param']) ? (string) $error['param'] : null,
            validationErrors: is_array($error['errors'] ?? null) ? $error['errors'] : [],
            retryAfterSeconds: is_numeric($retryAfter) ? max(1, (int) $retryAfter) : null,
        );
    }
}
