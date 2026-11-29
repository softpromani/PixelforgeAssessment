<?php

namespace App\Http\Controllers;

use App\Services\AdminReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminReportController extends Controller
{
    public function index(Request $request, AdminReportService $reportService): Response
    {
        $todayUtc = CarbonImmutable::now('UTC')->startOfDay();
        $defaultStart = $todayUtc->subDays(13);

        $startDate = $this->parseUtcDate($request->query('start_date'), $defaultStart);
        $endDate = $this->parseUtcDate($request->query('end_date'), $todayUtc);

        if ($startDate->greaterThan($endDate)) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        // Pixelforge GET /v1/usage enforces a maximum 92-day window.
        if ($startDate->diffInDays($endDate) > 91) {
            $startDate = $endDate->subDays(91);
        }

        return Inertia::render('Admin/Report', [
            'report' => $reportService->buildReport($startDate, $endDate),
        ]);
    }

    private function parseUtcDate(mixed $input, CarbonImmutable $fallback): CarbonImmutable
    {
        if (! is_string($input) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $input)) {
            return $fallback;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $input, 'UTC')->startOfDay();
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
