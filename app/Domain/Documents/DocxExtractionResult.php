<?php

namespace App\Domain\Documents;

readonly class DocxExtractionResult
{
    /**
     * @param  array<string, mixed>  $documentMetadata
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, int>  $stats
     */
    public function __construct(
        public array $documentMetadata,
        public array $blocks,
        public array $stats,
    ) {}
}