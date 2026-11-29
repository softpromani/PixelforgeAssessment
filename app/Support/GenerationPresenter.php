<?php

namespace App\Support;

use App\Models\Generation;

final class GenerationPresenter
{
    /**
     * Format a Generation model into a consistent payload for Inertia pages and JSON polling.
     *
     * @return array<string, mixed>
     */
    public static function toArray(Generation $generation): array
    {
        $imageExpired = $generation->image_url_expires_at !== null
            && $generation->image_url_expires_at->isPast();

        return [
            'id' => $generation->id,
            'uuid' => $generation->uuid,
            'pixelforge_id' => $generation->pixelforge_id,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images ?? [],
            'status' => $generation->status->displayStatus(),
            'raw_status' => $generation->status->value,
            'is_terminal' => $generation->isTerminal(),
            'rates_snapshot' => $generation->rates_snapshot,
            'estimated_provider_cost_usd' => Money::toExactUsd($generation->estimated_provider_cost_nanodollars),
            'estimated_user_cost_usd' => Money::toExactUsd($generation->estimated_user_cost_nanodollars),
            'estimated_user_cost_display' => Money::toDisplayUsd($generation->estimated_user_cost_nanodollars, 4),
            'min_user_cost_display' => Money::toDisplayUsd($generation->min_user_cost_nanodollars, 4),
            'max_user_cost_display' => Money::toDisplayUsd($generation->max_user_cost_nanodollars, 4),
            'reserved_user_cost_display' => Money::toDisplayUsd($generation->reserved_user_cost_nanodollars, 4),
            'actual_provider_cost_usd' => $generation->actual_provider_cost_nanodollars !== null
                ? Money::toExactUsd($generation->actual_provider_cost_nanodollars)
                : null,
            'actual_user_cost_usd' => $generation->actual_user_cost_nanodollars !== null
                ? Money::toExactUsd($generation->actual_user_cost_nanodollars)
                : null,
            'actual_user_cost_display' => $generation->actual_user_cost_nanodollars !== null
                ? Money::toDisplayUsd($generation->actual_user_cost_nanodollars, 4)
                : null,
            'usage' => $generation->total_tokens !== null ? [
                'input_text_tokens' => $generation->input_text_tokens,
                'input_image_tokens' => $generation->input_image_tokens,
                'output_tokens' => $generation->output_tokens,
                'reasoning_tokens' => $generation->reasoning_tokens,
                'total_tokens' => $generation->total_tokens,
            ] : null,
            'image_url' => $generation->image_url,
            'image_url_expires_at' => $generation->image_url_expires_at?->toIso8601String(),
            'image_expired' => $imageExpired,
            'error_code' => $generation->error_code,
            'error_message' => $generation->error_message,
            'created_at' => $generation->created_at?->toIso8601String(),
            'provider_started_at' => $generation->provider_started_at?->toIso8601String(),
            'provider_completed_at' => $generation->provider_completed_at?->toIso8601String(),
        ];
    }
}
