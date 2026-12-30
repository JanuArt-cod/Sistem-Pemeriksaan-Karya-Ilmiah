<?php

namespace App\Domain\Inspection;

use App\Enums\DocumentBlockType;
use App\Models\InspectionRule;

class InspectionRuleEvaluatorContext
{
    /**
     * @var array<int, array<string, mixed>>
     */
    public readonly array $blockFormatsByOrder;

    /**
     * @var array<int, bool>
     */
    public readonly array $tocBlockOrders;

    /**
     * @var array<int, string>
     */
    public readonly array $sectionCodeByBlockOrder;

    /**
     * @var array<int, array{code: string, title: string}>
     */
    public readonly array $subsectionByBlockOrder;

    public readonly bool $formatAlignmentVerified;

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $docxMetadata
     */
    public function __construct(
        public readonly array $blocks,
        public readonly AnalyzedDocumentStructure $structure,
        public readonly array $docxMetadata = [],
    ) {
        [$formatMap, $aligned] = self::buildBlockFormatMap($blocks, $docxMetadata);
        $this->blockFormatsByOrder = $formatMap;
        $this->formatAlignmentVerified = $aligned;

        $tocOrders = [];
        foreach ($structure->tocBlocks as $tocBlock) {
            $tocOrders[(int) ($tocBlock['block_order'] ?? 0)] = true;
        }
        $this->tocBlockOrders = $tocOrders;

        $sectionMap = [];
        $subsectionMap = [];
        foreach ($structure->sections as $sectionCode => $section) {
            foreach ($section['blocks'] ?? [] as $sectionBlock) {
                $order = (int) ($sectionBlock['block_order'] ?? 0);
                if ($order > 0) {
                    $sectionMap[$order] = (string) $sectionCode;
                }
            }

            foreach ($section['subsections'] ?? [] as $subsection) {
                $subInfo = [
                    'code' => (string) ($subsection['code'] ?? ''),
                    'title' => (string) ($subsection['title'] ?? ''),
                ];

                foreach ($subsection['blocks'] ?? [] as $subBlock) {
                    $order = (int) ($subBlock['block_order'] ?? 0);
                    if ($order > 0) {
                        $subsectionMap[$order] = $subInfo;
                    }
                }
            }
        }
        $this->sectionCodeByBlockOrder = $sectionMap;
        $this->subsectionByBlockOrder = $subsectionMap;
    }

    /**
     * @param  list<array<string, mixed>>  $rawBlocks
     * @param  array<string, mixed>  $docxMetadata
     */
    public static function fromBlocks(
        array $rawBlocks,
        array $docxMetadata = [],
        ?AnalyzedDocumentStructure $structure = null
    ): self {
        $normalized = [];

        foreach ($rawBlocks as $block) {
            $type = $block['block_type'] ?? DocumentBlockType::Other->value;
            $normalized[] = [
                'block_order' => (int) ($block['block_order'] ?? 0),
                'block_type' => $type instanceof DocumentBlockType ? $type->value : (string) $type,
                'section_code' => $block['section_code'] ?? null,
                'section_title' => $block['section_title'] ?? null,
                'subsection_code' => $block['subsection_code'] ?? null,
                'subsection_title' => $block['subsection_title'] ?? null,
                'paragraph_code' => $block['paragraph_code'] ?? null,
                'text_content' => $block['text_content'] ?? null,
                'style_name' => $block['style_name'] ?? null,
                'format_metadata' => is_array($block['format_metadata'] ?? null) ? $block['format_metadata'] : [],
                'page_number' => isset($block['page_number']) ? (int) $block['page_number'] : null,
            ];
        }

        usort(
            $normalized,
            static fn (array $a, array $b): int => $a['block_order'] <=> $b['block_order']
        );

        $resolvedStructure = $structure ?? (new DocumentStructureAnalyzer())->analyze($normalized);

        return new self($normalized, $resolvedStructure, $docxMetadata);
    }

    public function hasDetailedDocxMetadata(): bool
    {
        return $this->docxMetadata !== [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function sections(): array
    {
        $sections = $this->docxMetadata['sections'] ?? [];

        return is_array($sections) ? array_values($sections) : [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function headerFooterParts(): array
    {
        $parts = $this->docxMetadata['header_footer_parts'] ?? [];

        return is_array($parts) ? $parts : [];
    }

    /**
     * @param  array<string, mixed>  $block
     */
    public function isTocBlock(array $block): bool
    {
        return isset($this->tocBlockOrders[(int) ($block['block_order'] ?? 0)]);
    }

    public function sectionCodeForBlockOrder(int $blockOrder): ?string
    {
        return $this->sectionCodeByBlockOrder[$blockOrder] ?? null;
    }

    /**
     * @return array{code: string, title: string}|null
     */
    public function subsectionForBlockOrder(int $blockOrder): ?array
    {
        return $this->subsectionByBlockOrder[$blockOrder] ?? null;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    public function formatForBlock(array $block): array
    {
        $order = (int) ($block['block_order'] ?? 0);

        if (isset($this->blockFormatsByOrder[$order])) {
            return $this->blockFormatsByOrder[$order];
        }

        return is_array($block['format_metadata'] ?? null) ? $block['format_metadata'] : [];
    }

    /**
     * Mengambil blok paragraf/heading non-kosong di luar TOC untuk evaluasi format.
     *
     * @param  list<string>  $excludedSections
     * @param  list<string>|null  $onlySections
     * @return list<array<string, mixed>>
     */
    public function textBlocksForFormat(
        bool $includeHeadings = false,
        array $excludedSections = [],
        ?array $onlySections = null
    ): array {
        $allowedTypes = $includeHeadings
            ? [DocumentBlockType::Paragraph->value, DocumentBlockType::Heading->value]
            : [DocumentBlockType::Paragraph->value];

        $filtered = [];

        foreach ($this->blocks as $block) {
            if (! in_array($block['block_type'], $allowedTypes, true)) {
                continue;
            }

            if (trim((string) ($block['text_content'] ?? '')) === '') {
                continue;
            }

            if ($this->isTocBlock($block)) {
                continue;
            }

            $sectionCode = $this->sectionCodeForBlockOrder((int) $block['block_order']);

            if ($onlySections !== null && ($sectionCode === null || ! in_array($sectionCode, $onlySections, true))) {
                continue;
            }

            if ($sectionCode !== null && in_array($sectionCode, $excludedSections, true)) {
                continue;
            }

            $filtered[] = $block;
        }

        return $filtered;
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @param  array<string, mixed>|null  $block
     * @return array<string, mixed>
     */
    public function makeFinding(
        InspectionRule $rule,
        string $message,
        array $evidence = [],
        ?array $block = null,
        ?string $sectionCode = null,
        ?string $subsectionCode = null,
        ?string $suggestion = null
    ): array {
        $blockOrder = $block !== null ? (int) ($block['block_order'] ?? 0) : null;
        $resolvedSection = $sectionCode ?? ($blockOrder !== null ? $this->sectionCodeForBlockOrder($blockOrder) : null);
        $subInfo = $blockOrder !== null ? $this->subsectionForBlockOrder($blockOrder) : null;
        $resolvedSubsection = $subsectionCode ?? ($subInfo['code'] ?? null);
        $paragraphCode = $block !== null ? ($block['paragraph_code'] ?? null) : null;
        $excerpt = $block !== null ? self::excerpt((string) ($block['text_content'] ?? '')) : null;

        return [
            'rule_code' => $rule->rule_code,
            'severity' => $rule->severity?->value ?? (string) ($rule->severity ?? 'medium'),
            'location_label' => self::buildLocationLabel($resolvedSection, $resolvedSubsection, $paragraphCode),
            'section_code' => $resolvedSection,
            'subsection_code' => $resolvedSubsection,
            'paragraph_code' => $paragraphCode,
            'block_order' => $blockOrder,
            'page_number' => null,
            'excerpt' => $excerpt,
            'message' => $message,
            'suggestion' => $suggestion ?? ($rule->suggestion_template ?: null),
            'evidence' => $evidence,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $findings
     * @return list<array<string, mixed>>
     */
    public static function limitFindings(array $findings, int $limit = 20): array
    {
        return array_slice(array_values($findings), 0, max(1, $limit));
    }

    public static function buildLocationLabel(?string $sectionCode, ?string $subsectionCode, ?string $paragraphCode): string
    {
        $parts = array_values(array_filter([
            $sectionCode,
            $subsectionCode,
            $paragraphCode,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== ''));

        return $parts !== [] ? implode(' / ', $parts) : 'Dokumen';
    }

    public static function excerpt(string $text, int $maxLength = 160): ?string
    {
        $singleLine = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($singleLine === '') {
            return null;
        }

        if (mb_strlen($singleLine, 'UTF-8') <= $maxLength) {
            return $singleLine;
        }

        return rtrim(mb_substr($singleLine, 0, $maxLength - 1, 'UTF-8')).'…';
    }

    /**
     * Memetakan blok body non-kosong ke paragraph_formats dari DocxFormatMetadataReader
     * hanya ketika teks ternormalisasinya benar-benar cocok agar tidak salah pasangan.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $docxMetadata
     * @return array{0: array<int, array<string, mixed>>, 1: bool}
     */
    private static function buildBlockFormatMap(array $blocks, array $docxMetadata): array
    {
        $paragraphFormats = $docxMetadata['paragraph_formats'] ?? null;

        if (! is_array($paragraphFormats) || $paragraphFormats === []) {
            return [[], false];
        }

        $map = [];
        $sequence = 0;
        $matched = 0;
        $total = 0;

        foreach ($blocks as $block) {
            $type = (string) ($block['block_type'] ?? '');

            if ($type !== DocumentBlockType::Heading->value && $type !== DocumentBlockType::Paragraph->value) {
                continue;
            }

            $text = self::normalizeComparableText((string) ($block['text_content'] ?? ''));

            if ($text === '') {
                continue;
            }

            $sequence++;
            $total++;
            $entry = $paragraphFormats[$sequence] ?? null;

            if (! is_array($entry)) {
                continue;
            }

            $entryText = self::normalizeComparableText((string) ($entry['text'] ?? ''));

            if ($entryText !== '' && $entryText === $text) {
                $map[(int) $block['block_order']] = $entry;
                $matched++;
            }
        }

        return [$map, $total > 0 && $matched === $total];
    }

    private static function normalizeComparableText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }
}