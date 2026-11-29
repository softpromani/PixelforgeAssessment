<?php

namespace App\Services;

use App\Contracts\ImageProviderInterface;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Throwable;

class AdminReportService
{
    public function __construct(
        private readonly ImageProviderInterface $provider,
    ) {}

    /**
     * Build operator profit/cost report by UTC completion day and by user,
     * plus live reconciliation against Pixelforge GET /v1/usage.
     *
     * @return array<string, mixed>
     */
    public function buildReport(CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $startUtc = $startDate->startOfDay()->utc();
        $endUtc = $endDate->endOfDay()->utc();
        $endExclusiveUtc = $endDate->utc()->addDay()->startOfDay();

        $succeeded = Generation::query()
            ->with('user:id,name,email')
            ->where('status', GenerationStatus::Succeeded)
            ->whereNotNull('provider_completed_at')
            ->where('provider_completed_at', '>=', $startUtc)
            ->where('provider_completed_at', '<', $endExclusiveUtc)
            ->orderBy('provider_completed_at')
            ->get();

        $dailyBuckets = [];
        foreach (CarbonPeriod::create($startUtc->toDateString(), $endUtc->toDateString()) as $day) {
            $dateStr = $day->format('Y-m-d');
            $dailyBuckets[$dateStr] = [
                'date' => $dateStr,
                'generations' => 0,
                'input_text_tokens' => 0,
                'input_image_tokens' => 0,
                'output_tokens' => 0,
                'reasoning_tokens' => 0,
                'provider_cost_nanodollars' => 0,
                'user_spend_nanodollars' => 0,
                'profit_nanodollars' => 0,
            ];
        }

        $userBuckets = [];

        foreach ($succeeded as $gen) {
            $utcDay = $gen->provider_completed_at->utc()->format('Y-m-d');
            $providerCost = (int) ($gen->actual_provider_cost_nanodollars ?? 0);
            $userSpend = (int) ($gen->actual_user_cost_nanodollars ?? 0);
            $profit = (int) ($gen->profit_nanodollars ?? ($userSpend - $providerCost));

            if (isset($dailyBuckets[$utcDay])) {
                $dailyBuckets[$utcDay]['generations']++;
                $dailyBuckets[$utcDay]['input_text_tokens'] += (int) $gen->input_text_tokens;
                $dailyBuckets[$utcDay]['input_image_tokens'] += (int) $gen->input_image_tokens;
                $dailyBuckets[$utcDay]['output_tokens'] += (int) $gen->output_tokens;
                $dailyBuckets[$utcDay]['reasoning_tokens'] += (int) $gen->reasoning_tokens;
                $dailyBuckets[$utcDay]['provider_cost_nanodollars'] += $providerCost;
                $dailyBuckets[$utcDay]['user_spend_nanodollars'] += $userSpend;
                $dailyBuckets[$utcDay]['profit_nanodollars'] += $profit;
            }

            $uid = $gen->user_id;
            if (! isset($userBuckets[$uid])) {
                $userBuckets[$uid] = [
                    'user_id' => $uid,
                    'name' => $gen->user?->name ?? 'Deleted User',
                    'email' => $gen->user?->email ?? '',
                    'generations' => 0,
                    'provider_cost_nanodollars' => 0,
                    'user_spend_nanodollars' => 0,
                    'profit_nanodollars' => 0,
                ];
            }

            $userBuckets[$uid]['generations']++;
            $userBuckets[$uid]['provider_cost_nanodollars'] += $providerCost;
            $userBuckets[$uid]['user_spend_nanodollars'] += $userSpend;
            $userBuckets[$uid]['profit_nanodollars'] += $profit;
        }

        // Include active users with zero generations in the range for full visibility.
        $allUsers = User::query()
            ->select(['id', 'name', 'email', 'balance_nanodollars', 'reserved_nanodollars'])
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        foreach ($allUsers as $uid => $user) {
            if (! isset($userBuckets[$uid])) {
                $userBuckets[$uid] = [
                    'user_id' => $uid,
                    'name' => $user->name,
                    'email' => $user->email,
                    'generations' => 0,
                    'provider_cost_nanodollars' => 0,
                    'user_spend_nanodollars' => 0,
                    'profit_nanodollars' => 0,
                ];
            }

            $userBuckets[$uid]['balance_usd'] = Money::toExactUsd($user->balance_nanodollars);
            $userBuckets[$uid]['balance_display'] = Money::toDisplayUsd($user->balance_nanodollars);
        }

        $reconciliation = $this->fetchAndReconcileProviderUsage(
            $startUtc->toDateString(),
            $endUtc->toDateString(),
            $dailyBuckets,
        );

        $dailyRows = array_values(array_map(function (array $row) use ($reconciliation): array {
            $remoteDay = $reconciliation['by_date'][$row['date']] ?? null;
            $remoteNano = $remoteDay !== null ? Money::usdToNanodollars($remoteDay['cost_usd']) : null;
            $diffNano = $remoteNano !== null ? ($row['provider_cost_nanodollars'] - $remoteNano) : null;

            return [
                ...$row,
                'provider_cost_usd' => Money::toExactUsd($row['provider_cost_nanodollars']),
                'user_spend_usd' => Money::toExactUsd($row['user_spend_nanodollars']),
                'profit_usd' => Money::toExactUsd($row['profit_nanodollars']),
                'provider_cost_display' => Money::toDisplayUsd($row['provider_cost_nanodollars'], 4),
                'user_spend_display' => Money::toDisplayUsd($row['user_spend_nanodollars'], 4),
                'profit_display' => Money::toDisplayUsd($row['profit_nanodollars'], 4),
                'pixelforge_cost_usd' => $remoteDay['cost_usd'] ?? null,
                'pixelforge_generations' => $remoteDay['generations'] ?? null,
                'reconciliation_diff_usd' => $diffNano !== null ? Money::toExactUsd($diffNano) : null,
                'reconciled' => $diffNano === 0 && ($remoteDay['generations'] ?? null) === $row['generations'],
            ];
        }, $dailyBuckets));

        // Newest days first for readability in the operator table.
        $dailyRows = array_reverse($dailyRows);

        $userRows = array_values(array_map(function (array $row): array {
            return [
                ...$row,
                'provider_cost_usd' => Money::toExactUsd($row['provider_cost_nanodollars']),
                'user_spend_usd' => Money::toExactUsd($row['user_spend_nanodollars']),
                'profit_usd' => Money::toExactUsd($row['profit_nanodollars']),
                'provider_cost_display' => Money::toDisplayUsd($row['provider_cost_nanodollars'], 4),
                'user_spend_display' => Money::toDisplayUsd($row['user_spend_nanodollars'], 4),
                'profit_display' => Money::toDisplayUsd($row['profit_nanodollars'], 4),
            ];
        }, $userBuckets));

        usort($userRows, fn (array $a, array $b): int => $b['user_spend_nanodollars'] <=> $a['user_spend_nanodollars']);

        $totalProvider = array_sum(array_column($dailyBuckets, 'provider_cost_nanodollars'));
        $totalUser = array_sum(array_column($dailyBuckets, 'user_spend_nanodollars'));
        $totalProfit = array_sum(array_column($dailyBuckets, 'profit_nanodollars'));
        $totalGenerations = array_sum(array_column($dailyBuckets, 'generations'));

        return [
            'start_date' => $startUtc->toDateString(),
            'end_date' => $endUtc->toDateString(),
            'summary' => [
                'generations' => $totalGenerations,
                'provider_cost_nanodollars' => $totalProvider,
                'user_spend_nanodollars' => $totalUser,
                'profit_nanodollars' => $totalProfit,
                'provider_cost_usd' => Money::toExactUsd($totalProvider),
                'user_spend_usd' => Money::toExactUsd($totalUser),
                'profit_usd' => Money::toExactUsd($totalProfit),
                'provider_cost_display' => Money::toDisplayUsd($totalProvider, 4),
                'user_spend_display' => Money::toDisplayUsd($totalUser, 4),
                'profit_display' => Money::toDisplayUsd($totalProfit, 4),
            ],
            'daily' => $dailyRows,
            'users' => $userRows,
            'reconciliation' => [
                'status' => $reconciliation['status'],
                'error' => $reconciliation['error'],
                'pixelforge_total_cost_usd' => $reconciliation['total_cost_usd'],
                'pixelforge_total_generations' => $reconciliation['total_generations'],
                'diff_usd' => $reconciliation['total_cost_usd'] !== null
                    ? Money::toExactUsd($totalProvider - Money::usdToNanodollars($reconciliation['total_cost_usd']))
                    : null,
                'is_exact_match' => $reconciliation['total_cost_usd'] !== null
                    && $totalProvider === Money::usdToNanodollars($reconciliation['total_cost_usd'])
                    && $totalGenerations === $reconciliation['total_generations'],
            ],
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $dailyBuckets
     * @return array<string, mixed>
     */
    private function fetchAndReconcileProviderUsage(string $startDate, string $endDate, array $dailyBuckets): array
    {
        if (empty(config('pixelforge.api_key'))) {
            return [
                'status' => 'unconfigured',
                'error' => 'PIXELFORGE_API_KEY is not set; live /v1/usage reconciliation is unavailable.',
                'by_date' => [],
                'total_cost_usd' => null,
                'total_generations' => null,
            ];
        }

        try {
            $usage = $this->provider->getUsage($startDate, $endDate);
            $byDate = [];
            foreach ($usage['data'] ?? [] as $row) {
                if (isset($row['date'])) {
                    $byDate[$row['date']] = $row;
                }
            }

            return [
                'status' => 'ok',
                'error' => null,
                'by_date' => $byDate,
                'total_cost_usd' => $usage['total']['cost_usd'] ?? null,
                'total_generations' => isset($usage['total']['generations']) ? (int) $usage['total']['generations'] : null,
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'error',
                'error' => $e->getMessage(),
                'by_date' => [],
                'total_cost_usd' => null,
                'total_generations' => null,
            ];
        }
    }
}
