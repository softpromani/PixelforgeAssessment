<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pixelforge.base_url' => 'https://pixelforge.test/v1',
            'pixelforge.api_key' => 'pf_test_key',
        ]);
    }

    public function test_non_admin_user_receives_403_on_admin_report(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)
            ->get(route('admin.report'))
            ->assertForbidden();
    }

    public function test_admin_report_groups_by_utc_completion_day_and_reconciles_with_usage_api(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $creator = User::factory()->create(['is_admin' => false, 'name' => 'Alice']);

        // Created on Nov 1 at 23:59:50 UTC, completed on Nov 2 at 00:00:15 UTC!
        // Must be billed under 2026-11-02 to match Pixelforge GET /v1/usage.
        $g1 = Generation::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $creator->id,
            'pixelforge_id' => 'gen_UTC_BOUNDARY',
            'idempotency_key' => 'pf_utc_1',
            'prompt' => 'Cross-midnight UTC test',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'status' => GenerationStatus::Succeeded,
            'rates_snapshot' => config('pixelforge.fallback_pricing.rates'),
            'estimated_provider_cost_nanodollars' => 50_000_000,
            'estimated_user_cost_nanodollars' => 62_500_000,
            'min_user_cost_nanodollars' => 40_000_000,
            'max_user_cost_nanodollars' => 80_000_000,
            'reserved_user_cost_nanodollars' => 0,
            'input_text_tokens' => 10,
            'input_image_tokens' => 0,
            'output_tokens' => 1100,
            'reasoning_tokens' => 400,
            'total_tokens' => 1510,
            'actual_provider_cost_nanodollars' => 49_050_000,
            'actual_user_cost_nanodollars' => 61_312_500,
            'profit_nanodollars' => 12_262_500,
            'provider_created_at' => '2026-11-01 23:59:50',
            'provider_completed_at' => '2026-11-02 00:00:15',
        ]);
        $g1->created_at = '2026-11-01 23:59:50';
        $g1->save();

        // Failed generation must contribute $0
        Generation::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $creator->id,
            'pixelforge_id' => 'gen_FAILED_FREE',
            'idempotency_key' => 'pf_fail_1',
            'prompt' => 'Failed test',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_images' => [],
            'status' => GenerationStatus::Failed,
            'rates_snapshot' => config('pixelforge.fallback_pricing.rates'),
            'estimated_provider_cost_nanodollars' => 15_000_000,
            'estimated_user_cost_nanodollars' => 18_750_000,
            'min_user_cost_nanodollars' => 10_000_000,
            'max_user_cost_nanodollars' => 25_000_000,
            'reserved_user_cost_nanodollars' => 0,
            'actual_provider_cost_nanodollars' => 0,
            'actual_user_cost_nanodollars' => 0,
            'profit_nanodollars' => 0,
            'provider_completed_at' => '2026-11-02 00:05:00',
        ]);

        Http::fake([
            'https://pixelforge.test/v1/usage*' => Http::response([
                'object' => 'usage',
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-02',
                'data' => [
                    [
                        'date' => '2026-11-01',
                        'generations' => 0,
                        'cost_usd' => '0.000000000',
                    ],
                    [
                        'date' => '2026-11-02',
                        'generations' => 1,
                        'cost_usd' => '0.049050000',
                    ],
                ],
                'total' => [
                    'generations' => 1,
                    'cost_usd' => '0.049050000',
                ],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.report', ['start_date' => '2026-11-01', 'end_date' => '2026-11-02']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Report')
                ->where('report.summary.generations', 1)
                ->where('report.summary.provider_cost_usd', '0.049050000')
                ->where('report.summary.user_spend_usd', '0.061312500')
                ->where('report.summary.profit_usd', '0.012262500')
                ->where('report.reconciliation.is_exact_match', true)
                ->where('report.reconciliation.diff_usd', '0.000000000')
                ->where('report.daily.0.date', '2026-11-02')
                ->where('report.daily.0.reconciled', true)
                ->where('report.daily.1.date', '2026-11-01')
                ->where('report.daily.1.generations', 0)
            );
    }
}
