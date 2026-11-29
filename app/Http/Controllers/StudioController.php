<?php

namespace App\Http\Controllers;

use App\Enums\GenerationStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Http\Requests\StoreGenerationRequest;
use App\Models\Generation;
use App\Services\GenerationSubmissionService;
use App\Services\Pixelforge\PricingService;
use App\Support\GenerationPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudioController extends Controller
{
    public function index(Request $request, PricingService $pricingService): Response
    {
        $generations = $request->user()
            ->generations()
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (Generation $generation): array => GenerationPresenter::toArray($generation))
            ->values();

        return Inertia::render('Studio', [
            'pricing' => $pricingService->getPricing(),
            'recentGenerations' => $generations,
        ]);
    }

    public function store(
        StoreGenerationRequest $request,
        GenerationSubmissionService $submissionService,
    ): RedirectResponse {
        try {
            $generation = $submissionService->createAndSubmit(
                user: $request->user(),
                prompt: $request->validated('prompt'),
                size: $request->validated('size'),
                quality: $request->validated('quality'),
                referenceImages: $request->validated('reference_images', []),
            );
        } catch (InsufficientCreditsException $exception) {
            return back()->withErrors([
                'credits' => $exception->getMessage(),
            ]);
        }

        if ($generation->status === GenerationStatus::Failed) {
            return back()->with('error', $generation->error_message ?? 'Generation request was rejected. You were not charged.');
        }

        return back()->with('success', 'Generation queued! Status and exact cost will update automatically once complete.');
    }

    public function status(
        Request $request,
        GenerationSubmissionService $submissionService,
    ): JsonResponse {
        $user = $request->user();
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->filter(fn (string $id): bool => ctype_digit($id))
            ->map(fn (string $id): int => (int) $id)
            ->take(20)
            ->all();

        $query = $user->generations()->latest('id');

        if (! empty($ids)) {
            $query->whereIn('id', $ids);
        } else {
            $query->limit(10);
        }

        $generations = $query->get();

        // Sync active generations from Pixelforge (throttled per generation, max 5 per poll).
        $synced = 0;
        foreach ($generations as $generation) {
            if ($synced >= 5) {
                break;
            }

            if ($generation->status->isActive() && $generation->pixelforge_id !== null) {
                $submissionService->syncFromProviderIfStale($generation);
                $synced++;
            }
        }

        $freshUser = $user->fresh();

        return response()->json([
            'generations' => $generations->map(
                fn (Generation $generation): array => GenerationPresenter::toArray($generation->fresh())
            )->values(),
            'wallet' => $freshUser?->walletSummary(),
        ]);
    }
}
