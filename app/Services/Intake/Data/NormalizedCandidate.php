<?php

namespace App\Services\Intake\Data;

/**
 * One candidate produced by an intake adapter, with every document that belongs to them.
 */
final readonly class NormalizedCandidate
{
    /**
     * @param  string  $source  Stored as the application source, e.g. pdf or sheet.
     * @param  string  $label  Human readable origin used in the activity log.
     * @param  string  $dedupHash  Identifies the candidate within a job; must equal the content hash of the first document.
     * @param  list<NormalizedCandidateDocument>  $documents
     */
    public function __construct(
        public string $source,
        public string $label,
        public string $dedupHash,
        public array $documents,
        public ?string $fullName = null,
        public ?string $email = null,
    ) {}
}
