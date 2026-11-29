<?php

namespace App\Http\Controllers;

use App\Enums\CreditTransactionType;
use App\Http\Requests\TopUpCreditsRequest;
use App\Models\CreditTransaction;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CreditsController extends Controller
{
    public function index(Request $request): Response
    {
        $transactions = $request->user()
            ->creditTransactions()
            ->latest('id')
            ->paginate(15)
            ->through(fn (CreditTransaction $tx): array => [
                'id' => $tx->id,
                'type' => $tx->type->value,
                'generation_id' => $tx->generation_id,
                'amount_nanodollars' => $tx->amount_nanodollars,
                'amount_usd' => Money::toExactUsd($tx->amount_nanodollars),
                'amount_display' => Money::toDisplayUsd($tx->amount_nanodollars, 4),
                'balance_after_display' => Money::toDisplayUsd($tx->balance_after_nanodollars, 4),
                'balance_after_usd' => Money::toExactUsd($tx->balance_after_nanodollars),
                'description' => $tx->description,
                'created_at' => $tx->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Credits', [
            'transactions' => $transactions,
            'presets' => [5, 10, 25, 50],
        ]);
    }

    public function store(TopUpCreditsRequest $request, WalletService $walletService): RedirectResponse
    {
        $amountUsd = number_format((float) $request->validated('amount_usd'), 2, '.', '');
        $nanodollars = Money::usdToNanodollars($amountUsd);

        $walletService->credit(
            user: $request->user(),
            amountNanodollars: $nanodollars,
            type: CreditTransactionType::TopUp,
            description: "Purchased \${$amountUsd} studio credits (simulated top-up)",
        );

        return back()->with('success', "Added \${$amountUsd} in credits to your account.");
    }
}
