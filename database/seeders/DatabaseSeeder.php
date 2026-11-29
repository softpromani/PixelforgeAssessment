<?php

namespace Database\Seeders;

use App\Enums\CreditTransactionType;
use App\Models\User;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $walletService = app(WalletService::class);

        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@pixelforge-studio.test'],
            [
                'name' => 'Studio Operator',
                'password' => 'password',
                'is_admin' => true,
                'email_verified_at' => now(),
            ],
        );

        if (! $admin->is_admin) {
            $admin->update(['is_admin' => true]);
        }

        if ($admin->creditTransactions()->count() === 0) {
            $walletService->credit(
                user: $admin,
                amountNanodollars: Money::usdToNanodollars('25.00'),
                type: CreditTransactionType::TopUp,
                description: 'Initial operator seed balance ($25.00)',
                idempotencyKey: "seed_topup:{$admin->id}",
            );
        }

        $demo = User::query()->firstOrCreate(
            ['email' => 'demo@pixelforge-studio.test'],
            [
                'name' => 'Demo Creator',
                'password' => 'password',
                'is_admin' => false,
                'email_verified_at' => now(),
            ],
        );

        if ($demo->creditTransactions()->count() === 0) {
            $walletService->credit(
                user: $demo,
                amountNanodollars: Money::usdToNanodollars('10.00'),
                type: CreditTransactionType::TopUp,
                description: 'Initial creator seed balance ($10.00)',
                idempotencyKey: "seed_topup:{$demo->id}",
            );
        }
    }
}
