<?php

namespace App\Domain\Inspection;

use App\Domain\Inspection\DocumentStructureAnalyzer;

readonly class AnalyzedDocumentStructure
{
    /**
     * @param  array<string, array{
     *     code: string,
     *     title: string,
     *     heading_text: ?string,
     *     heading_block_order: ?int,
     *     title_block_order: ?int,
     *     heading_blocks: list<array<string, mixed>>,
     *     blocks: list<array<string, mixed>>,
     *     subsections: array<string, array{
     *         code: string,
     *         letter: string,
     *         title: string,
     *         heading_block: array<string, mixed>,
     *         blocks: list<array<string, mixed>>
     *     }>,
     *     detection_source: string,
     *     numbering_style: ?string,
     *     is_ambiguous: bool
     * }>  $sections
     * @param  list<string>  $sectionOrder
     * @param  list<array<string, mixed>>  $tocBlocks
     * @param  list<array{block_order: int, text: string, reason: string}>  $ignoredHeadingCandidates
     * @param  list<array<string, mixed>>  $bodyParagraphBlocks
     * @param  list<array<string, mixed>>  $headerBlocks
     * @param  list<array<string, mixed>>  $footerBlocks
     * @param  list<string>  $warnings
     */
    public function __construct(
        public array $sections,
        public array $sectionOrder,
        public array $tocBlocks,
        public array $ignoredHeadingCandidates,
        public array $bodyParagraphBlocks,
        public array $headerBlocks,
        public array $footerBlocks,
        public array $warnings,
        public int $coverGroupCount,
    ) {}

    public function hasSection(string $code): bool
    {
        return isset($this->sections[$code]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSection(string $code): ?array
    {
        return $this->sections[$code] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSubsection(string $sectionCode, string $letter): ?array
    {
        $section = $this->sections[$sectionCode] ?? null;

        if ($section === null) {
            return null;
        }

        return $section['subsections'][strtoupper($letter)] ?? null;
    }

    public function isOutOfOrder(string $code): bool
    {
        $canonicalIndex = array_search($code, DocumentStructureAnalyzer::CANONICAL_ORDER, true);
        $actualPosition = array_search($code, $this->sectionOrder, true);

        if ($canonicalIndex === false || $actualPosition === false) {
            return false;
        }

        for ($i = 0; $i < $actualPosition; $i++) {
            $previousCode = $this->sectionOrder[$i];
            $previousCanonicalIndex = array_search($previousCode, DocumentStructureAnalyzer::CANONICAL_ORDER, true);

            if ($previousCanonicalIndex !== false && $previousCanonicalIndex > $canonicalIndex) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSummaryArray(): array
    {
        $subsectionSummary = [];

        foreach ($this->sections as $code => $section) {
            if ($section['subsections'] !== []) {
                $subsectionSummary[$code] = array_keys($section['subsections']);
            }
        }

        return [
            'section_order' => $this->sectionOrder,
            'detected_sections' => array_keys($this->sections),
            'subsections' => $subsectionSummary,
            'cover_group_count' => $this->coverGroupCount,
            'toc_blocks_count' => count($this->tocBlocks),
            'ignored_heading_candidates_count' => count($this->ignoredHeadingCandidates),
            'body_paragraph_count' => count($this->bodyParagraphBlocks),
            'warnings' => $this->warnings,
        ];
    }
}