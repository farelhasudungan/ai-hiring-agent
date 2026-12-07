<?php

namespace App\Services\Intake\Data;

/**
 * A candidate document in the common shape every intake adapter must produce.
 *
 * A document either has a stored file, already extracted text, or a remote
 * source URL that still has to be downloaded.
 */
final readonly class NormalizedCandidateDocument
{
    public function __construct(
        public string $fileName,
        public ?string $originName,
        public ?string $storedPath,
        public ?string $mimeType,
        public ?int $sizeBytes,
        public ?string $contentHash,
        public string $type = 'resume',
        public ?string $parsedText = null,
        public ?string $sourceUrl = null,
    ) {}
}
