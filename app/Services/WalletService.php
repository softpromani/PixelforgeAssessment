<?php

namespace App\Services;

use App\Enums\CreditTransactionType;
use App\Exceptions\InsufficientCreditsException;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WalletService
{
    /**
     * Add credits to a user's wallet and record an immutable ledger entry.
     */
    public function credit(
        User $user,
        int $amountNanodollars,
        CreditTransactionType $type,
        string $description,
        ?Generation $generation = null,
        ?string $idempotencyKey = null,
    ): CreditTransaction {
        return DB::transaction(function () use ($user, $amountNanodollars, $type, $description, $generation, $idempotencyKey): CreditTransaction {
            if ($idempotencyKey !== null) {
                $existing = CreditTransaction::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            /** @var User $lockedUser */
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $lockedUser->balance_nanodollars += $amountNanodollars;
            $lockedUser->save();

            return CreditTransaction::query()->create([
                'user_id' => $lockedUser->id,
                'generation_id' => $generation?->id,
                'type' => $type,
                'amount_nanodollars' => $amountNanodollars,
                'balance_after_nanodollars' => $lockedUser->balance_nanodollars,
                'description' => $description,
                'idempotency_key' => $idempotencyKey,
            ]);
        });
    }

    /**
     * Reserve up to the worst-case generation cost while the job is in flight.
     */
    public function reserveForGeneration(User $user, int $reserveNanodollars): void
    {
        /** @var User $lockedUser */
        $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $available = $lockedUser->availableNanodollars();

        if ($available < $reserveNanodollars) {
            throw new InsufficientCreditsException($reserveNanodollars, $available);
        }

        $lockedUser->reserved_nanodollars += $reserveNanodollars;
        $lockedUser->save();
    }

    /**
     * Settle a succeeded generation: release its hold and debit exact actual user cost once.
     */
    public function settleSucceededGeneration(Generation $generation, int $actualUserCostNanodollars): void
    {
        $chargeKey = "gen_charge:{$generation->id}";

        $alreadyCharged = CreditTransaction::query()
            ->where('idempotency_key', $chargeKey)
            ->exists();

        /** @var User $lockedUser */
        $lockedUser = User::query()->whereKey($generation->user_id)->lockForUpdate()->firstOrFail();

        if ($generation->reserved_user_cost_nanodollars > 0) {
            $lockedUser->reserved_nanodollars = max(
                0,
                $lockedUser->reserved_nanodollars - $generation->reserved_user_cost_nanodollars
            );
            $generation->reserved_user_cost_nanodollars = 0;
        }

        if (! $alreadyCharged && $actualUserCostNanodollars > 0) {
            $lockedUser->balance_nanodollars = max(
                0,
                $lockedUser->balance_nanodollars - $actualUserCostNanodollars
            );

            CreditTransaction::query()->create([
                'user_id' => $lockedUser->id,
                'generation_id' => $generation->id,
                'type' => CreditTransactionType::GenerationCharge,
                'amount_nanodollars' => -$actualUserCostNanodollars,
                'balance_after_nanodollars' => $lockedUser->balance_nanodollars,
                'description' => sprintf('Image generation (%s, %s)', $generation->size, $generation->quality),
                'idempotency_key' => $chargeKey,
            ]);
        }

        $lockedUser->save();
    }

    /**
     * Release any held credits for a failed or rejected generation (failed generations cost $0).
     */
    public function releaseHoldForFailedGeneration(Generation $generation): void
    {
        if ($generation->reserved_user_cost_nanodollars <= 0) {
            return;
        }

        /** @var User $lockedUser */
        $lockedUser = User::query()->whereKey($generation->user_id)->lockForUpdate()->firstOrFail();

        $lockedUser->reserved_nanodollars = max(
            0,
            $lockedUser->reserved_nanodollars - $generation->reserved_user_cost_nanodollars
        );
        $lockedUser->save();

        $generation->reserved_user_cost_nanodollars = 0;
    }
}
