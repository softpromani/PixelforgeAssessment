<?php

namespace App\Services\Pixelforge;

use InvalidArgumentException;

class WebhookSignatureVerifier
{
    public function verify(string $rawPayload, ?string $signatureHeader, ?int $nowTimestamp = null): void
    {
        $secret = (string) config('pixelforge.webhook_secret');

        if ($secret === '') {
            throw new InvalidArgumentException('Pixelforge webhook secret is not configured.');
        }

        if (! $signatureHeader) {
            throw new InvalidArgumentException('Missing Pixelforge-Signature header.');
        }

        $parsed = [];
        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key !== '') {
                $parsed[$key] = $value;
            }
        }

        $timestamp = isset($parsed['t']) && ctype_digit($parsed['t']) ? (int) $parsed['t'] : 0;
        $signature = $parsed['v1'] ?? '';

        if ($timestamp <= 0 || $signature === '') {
            throw new InvalidArgumentException('Malformed Pixelforge-Signature header.');
        }

        $tolerance = (int) config('pixelforge.webhook_tolerance_seconds', 300);
        $now = $nowTimestamp ?? time();

        if (abs($now - $timestamp) > $tolerance) {
            throw new InvalidArgumentException('Pixelforge webhook timestamp is outside the allowed tolerance window.');
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$rawPayload}", $secret);

        if (! hash_equals($expected, $signature)) {
            throw new InvalidArgumentException('Invalid Pixelforge webhook signature.');
        }
    }
}
