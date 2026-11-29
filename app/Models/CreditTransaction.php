<?php

namespace App\Models;

use App\Enums\CreditTransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'generation_id',
        'type',
        'amount_nanodollars',
        'balance_after_nanodollars',
        'description',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'type' => CreditTransactionType::class,
            'amount_nanodollars' => 'integer',
            'balance_after_nanodollars' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
