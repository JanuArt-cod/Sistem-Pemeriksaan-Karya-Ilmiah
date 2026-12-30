<?php

namespace App\Domain\Inspection;

use App\Enums\InspectionRuleCheckMethod;
use App\Models\InspectionRule;

class FormatRuleEvaluator
{
    /**
     * @var list<string>
     */
    public const SUPPORTED_RULE_CODES = [
        'FMT-001',
        'FMT-002',
        'FMT-003',
        'FMT-004',
        'FMT-005',
        'FMT-006',
        'FMT-007',
        'FMT-008',
        'FMT-009',
        'FMT-010',
        'FMT-011',
        'FMT-012',
        'FMT-013',
    ];

    /**
     * Kata hubung/depan Bahasa Indonesia yang lazim huruf kecil pada Title Case.
     *
     * @var list<string>
     */
    private const TITLE_CONNECTORS = [
        'dan', 'atau', 'di', 'ke', 'dari', 'yang', 'untuk', 'pada',
        'dengan', 'saat', 'dalam', 'bagi', 'oleh', 'tentang', 'terhadap',
        'serta', 'sebagai', 'terkait', 'antar', 'hingga', 'sampai',
    ];

    private const MAX_FINDINGS = 20;

    public function supports(string $ruleCode): bool
    {
        return in_array(strtoupper(trim($ruleCode)), self::SUPPORTED_RULE_CODES, true);
    }

    public function evaluate(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $code = strtoupper(trim((string) $rule->rule_code));
        $method = $rule->check_method;

        if ($method === InspectionRuleCheckMethod::Manual && ! in_array($code, ['FMT-012', 'FMT-013'], true)) {
            return RuleEvaluationResult::needsHumanReview(
                "Aturan {$code} dikonfigurasi untuk verifikasi manual pembimbing.",
                ['rule_code' => $code, 'reason' => 'manual_check_method']
            );
        }

        return match ($code) {
            'FMT-001' => $this->evaluatePageSize($rule, $context),
            'FMT-002' => $this->evaluateFontFamily($rule, $context),
            'FMT-003' => $this->evaluateBodyFontSize($rule, $context),
            'FMT-004' => $this->evaluateMargin($rule, $context, 'margin_top_cm', 'atas', 4.0),
            'FMT-005' => $this->evaluateMargin($rule, $context, 'margin_left_cm', 'kiri', 4.0),
            'FMT-006' => $this->evaluateMargin($rule, $context, 'margin_bottom_cm', 'bawah', 3.0),
            'FMT-007' => $this->evaluateMargin($rule, $context, 'margin_right_cm', 'kanan', 3.0),
            'FMT-008' => $this->evaluateLineSpacing($rule, $context),
            'FMT-009' => $this->evaluateFirstLineIndent($rule, $context),
            'FMT-010' => $this->evaluateBabHeadings($rule, $context),
            'FMT-011' => $this->evaluateSubsectionHeadings($rule, $context),
            'FMT-012' => $this->evaluateManualPhysicalCover($rule),
            'FMT-013' => $this->evaluateManualPhysicalPaper($rule),
            default => RuleEvaluationResult::error(
                "Evaluator format belum mendukung kode aturan {$code}.",
                ['rule_code' => $code]
            ),
        };
    }

    private function evaluatePageSize(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $sections = $context->sections();

        if ($sections === []) {
            return RuleEvaluationResult::needsHumanReview(
                'Metadata ukuran halaman DOCX (w:pgSz) tidak tersedia untuk diperiksa secara otomatis.',
                ['rule_code' => $rule->rule_code, 'reason' => 'missing_section_metadata']
            );
        }

        $params = $this->params($rule);
        $expectedWidth = $this->floatParam($params, 'page_width_cm', 21.0);
        $expectedHeight = $this->floatParam($params, 'page_height_cm', 29.7);
        $tolerance = $this->floatParam($params, 'tolerance_cm', 0.25);

        $findings = [];
        $unresolved = 0;

        foreach ($sections as $section) {
            $index = (int) ($section['section_index'] ?? 0);
            $width = $section['page_width_cm'] ?? null;
            $height = $section['page_height_cm'] ?? null;
            $orientation = (string) ($section['orientation'] ?? 'portrait');

            if (! is_numeric($width) || ! is_numeric($height)) {
                $unresolved++;
                continue;
            }

            $actualW = (float) $width;
            $actualH = (float) $height;
            $matchesPortrait = abs($actualW - $expectedWidth) <= $tolerance
                && abs($actualH - $expectedHeight) <= $tolerance;

            if (! $matchesPortrait) {
                $isLandscapeA4 = abs($actualW - $expectedHeight) <= $tolerance
                    && abs($actualH - $expectedWidth) <= $tolerance;

                $detail = $isLandscapeA4
                    ? "Section {$index} memakai ukuran A4 orientasi {$orientation} ({$actualW} × {$actualH} cm), sedangkan standar dokumen adalah portrait ({$expectedWidth} × {$expectedHeight} cm)."
                    : "Section {$index} berukuran {$actualW} × {$actualH} cm (orientasi {$orientation}), tidak sesuai A4 ({$expectedWidth} × {$expectedHeight} cm ±{$tolerance} cm).";

                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: $detail,
                    evidence: [
                        'section_index' => $index,
                        'actual_width_cm' => $actualW,
                        'actual_height_cm' => $actualH,
                        'orientation' => $orientation,
                        'expected_width_cm' => $expectedWidth,
                        'expected_height_cm' => $expectedHeight,
                        'tolerance_cm' => $tolerance,
                    ],
                    sectionCode: "SECTION-{$index}",
                    suggestion: 'Atur ukuran kertas menjadi A4 (21 × 29,7 cm) orientasi Portrait pada Page Setup Word.'
                );
            }
        }

        $meta = [
            'sections_checked' => count($sections),
            'unresolved_sections' => $unresolved,
            'expected_width_cm' => $expectedWidth,
            'expected_height_cm' => $expectedHeight,
            'tolerance_cm' => $tolerance,
            'total_mismatches' => count($findings),
        ];

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                "Ditemukan ".count($findings)." section dengan ukuran halaman tidak sesuai A4 (21 × 29,7 cm).",
                InspectionRuleEvaluatorContext::limitFindings($findings, self::MAX_FINDINGS),
                $meta
            );
        }

        if ($unresolved > 0) {
            return RuleEvaluationResult::needsHumanReview(
                "Ukuran halaman tidak terbaca lengkap pada {$unresolved} section; perlu verifikasi manual.",
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            'Seluruh section menggunakan ukuran halaman A4 (21 × 29,7 cm).',
            $meta
        );
    }

    private function evaluateFontFamily(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $blocks = $context->textBlocksForFormat(includeHeadings: true);

        if ($blocks === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ada blok teks isi di luar Daftar Isi untuk pemeriksaan jenis font.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $params = $this->params($rule);
        // Mendukung key "expected_font" maupun "expected" (default dikoreksi menjadi Times New Roman).
        $expectedFont = $this->stringParam(
            $params,
            'expected_font',
            $this->stringParam($params, 'expected', 'Times New Roman')
        );
        $strictLiteral = array_key_exists('strict_literal', $params)
            ? $this->boolParam($params, 'strict_literal', true)
            : $this->boolParam($params, 'literal_match', true);

        $findings = [];
        $checked = 0;
        $unresolved = 0;
        $detectedFonts = [];

        foreach ($blocks as $block) {
            $format = $context->formatForBlock($block);
            $rawSeen = $format['font_names_seen'] ?? [];
            $fonts = [];

            if (is_array($rawSeen) && $rawSeen !== []) {
                $fonts = array_values(array_filter(array_map('strval', $rawSeen), static fn (string $f): bool => trim($f) !== ''));
            } elseif (isset($format['font_name']) && trim((string) $format['font_name']) !== '') {
                $fonts = [trim((string) $format['font_name'])];
            }

            if ($fonts === []) {
                $unresolved++;
                continue;
            }

            $checked++;
            $mismatched = [];

            foreach ($fonts as $font) {
                $detectedFonts[$font] = ($detectedFonts[$font] ?? 0) + 1;
                $matches = $strictLiteral
                    ? (trim($font) === trim($expectedFont))
                    : (mb_strtolower(trim($font), 'UTF-8') === mb_strtolower(trim($expectedFont), 'UTF-8'));

                if (! $matches) {
                    $mismatched[] = $font;
                }
            }

            if ($mismatched !== []) {
                $fontList = implode(', ', array_unique($mismatched));
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: "Jenis font terdeteksi \"{$fontList}\", tidak cocok dengan ketentuan juknis \"{$expectedFont}\".",
                    evidence: [
                        'actual_fonts' => array_values(array_unique($mismatched)),
                        'expected_font' => $expectedFont,
                        'strict_literal' => $strictLiteral,
                    ],
                    block: $block,
                    suggestion: "Ubah jenis font teks menjadi \"{$expectedFont}\" secara konsisten di seluruh bagian yang diperiksa."
                );
            }
        }

        arsort($detectedFonts);

        $meta = [
            'expected_font' => $expectedFont,
            'strict_literal' => $strictLiteral,
            'checked_blocks' => $checked,
            'unresolved_blocks' => $unresolved,
            'total_mismatches' => count($findings),
            'detected_fonts_summary' => array_slice($detectedFonts, 0, 10, true),
            'format_alignment_verified' => $context->formatAlignmentVerified,
        ];

        if ($checked === 0) {
            return RuleEvaluationResult::needsHumanReview(
                'Metadata jenis font tidak dapat dipastikan dari XML dokumen; perlu verifikasi manual.',
                $meta
            );
        }

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                "Ditemukan ".count($findings)." blok dengan jenis font tidak cocok secara literal terhadap \"{$expectedFont}\".",
                InspectionRuleEvaluatorContext::limitFindings($findings, self::MAX_FINDINGS),
                $meta
            );
        }

        if ($unresolved > 0) {
            return RuleEvaluationResult::needsHumanReview(
                "Seluruh {$checked} blok yang terbaca cocok, namun {$unresolved} blok tidak memiliki metadata font eksplisit.",
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            "Seluruh {$checked} blok teks yang diperiksa cocok dengan aturan literal font \"{$expectedFont}\".",
            $meta
        );
    }

    private function evaluateBodyFontSize(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $params = $this->params($rule);
        $expectedSize = $this->floatParam($params, 'font_size_pt', 12.0);
        $tolerance = $this->floatParam($params, 'tolerance_pt', 0.1);
        $excludedSections = $this->stringListParam(
            $params,
            'excluded_sections',
            ['COVER', 'HALAMAN-JUDUL', 'DAFTAR-ISI', 'DAFTAR-GAMBAR', 'DAFTAR-TABEL']
        );

        $blocks = $context->textBlocksForFormat(
            includeHeadings: false,
            excludedSections: $excludedSections
        );

        if ($blocks === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ada paragraf isi di luar cover/halaman judul/daftar untuk pemeriksaan ukuran font.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $findings = [];
        $checked = 0;
        $unresolved = 0;
        $detectedSizes = [];

        foreach ($blocks as $block) {
            $format = $context->formatForBlock($block);
            $rawSeen = $format['font_sizes_seen'] ?? [];
            $sizes = [];

            if (is_array($rawSeen) && $rawSeen !== []) {
                foreach ($rawSeen as $sz) {
                    if (is_numeric($sz)) {
                        $sizes[] = (float) $sz;
                    }
                }
            } elseif (isset($format['font_size_pt']) && is_numeric($format['font_size_pt'])) {
                $sizes[] = (float) $format['font_size_pt'];
            }

            if ($sizes === []) {
                $unresolved++;
                continue;
            }

            $checked++;
            $mismatched = [];

            foreach (array_unique($sizes) as $sz) {
                $key = rtrim(rtrim(number_format($sz, 1, '.', ''), '0'), '.');
                $detectedSizes[$key] = ($detectedSizes[$key] ?? 0) + 1;

                if (abs($sz - $expectedSize) > $tolerance) {
                    $mismatched[] = $sz;
                }
            }

            if ($mismatched !== []) {
                $sizeList = implode(', ', array_map(static fn (float $s): string => "{$s} pt", $mismatched));
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: "Ukuran font isi terdeteksi {$sizeList}, seharusnya {$expectedSize} pt.",
                    evidence: [
                        'actual_sizes_pt' => $mismatched,
                        'expected_size_pt' => $expectedSize,
                        'tolerance_pt' => $tolerance,
                    ],
                    block: $block,
                    suggestion: "Ubah ukuran font paragraf isi menjadi {$expectedSize} pt (ukuran 14 pt hanya berlaku untuk judul cover)."
                );
            }
        }

        arsort($detectedSizes);

        $meta = [
            'expected_size_pt' => $expectedSize,
            'tolerance_pt' => $tolerance,
            'excluded_sections' => $excludedSections,
            'checked_blocks' => $checked,
            'unresolved_blocks' => $unresolved,
            'total_mismatches' => count($findings),
            'detected_sizes_summary' => array_slice($detectedSizes, 0, 10, true),
            'format_alignment_verified' => $context->formatAlignmentVerified,
        ];

        if ($checked === 0) {
            return RuleEvaluationResult::needsHumanReview(
                'Metadata ukuran font isi tidak dapat dipastikan dari XML dokumen; perlu verifikasi manual.',
                $meta
            );
        }

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                "Ditemukan ".count($findings)." paragraf isi dengan ukuran font tidak sesuai {$expectedSize} pt.",
                InspectionRuleEvaluatorContext::limitFindings($findings, self::MAX_FINDINGS),
                $meta
            );
        }

        if ($unresolved > 0) {
            return RuleEvaluationResult::needsHumanReview(
                "Seluruh {$checked} paragraf yang terbaca berukuran {$expectedSize} pt, namun {$unresolved} paragraf tidak memiliki metadata ukuran eksplisit.",
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            "Seluruh {$checked} paragraf isi yang diperiksa menggunakan ukuran font {$expectedSize} pt.",
            $meta
        );
    }

    private function evaluateMargin(
        InspectionRule $rule,
        InspectionRuleEvaluatorContext $context,
        string $field,
        string $label,
        float $defaultCm
    ): RuleEvaluationResult {
        $sections = $context->sections();

        if ($sections === []) {
            return RuleEvaluationResult::needsHumanReview(
                "Metadata margin {$label} DOCX (w:pgMar) tidak tersedia untuk diperiksa secara otomatis.",
                ['rule_code' => $rule->rule_code, 'reason' => 'missing_section_metadata']
            );
        }

        $params = $this->params($rule);
        $expectedCm = $this->floatParam($params, 'expected_cm', $this->floatParam($params, $field, $defaultCm));
        $toleranceCm = $this->floatParam($params, 'tolerance_cm', 0.15);

        $findings = [];
        $unresolved = 0;

        foreach ($sections as $section) {
            $index = (int) ($section['section_index'] ?? 0);
            $actual = $section[$field] ?? null;

            if (! is_numeric($actual)) {
                $unresolved++;
                continue;
            }

            $actualCm = (float) $actual;

            if (abs($actualCm - $expectedCm) > $toleranceCm) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: "Margin {$label} pada Section {$index} adalah {$actualCm} cm, seharusnya {$expectedCm} cm (±{$toleranceCm} cm).",
                    evidence: [
                        'section_index' => $index,
                        'field' => $field,
                        'actual_cm' => $actualCm,
                        'expected_cm' => $expectedCm,
                        'tolerance_cm' => $toleranceCm,
                    ],
                    sectionCode: "SECTION-{$index}",
                    suggestion: "Atur margin {$label} pada Page Setup → Margins menjadi {$expectedCm} cm untuk semua section."
                );
            }
        }

        $meta = [
            'field' => $field,
            'expected_cm' => $expectedCm,
            'tolerance_cm' => $toleranceCm,
            'sections_checked' => count($sections),
            'unresolved_sections' => $unresolved,
            'total_mismatches' => count($findings),
        ];

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                "Ditemukan ".count($findings)." section dengan margin {$label} tidak sesuai {$expectedCm} cm.",
                InspectionRuleEvaluatorContext::limitFindings($findings, self::MAX_FINDINGS),
                $meta
            );
        }

        if ($unresolved > 0) {
            return RuleEvaluationResult::needsHumanReview(
                "Margin {$label} tidak terbaca lengkap pada {$unresolved} section; perlu verifikasi manual.",
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            "Margin {$label} pada seluruh section sesuai {$expectedCm} cm.",
            $meta
        );
    }

    private function evaluateLineSpacing(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $params = $this->params($rule);
        $expectedSpacing = $this->floatParam($params, 'line_spacing', 1.5);
        $tolerance = $this->floatParam($params, 'tolerance', 0.08);
        $allowSingleForCaptions = $this->boolParam($params, 'allow_single_for_captions', true);
        $targetSections = $this->stringListParam(
            $params,
            'target_sections',
            ['KATA-PENGANTAR', 'BAB-I', 'BAB-II', 'BAB-III', 'BAB-IV']
        );

        $blocks = $context->textBlocksForFormat(
            includeHeadings: false,
            onlySections: $targetSections
        );

        if ($blocks === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ada paragraf isi pada Kata Pengantar atau BAB I–IV untuk pemeriksaan spasi.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $findings = [];
        $checked = 0;
        $unresolved = 0;
        $captionSkipped = 0;

        foreach ($blocks as $block) {
            $text = trim((string) ($block['text_content'] ?? ''));
            $format = $context->formatForBlock($block);
            $rawSpacing = $format['line_spacing'] ?? null;
            $spacingRule = strtolower((string) ($format['line_spacing_rule'] ?? 'auto'));

            if (! is_numeric($rawSpacing)) {
                $unresolved++;
                continue;
            }

            $spacingValue = (float) $rawSpacing;

            if (in_array($spacingRule, ['exact', 'atleast'], true)) {
                $fontSize = $format['font_size_pt'] ?? null;

                if (! is_numeric($fontSize) || (float) $fontSize <= 0) {
                    $unresolved++;
                    continue;
                }

                $effectiveMultiplier = round($spacingValue / (float) $fontSize, 2);
            } else {
                $effectiveMultiplier = $spacingValue;
            }

            $isLongCaption = $allowSingleForCaptions
                && preg_match('/^(Gambar|Tabel)\s+\d+/iu', $text) === 1
                && (mb_strlen($text, 'UTF-8') >= 80 || str_contains($text, "\n"));

            if ($isLongCaption && abs($effectiveMultiplier - 1.0) <= $tolerance) {
                $captionSkipped++;
                continue;
            }

            $checked++;

            if (abs($effectiveMultiplier - $expectedSpacing) > $tolerance) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: "Spasi baris terdeteksi {$effectiveMultiplier} (rule: {$spacingRule}), seharusnya {$expectedSpacing}.",
                    evidence: [
                        'actual_line_spacing' => $effectiveMultiplier,
                        'raw_line_spacing' => $spacingValue,
                        'line_spacing_rule' => $spacingRule,
                        'expected_line_spacing' => $expectedSpacing,
                        'tolerance' => $tolerance,
                    ],
                    block: $block,
                    suggestion: "Atur Line Spacing paragraf isi menjadi {$expectedSpacing} lines (spasi tunggal hanya diperbolehkan untuk nama BAB/judul tabel/judul gambar yang lebih dari dua baris)."
                );
            }
        }

        $meta = [
            'expected_line_spacing' => $expectedSpacing,
            'tolerance' => $tolerance,
            'target_sections' => $targetSections,
            'checked_blocks' => $checked,
            'unresolved_blocks' => $unresolved,
            'caption_exceptions' => $captionSkipped,
            'total_mismatches' => count($findings),
            'format_alignment_verified' => $context->formatAlignmentVerified,
        ];

        if ($checked === 0 && $captionSkipped === 0) {
            return RuleEvaluationResult::needsHumanReview(
                'Properti spasi baris (w:spacing) tidak tercantum eksplisit pada XML dokumen; perlu verifikasi manual.',
                $meta
            );
        }

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                "Ditemukan ".count($findings)." paragraf isi dengan spasi tidak sesuai {$expectedSpacing}.",
                InspectionRuleEvaluatorContext::limitFindings($findings, self::MAX_FINDINGS),
                $meta
            );
        }

        if ($unresolved > 0) {
            return RuleEvaluationResult::needsHumanReview(
                "Seluruh {$checked} paragraf yang terbaca berspasi {$expectedSpacing}, namun {$unresolved} paragraf tidak memiliki properti spasi eksplisit.",
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            "Seluruh {$checked} paragraf isi yang diperiksa menggunakan spasi {$expectedSpacing}.",
            $meta
        );
    }

    private function evaluateFirstLineIndent(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $params = $this->params($rule);
        $minCm = $this->floatParam($params, 'min_cm', 0.75);
        $maxCm = $this->floatParam($params, 'max_cm', 1.6);
        $targetSections = $this->stringListParam(
            $params,
            'target_sections',
            ['KATA-PENGANTAR', 'BAB-I', 'BAB-II', 'BAB-III', 'BAB-IV']
        );

        $blocks = $context->textBlocksForFormat(
            includeHeadings: false,
            onlySections: $targetSections
        );

        $findings = [];
        $checked = 0;
        $charUnitReview = 0;
        $skipped = 0;

        foreach ($blocks as $block) {
            $text = trim((string) ($block['text_content'] ?? ''));

            if (! $this->isNarrativeParagraphForIndent($text)) {
                $skipped++;
                continue;
            }

            $format = $context->formatForBlock($block);
            $firstLineCm = $format['indent_first_line_cm'] ?? null;
            $firstLineChars = $format['indent_first_line_chars'] ?? null;

            if (! is_numeric($firstLineCm) && is_numeric($firstLineChars) && (float) $firstLineChars > 0) {
                $charUnitReview++;
                continue;
            }

            $checked++;
            $actualCm = is_numeric($firstLineCm) ? (float) $firstLineCm : 0.0;

            if ($actualCm < $minCm || $actualCm > $maxCm) {
                $label = $actualCm > 0 ? "{$actualCm} cm" : 'tidak ada (0 cm)';
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: "First line indent paragraf narasi adalah {$label} (rentang toleransi {$minCm}–{$maxCm} cm untuk ketukan keenam).",
                    evidence: [
                        'actual_first_line_cm' => $actualCm,
                        'min_cm' => $minCm,
                        'max_cm' => $maxCm,
                    ],
                    block: $block,
                    suggestion: 'Gunakan Paragraph → Special: First line (bukan spasi manual) pada awal paragraf narasi sesuai ketentuan ketukan keenam pedoman.'
                );
            }
        }

        $meta = [
            'min_cm' => $minCm,
            'max_cm' => $maxCm,
            'target_sections' => $targetSections,
            'checked_blocks' => $checked,
            'skipped_non_narrative_blocks' => $skipped,
            'char_unit_review_blocks' => $charUnitReview,
            'total_mismatches' => count($findings),
            'note' => 'Konversi satuan ketukan keenam ke cm memakai rentang toleransi konfigurasi karena pedoman tidak menyebutkan nilai cm pasti.',
        ];

        if ($checked === 0 && $charUnitReview === 0) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ditemukan paragraf narasi panjang pada Kata Pengantar atau BAB I–IV untuk pemeriksaan first line indent.',
                $meta
            );
        }

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                "Ditemukan ".count($findings)." paragraf narasi tanpa first line indent yang sesuai ({$minCm}–{$maxCm} cm).",
                InspectionRuleEvaluatorContext::limitFindings($findings, self::MAX_FINDINGS),
                $meta
            );
        }

        if ($charUnitReview > 0) {
            return RuleEvaluationResult::needsHumanReview(
                "Terdapat {$charUnitReview} paragraf dengan indentasi satuan karakter (firstLineChars); konversi lebar ketukan perlu verifikasi pembimbing.",
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            "Seluruh {$checked} paragraf narasi yang diperiksa memiliki first line indent dalam rentang {$minCm}–{$maxCm} cm.",
            $meta
        );
    }

    private function evaluateBabHeadings(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $babSections = [];

        foreach ($context->structure->sections as $code => $section) {
            if (str_starts_with((string) $code, 'BAB-')) {
                $babSections[(string) $code] = $section;
            }
        }

        if ($babSections === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ada judul BAB yang terdeteksi untuk pemeriksaan format heading BAB (ketiadaan BAB diperiksa di aturan STR-012 s.d. STR-015).',
                ['rule_code' => $rule->rule_code]
            );
        }

        $findings = [];
        $checked = 0;
        $unresolved = 0;

        foreach ($babSections as $code => $section) {
            if (($section['numbering_style'] ?? null) === 'arabic') {
                $firstHeading = $section['heading_blocks'][0] ?? null;
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: "Penomoran {$code} menggunakan angka Arab, seharusnya angka Romawi (misalnya BAB I, BAB II, BAB III, BAB IV).",
                    evidence: ['numbering_style' => 'arabic', 'section_code' => $code],
                    block: is_array($firstHeading) ? $firstHeading : null,
                    sectionCode: $code,
                    suggestion: 'Ubah nomor BAB menjadi angka Romawi besar (I, II, III, IV).'
                );
            }

            foreach ($section['heading_blocks'] ?? [] as $headingBlock) {
                $text = trim((string) ($headingBlock['text_content'] ?? ''));

                if ($text === '') {
                    continue;
                }

                $checked++;
                $format = $context->formatForBlock($headingBlock);
                $issues = [];

                $isAllCaps = preg_match('/\p{L}/u', $text) === 1 && mb_strtoupper($text, 'UTF-8') === $text;
                if (! $isAllCaps) {
                    $issues[] = 'belum seluruhnya huruf kapital';
                }

                if (array_key_exists('all_runs_bold', $format) || array_key_exists('bold', $format)) {
                    $isBold = array_key_exists('all_runs_bold', $format)
                        ? (bool) $format['all_runs_bold']
                        : (bool) $format['bold'];

                    if (! $isBold) {
                        $issues[] = 'belum seluruhnya cetak tebal (bold)';
                    }
                } else {
                    $unresolved++;
                }

                $alignment = isset($format['alignment']) ? strtolower((string) $format['alignment']) : null;
                if ($alignment !== null) {
                    if ($alignment !== 'center') {
                        $issues[] = "perataan teks '{$alignment}' (seharusnya center)";
                    }
                } elseif ($context->hasDetailedDocxMetadata()) {
                    $issues[] = 'perataan teks belum diatur ke center';
                } else {
                    $unresolved++;
                }

                if ($issues !== []) {
                    $findings[] = $context->makeFinding(
                        rule: $rule,
                        message: "Format judul {$code} (\"{$text}\") belum sesuai: ".implode('; ', $issues).'.',
                        evidence: [
                            'is_all_caps' => $isAllCaps,
                            'bold' => $format['all_runs_bold'] ?? $format['bold'] ?? null,
                            'alignment' => $alignment,
                            'issues' => $issues,
                        ],
                        block: $headingBlock,
                        sectionCode: $code,
                        suggestion: 'Ubah judul BAB menjadi huruf kapital penuh, cetak tebal (Bold), dan rata tengah (Center).'
                    );
                }
            }
        }

        $meta = [
            'bab_sections_checked' => array_keys($babSections),
            'heading_blocks_checked' => $checked,
            'unresolved_checks' => $unresolved,
            'total_mismatches' => count($findings),
        ];

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                "Ditemukan ".count($findings)." ketidaksesuaian format pada judul BAB.",
                InspectionRuleEvaluatorContext::limitFindings($findings, self::MAX_FINDINGS),
                $meta
            );
        }

        if ($unresolved > 0) {
            return RuleEvaluationResult::needsHumanReview(
                'Sebagian atribut bold/perataan judul BAB tidak tersedia untuk diverifikasi otomatis.',
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            "Seluruh judul BAB ({$checked} blok) berhuruf kapital penuh, bold, dan rata tengah.",
            $meta
        );
    }

    private function evaluateSubsectionHeadings(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $findings = [];
        $checked = 0;
        $unresolved = 0;

        foreach ($context->structure->sections as $sectionCode => $section) {
            if (! str_starts_with((string) $sectionCode, 'BAB-')) {
                continue;
            }

            foreach ($section['subsections'] ?? [] as $subsection) {
                $headingBlock = $subsection['heading_block'] ?? null;

                if (! is_array($headingBlock)) {
                    continue;
                }

                $text = trim((string) ($headingBlock['text_content'] ?? ''));
                $title = trim((string) ($subsection['title'] ?? ''));
                $subCode = (string) ($subsection['code'] ?? '');

                if ($text === '') {
                    continue;
                }

                $checked++;
                $format = $context->formatForBlock($headingBlock);
                $issues = [];

                if (! $this->hasValidTitleCapitalization($title)) {
                    $issues[] = 'kapitalisasi judul subbab belum tepat';
                }

                if (array_key_exists('all_runs_bold', $format) || array_key_exists('bold', $format)) {
                    $isBold = array_key_exists('all_runs_bold', $format)
                        ? (bool) $format['all_runs_bold']
                        : (bool) $format['bold'];

                    if (! $isBold) {
                        $issues[] = 'belum seluruhnya cetak tebal (bold)';
                    }
                } else {
                    $unresolved++;
                }

                $alignment = isset($format['alignment']) ? strtolower((string) $format['alignment']) : null;
                if ($alignment !== null && ! in_array($alignment, ['left', 'start'], true)) {
                    $issues[] = "perataan teks '{$alignment}' (seharusnya left)";
                }

                if ($issues !== []) {
                    $findings[] = $context->makeFinding(
                        rule: $rule,
                        message: "Format subbab {$subCode} (\"{$text}\") belum sesuai: ".implode('; ', $issues).'.',
                        evidence: [
                            'title' => $title,
                            'bold' => $format['all_runs_bold'] ?? $format['bold'] ?? null,
                            'alignment' => $alignment,
                            'issues' => $issues,
                        ],
                        block: $headingBlock,
                        sectionCode: (string) $sectionCode,
                        subsectionCode: $subCode,
                        suggestion: 'Gunakan kapitalisasi judul yang rapi, cetak tebal (Bold), dan rata kiri (Align Left) untuk judul subbab.'
                    );
                }
            }
        }

        if ($checked === 0) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ada subbab (A., B., …) yang terdeteksi di dalam BAB untuk pemeriksaan format subbab.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $meta = [
            'subsections_checked' => $checked,
            'unresolved_checks' => $unresolved,
            'total_mismatches' => count($findings),
        ];

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                "Ditemukan ".count($findings)." subbab dengan format belum sesuai ketentuan (kapitalisasi, bold, rata kiri).",
                InspectionRuleEvaluatorContext::limitFindings($findings, self::MAX_FINDINGS),
                $meta
            );
        }

        if ($unresolved > 0) {
            return RuleEvaluationResult::needsHumanReview(
                'Sebagian atribut bold subbab tidak tersedia untuk diverifikasi otomatis.',
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            "Seluruh {$checked} subbab yang terdeteksi menggunakan kapitalisasi tepat, bold, dan rata kiri.",
            $meta
        );
    }

    private function evaluateManualPhysicalCover(InspectionRule $rule): RuleEvaluationResult
    {
        return RuleEvaluationResult::needsHumanReview(
            'Jenis dan warna hard cover fisik (hijau tosca untuk OTKP, kuning untuk TKJ) tidak dapat diperiksa dari file DOCX; wajib diverifikasi manual oleh pembimbing.',
            [
                'rule_code' => $rule->rule_code,
                'verification_type' => 'manual_physical_check',
                'expected_cover' => [
                    'OTKP' => 'Hard cover hijau tosca',
                    'TKJ' => 'Hard cover kuning',
                ],
                'note' => 'Pemetaan otomatis kelas/program ke warna cover belum dikunci (keputusan O-006).',
            ]
        );
    }

    private function evaluateManualPhysicalPaper(InspectionRule $rule): RuleEvaluationResult
    {
        return RuleEvaluationResult::needsHumanReview(
            'Jenis dan berat kertas fisik (HVS putih 70/80 gram) tidak dapat dipastikan dari file DOCX; hanya ukuran halaman yang diperiksa otomatis pada aturan FMT-001.',
            [
                'rule_code' => $rule->rule_code,
                'verification_type' => 'manual_physical_check',
                'expected_paper' => 'HVS putih 70/80 gram',
            ]
        );
    }

    private function isNarrativeParagraphForIndent(string $text): bool
    {
        if (mb_strlen($text, 'UTF-8') < 60) {
            return false;
        }

        $words = preg_split('/\s+/u', $text) ?: [];
        if (count($words) < 8) {
            return false;
        }

        if (preg_match('/^(Gambar|Tabel)\s+\d+/iu', $text) === 1) {
            return false;
        }

        if (preg_match('/^(?:\d+[.)]|[a-z][.)]|[-•–*])\s+/iu', $text) === 1) {
            return false;
        }

        if (str_ends_with($text, ':') || str_contains($text, ' | ')) {
            return false;
        }

        return true;
    }

    private function hasValidTitleCapitalization(string $title): bool
    {
        if ($title === '') {
            return false;
        }

        if (preg_match('/^\p{Ll}/u', $title) === 1) {
            return false;
        }

        $words = preg_split('/\s+/u', $title) ?: [];
        $contentWords = 0;
        $lowercaseStarts = 0;

        foreach ($words as $index => $word) {
            $cleaned = trim($word, " \t.,:;()[]\"'“”‘’/");
            if ($cleaned === '' || preg_match('/^\p{L}/u', $cleaned) !== 1) {
                continue;
            }

            $lower = mb_strtolower($cleaned, 'UTF-8');
            if ($index > 0 && in_array($lower, self::TITLE_CONNECTORS, true)) {
                continue;
            }

            $contentWords++;
            if (preg_match('/^\p{Ll}/u', $cleaned) === 1) {
                $lowercaseStarts++;
            }
        }

        return $contentWords === 0 || ($lowercaseStarts / $contentWords) <= 0.5;
    }

    /**
     * @return array<string, mixed>
     */
    private function params(InspectionRule $rule): array
    {
        return is_array($rule->parameters) ? $rule->parameters : [];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function floatParam(array $params, string $key, float $default): float
    {
        return isset($params[$key]) && is_numeric($params[$key]) ? (float) $params[$key] : $default;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function boolParam(array $params, string $key, bool $default): bool
    {
        return array_key_exists($key, $params) ? (bool) $params[$key] : $default;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function stringParam(array $params, string $key, string $default): string
    {
        return isset($params[$key]) && is_string($params[$key]) && trim($params[$key]) !== ''
            ? trim($params[$key])
            : $default;
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $default
     * @return list<string>
     */
    private function stringListParam(array $params, string $key, array $default): array
    {
        if (! isset($params[$key]) || ! is_array($params[$key])) {
            return $default;
        }

        return array_values(array_filter(
            array_map(static fn (mixed $v): string => trim((string) $v), $params[$key]),
            static fn (string $v): bool => $v !== ''
        ));
    }
}