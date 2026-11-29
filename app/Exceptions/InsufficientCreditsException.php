<?php

namespace App\Exceptions;

use App\Support\Money;
use RuntimeException;

class InsufficientCreditsException extends RuntimeException
{
    public function __construct(
        public readonly int $requiredNanodollars,
        public readonly int $availableNanodollars,
    ) {
        parent::__construct(sprintf(
            'Insufficient credits. Up to %s required, %s available.',
            Money::toDisplayUsd($requiredNanodollars, 2),
            Money::toDisplayUsd($availableNanodollars, 2),
        ));
    }
}
