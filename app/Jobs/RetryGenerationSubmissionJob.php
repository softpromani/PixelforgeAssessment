<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Services\GenerationSubmissionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RetryGenerationSubmissionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $generationId,
    ) {}

    public function handle(GenerationSubmissionService $submissionService): void
    {
        $generation = Generation::query()->find($this->generationId);

        if ($generation === null || $generation->isTerminal() || $generation->pixelforge_id !== null) {
            return;
        }

        $submissionService->attemptProviderSubmission($generation);
    }
}
