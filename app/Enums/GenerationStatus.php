<?php

namespace App\Enums;

enum GenerationStatus: string
{
    case Submitting = 'submitting';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    /**
     * Monotonic rank used to guarantee out-of-order events never move state backwards.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Submitting => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed => 3,
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }

    public function isActive(): bool
    {
        return ! $this->isTerminal();
    }

    public function canTransitionTo(self $next): bool
    {
        if ($this->isTerminal()) {
            return false;
        }

        if ($this === $next) {
            return false;
        }

        return $next->rank() >= $this->rank();
    }

    /**
     * Normalize status reported by the UI ("queued", "processing", "succeeded", "failed").
     */
    public function displayStatus(): string
    {
        return $this === self::Submitting ? self::Queued->value : $this->value;
    }
}
