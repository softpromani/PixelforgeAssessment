<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Generation extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'user_id',
        'pixelforge_id',
        'idempotency_key',
        'prompt',
        'size',
        'quality',
        'reference_images',
        'status',
        'submission_attempts',
        'rates_snapshot',
        'estimated_provider_cost_nanodollars',
        'estimated_user_cost_nanodollars',
        'min_user_cost_nanodollars',
        'max_user_cost_nanodollars',
        'reserved_user_cost_nanodollars',
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
        'total_tokens',
        'actual_provider_cost_nanodollars',
        'actual_user_cost_nanodollars',
        'profit_nanodollars',
        'image_url',
        'image_url_expires_at',
        'error_code',
        'error_message',
        'provider_created_at',
        'provider_started_at',
        'provider_completed_at',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'rates_snapshot' => 'array',
            'submission_attempts' => 'integer',
            'estimated_provider_cost_nanodollars' => 'integer',
            'estimated_user_cost_nanodollars' => 'integer',
            'min_user_cost_nanodollars' => 'integer',
            'max_user_cost_nanodollars' => 'integer',
            'reserved_user_cost_nanodollars' => 'integer',
            'input_text_tokens' => 'integer',
            'input_image_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'total_tokens' => 'integer',
            'actual_provider_cost_nanodollars' => 'integer',
            'actual_user_cost_nanodollars' => 'integer',
            'profit_nanodollars' => 'integer',
            'image_url_expires_at' => 'datetime',
            'provider_created_at' => 'datetime',
            'provider_started_at' => 'datetime',
            'provider_completed_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creditTransaction(): HasOne
    {
        return $this->hasOne(CreditTransaction::class);
    }

    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }
}
