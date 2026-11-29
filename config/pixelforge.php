<?php

return [
    'base_url' => rtrim((string) env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'), '/'),

    'api_key' => env('PIXELFORGE_API_KEY'),

    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    'webhook_tolerance_seconds' => (int) env('PIXELFORGE_WEBHOOK_TOLERANCE_SECONDS', 300),

    'markup_percent' => (int) env('PIXELFORGE_MARKUP_PERCENT', 25),

    'pricing_cache_ttl_seconds' => (int) env('PIXELFORGE_PRICING_CACHE_TTL', 300),

    'poll_cooldown_seconds' => (int) env('PIXELFORGE_POLL_COOLDOWN_SECONDS', 3),

    'http_timeout_seconds' => (int) env('PIXELFORGE_HTTP_TIMEOUT', 15),

    'max_submission_retries' => (int) env('PIXELFORGE_MAX_SUBMISSION_RETRIES', 5),

    /*
    |--------------------------------------------------------------------------
    | Fallback Pricing Metadata
    |--------------------------------------------------------------------------
    |
    | Used only if GET /v1/pricing is temporarily unreachable and the cache is
    | cold. Live rates are always fetched from /v1/pricing and refreshed.
    |
    */
    'fallback_pricing' => [
        'object' => 'pricing',
        'currency' => 'usd',
        'unit' => 'per_1m_tokens',
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'tokens' => [
            'characters_per_text_token' => 4,
            'text_token_variance' => 0.15,
            'per_reference_image' => 765,
            'output' => [
                'low' => [
                    '1024x1024' => 280,
                    '1536x1024' => 420,
                    '1024x1536' => 420,
                ],
                'medium' => [
                    '1024x1024' => 1100,
                    '1536x1024' => 1650,
                    '1024x1536' => 1650,
                ],
                'high' => [
                    '1024x1024' => 4300,
                    '1536x1024' => 6450,
                    '1024x1536' => 6450,
                ],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ],
];
