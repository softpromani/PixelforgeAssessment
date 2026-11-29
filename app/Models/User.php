<?php

namespace App\Models;

use App\Support\Money;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_admin' => false,
        'balance_nanodollars' => 0,
        'reserved_nanodollars' => 0,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_admin',
        'balance_nanodollars',
        'reserved_nanodollars',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'balance_nanodollars' => 'integer',
            'reserved_nanodollars' => 'integer',
        ];
    }

    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class);
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    public function availableNanodollars(): int
    {
        $balance = (int) ($this->balance_nanodollars ?? 0);
        $reserved = (int) ($this->reserved_nanodollars ?? 0);

        return max(0, $balance - $reserved);
    }

    public function walletSummary(): array
    {
        $balance = (int) ($this->balance_nanodollars ?? 0);
        $reserved = (int) ($this->reserved_nanodollars ?? 0);
        $available = $this->availableNanodollars();

        return [
            'balance_nanodollars' => $balance,
            'reserved_nanodollars' => $reserved,
            'available_nanodollars' => $available,
            'balance_usd' => Money::toExactUsd($balance),
            'reserved_usd' => Money::toExactUsd($reserved),
            'available_usd' => Money::toExactUsd($available),
            'balance_display' => Money::toDisplayUsd($balance),
            'available_display' => Money::toDisplayUsd($available),
        ];
    }
}
