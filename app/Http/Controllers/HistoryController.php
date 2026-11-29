<?php

namespace App\Http\Controllers;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\GenerationSubmissionService;
use App\Support\GenerationPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HistoryController extends Controller
{
    public function index(Request $request, GenerationSubmissionService $submissionService): Response
    {
        $statusFilter = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('search', ''));

        $query = $request->user()
            ->generations()
            ->latest('id');

        if ($statusFilter === 'queued') {
            $query->whereIn('status', [GenerationStatus::Submitting, GenerationStatus::Queued]);
        } elseif (in_array($statusFilter, ['processing', 'succeeded', 'failed'], true)) {
            $query->where('status', $statusFilter);
        } else {
            $statusFilter = 'all';
        }

        if ($search !== '') {
            $query->where('prompt', 'like', "%{$search}%");
        }

        $paginated = $query->paginate(12)->withQueryString();

        // Refresh up to 3 active items on page load in case webhooks were delayed.
        $synced = 0;
        foreach ($paginated->items() as $generation) {
            if ($synced >= 3) {
                break;
            }
            if ($generation->status->isActive() && $generation->pixelforge_id !== null) {
                $submissionService->syncFromProviderIfStale($generation);
                $generation->refresh();
                $synced++;
            }
        }

        $paginated->setCollection(
            $paginated->getCollection()->map(
                fn (Generation $generation): array => GenerationPresenter::toArray($generation)
            )
        );

        return Inertia::render('History', [
            'generations' => $paginated,
            'filters' => [
                'status' => $statusFilter,
                'search' => $search,
            ],
        ]);
    }
}
