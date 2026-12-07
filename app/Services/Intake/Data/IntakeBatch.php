<?php

namespace App\Services\Intake\Data;

/**
 * Result of an adapter run: normalized candidates plus the inputs that were rejected.
 */
final readonly class IntakeBatch
{
    /**
     * @param  list<NormalizedCandidate>  $candidates
     * @param  list<string>  $rejected  Human readable reasons, one per rejected input.
     */
    public function __construct(
        public array $candidates,
        public array $rejected = [],
    ) {}
}
