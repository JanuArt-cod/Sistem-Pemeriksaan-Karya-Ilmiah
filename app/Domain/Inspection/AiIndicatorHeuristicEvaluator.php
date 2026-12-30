<?php

namespace App\Domain\Inspection;

use App\Enums\DocumentBlockType;
use App\Models\InspectionRule;

/**
 * Evaluator heuristik terbatas untuk kategori terpisah `ai_indicator`.
 *
 * Batas tegas:
 * - Tidak menghasilkan skor, persentase, atau probabilitas kepastian.
 * - Tidak menyatakan atau menyimpulkan siswa menggunakan AI.
 * - Seluruh item berstatus `needs_human_review`, severity `info`,
 *   `is_ai_indicator = true`, dan `include_in_pdf_default = false`.
 */
class AiIndicatorHeuristicEvaluator
{
    /**
     * @var list<string>
     */
    public const SUPPORTED_RULE_CODES = [
        'AI-001',
        'AI-002',
        'AI-003',
        'AI-004',
    ];

    public const STANDARD_DISCLAIMER = 'Indikator heuristik terbatas untuk membantu peninjauan pembimbing. Pola yang muncul dapat berasal dari gaya penulisan formal, template pedoman sekolah, atau penyusunan manual, dan bukan bukti penggunaan AI.';

    /**
     * Bagian pribadi, administratif, template kata pengantar, daftar, dan lampiran
     * dikecualikan agar tidak menimbulkan false positive atau memproses data pribadi.
     *
     * @var list<string>
     */
    private const EXCLUDED_SECTIONS = [
        'COVER',
        'HALAMAN-JUDUL',
        'LEMBAR-PERSETUJUAN',
        'LEMBAR-PENGESAHAN',
        'RIWAYAT-HIDUP',
        'IDENTITAS-SEKOLAH',
        'IDENTITAS-TEMPAT-PKL',
        'KATA-PENGANTAR',
        'DAFTAR-GAMBAR',
        'DAFTAR-TABEL',
        'DAFTAR-ISI',
        'DAFTAR-PUSTAKA',
        'LAMPIRAN',
    ];

    /**
     * @var list<string>
     */
    private const STOPWORDS = [
        'yang', 'dan', 'atau', 'dari', 'pada', 'dalam', 'untuk', 'dengan', 'sebagai',
        'adalah', 'merupakan', 'oleh', 'ini', 'itu', 'juga', 'serta', 'dapat', 'akan',
        'telah', 'sudah', 'karena', 'tidak', 'bukan', 'agar', 'supaya', 'saat', 'selama',
        'bagi', 'bahwa', 'antara', 'seperti', 'lebih', 'kurang', 'secara', 'tersebut',
        'hingga', 'sampai', 'setelah', 'sebelum', 'melalui', 'tentang', 'terhadap',
        'kepada', 'di', 'ke', 'nya', 'pun', 'lah', 'kah', 'ia', 'kami', 'saya', 'kita',
        'mereka', 'ada', 'bisa', 'harus', 'hal', 'para', 'satu', 'dua', 'tiga',
    ];

    /**
     * Frasa wajar milik pedoman PKL yang diabaikan dari deteksi repetisi n-gram.
     *
     * @var list<string>
     */
    private const IGNORED_BOILERPLATE_PHRASES = [
        'praktik kerja lapangan',
        'praktik kerja lapang',
        'smk bina insan mandiri',
        'teknik komputer dan jaringan',
        'otomatisasi dan tata kelola perkantoran',
        'manajemen perkantoran dan layanan bisnis',
        'teknik jaringan komputer dan telekomunikasi',
        'kompetensi keahlian',
        'program keahlian',
        'pembimbing sekolah dan pembimbing',
        'tempat praktik kerja',
    ];

    /**
     * Frasa transisi/penutup generik yang sering perlu ditinjau bila muncul berlebihan.
     *
     * @var list<string>
     */
    private const GENERIC_TEMPLATE_PHRASES = [
        'secara keseluruhan',
        'di era digital',
        'seiring dengan perkembangan zaman',
        'seiring perkembangan zaman',
        'tidak hanya itu',
        'hal ini menunjukkan bahwa',
        'hal ini membuktikan bahwa',
        'dengan demikian dapat disimpulkan',
        'dengan demikian dapat dikatakan',
        'berperan penting dalam',
        'memainkan peran penting',
        'memiliki peran yang sangat penting',
        'sangat penting untuk diperhatikan',
        'perlu diketahui bahwa',
        'memberikan dampak yang signifikan',
        'langkah yang sangat penting',
        'dalam konteks ini',
        'di sisi lain',
        'selain itu perlu',
        'oleh karena itu penting',
        'pada dasarnya',
        'secara umum dapat dikatakan',
    ];

    public function supports(string $ruleCode): bool
    {
        return in_array(strtoupper(trim($ruleCode)), self::SUPPORTED_RULE_CODES, true);
    }

    public function evaluate(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $code = strtoupper(trim((string) $rule->rule_code));

        return match ($code) {
            'AI-001' => $this->evaluateRepeatedPhrases($rule, $context),
            'AI-002' => $this->evaluateSentenceLengthUniformity($rule, $context),
            'AI-003' => $this->evaluateGenericTemplatePhrases($rule, $context),
            'AI-004' => $this->evaluateRepeatedParagraphOpenings($rule, $context),
            default => RuleEvaluationResult::notApplicable(
                "Aturan {$code} bukan cakupan evaluator heuristik indikasi AI.",
                [
                    'source_type' => 'ai_heuristic',
                    'is_ai_indicator' => true,
                    'include_in_pdf_default' => false,
                    'reason' => 'not_supported_by_ai_heuristic_evaluator',
                    'rule_code' => $code,
                ]
            ),
        };
    }

    /**
     * AI-001: Repetisi frasa (n-gram) yang persis sama di beberapa paragraf berbeda.
     */
    private function evaluateRepeatedPhrases(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $params = $this->params($rule);
        $phraseLength = max(4, min(8, (int) ($params['phrase_length'] ?? 5)));
        $minParagraphs = max(2, (int) ($params['min_paragraphs'] ?? 3));
        $minWordsPerParagraph = max(8, (int) ($params['min_paragraph_words'] ?? 12));

        $paragraphs = $this->narrativeParagraphs($context, $minWordsPerParagraph);
        if (count($paragraphs) < $minParagraphs) {
            return RuleEvaluationResult::notApplicable(
                "Jumlah paragraf naratif belum cukup untuk memeriksa repetisi frasa (minimal {$minParagraphs} paragraf).",
                $this->baseMetadata([
                    'paragraphs_checked' => count($paragraphs),
                    'min_paragraphs_required' => $minParagraphs,
                ])
            );
        }

        /** @var array<string, array{block_orders: array<int, true>, first_block: array<string, mixed>, tokens: list<string>}> $occurrences */
        $occurrences = [];

        foreach ($paragraphs as $block) {
            $blockOrder = (int) $block['block_order'];
            $tokens = $this->tokenizeForPhrases((string) ($block['text_content'] ?? ''));
            $tokenCount = count($tokens);

            if ($tokenCount < $phraseLength) {
                continue;
            }

            $seenInBlock = [];
            for ($i = 0; $i <= $tokenCount - $phraseLength; $i++) {
                $slice = array_slice($tokens, $i, $phraseLength);
                $phrase = implode(' ', $slice);

                if (isset($seenInBlock[$phrase])) {
                    continue;
                }
                $seenInBlock[$phrase] = true;

                if (! $this->isMeaningfulPhrase($slice, $phrase)) {
                    continue;
                }

                if (! isset($occurrences[$phrase])) {
                    $occurrences[$phrase] = [
                        'block_orders' => [],
                        'first_block' => $block,
                        'tokens' => $slice,
                    ];
                }

                $occurrences[$phrase]['block_orders'][$blockOrder] = true;
            }
        }

        $candidates = [];
        foreach ($occurrences as $phrase => $info) {
            $orders = array_keys($info['block_orders']);
            sort($orders);

            if (count($orders) >= $minParagraphs) {
                $candidates[] = [
                    'phrase' => $phrase,
                    'block_orders' => $orders,
                    'count' => count($orders),
                    'first_block' => $info['first_block'],
                    'tokens' => $info['tokens'],
                ];
            }
        }

        if ($candidates === []) {
            return RuleEvaluationResult::passed(
                'Tidak ditemukan repetisi frasa lintas paragraf pada ambang heuristik terbatas yang diperiksa.',
                $this->baseMetadata([
                    'paragraphs_checked' => count($paragraphs),
                    'phrase_length' => $phraseLength,
                    'min_paragraphs_required' => $minParagraphs,
                ])
            );
        }

        usort($candidates, static function (array $a, array $b): int {
            return ($b['count'] <=> $a['count']) ?: strcmp($a['phrase'], $b['phrase']);
        });

        $deduplicated = $this->deduplicateOverlappingPhrases($candidates);
        $indicators = [];

        foreach (array_slice($deduplicated, 0, 10) as $item) {
            $count = $item['count'];
            $phrase = $item['phrase'];

            $indicators[] = $this->makeIndicator(
                rule: $rule,
                context: $context,
                message: "Frasa \"{$phrase}\" muncul berulang pada {$count} paragraf berbeda.",
                evidence: [
                    'pattern' => 'repeated_cross_paragraph_phrase',
                    'phrase' => $phrase,
                    'paragraph_count' => $count,
                    'block_orders' => $item['block_orders'],
                ],
                block: $item['first_block'],
                suggestion: 'Tinjau apakah pengulangan frasa ini berasal dari salin-tempel internal atau template standar. Sarankan variasi redaksi bila diperlukan.',
            );
        }

        return RuleEvaluationResult::needsHumanReview(
            'Terdeteksi '.count($deduplicated).' pola repetisi frasa lintas paragraf untuk ditinjau pembimbing.',
            $this->baseMetadata([
                'paragraphs_checked' => count($paragraphs),
                'phrase_length' => $phraseLength,
                'min_paragraphs_required' => $minParagraphs,
                'repeated_phrase_count' => count($deduplicated),
                'indicators' => $indicators,
            ])
        );
    }

    /**
     * AI-002: Keseragaman panjang kalimat yang sempit (dilaporkan dalam satuan kata).
     */
    private function evaluateSentenceLengthUniformity(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $params = $this->params($rule);
        $minSentences = max(8, (int) ($params['min_sentences'] ?? 10));
        $minMeanWords = max(8.0, (float) ($params['min_mean_words'] ?? 10.0));
        $maxStdDevWords = max(0.5, (float) ($params['max_std_dev_words'] ?? 2.5));
        $maxRangeWords = max(2, (int) ($params['max_range_words'] ?? 8));

        $paragraphs = $this->narrativeParagraphs($context, 8);
        $lengths = [];
        $firstBlock = $paragraphs[0] ?? null;

        foreach ($paragraphs as $block) {
            foreach ($this->splitSentences((string) ($block['text_content'] ?? '')) as $sentence) {
                $wordCount = $this->countWords($sentence);
                if ($wordCount >= 4) {
                    $lengths[] = $wordCount;
                }
            }
        }

        $count = count($lengths);
        if ($count < $minSentences) {
            return RuleEvaluationResult::notApplicable(
                "Jumlah kalimat naratif belum cukup untuk evaluasi keseragaman panjang kalimat (minimal {$minSentences} kalimat).",
                $this->baseMetadata([
                    'sentence_count' => $count,
                    'min_sentences_required' => $minSentences,
                ])
            );
        }

        $minWords = min($lengths);
        $maxWords = max($lengths);
        $rangeWords = $maxWords - $minWords;
        $meanWords = array_sum($lengths) / $count;

        $varianceSum = 0.0;
        foreach ($lengths as $len) {
            $varianceSum += ($len - $meanWords) ** 2;
        }
        $stdDevWords = sqrt($varianceSum / $count);

        $metrics = [
            'sentence_count' => $count,
            'min_words' => $minWords,
            'max_words' => $maxWords,
            'range_words' => $rangeWords,
            'mean_words' => round($meanWords, 2),
            'std_dev_words' => round($stdDevWords, 2),
            'threshold_max_std_dev_words' => $maxStdDevWords,
            'threshold_max_range_words' => $maxRangeWords,
        ];

        $isUniform = $meanWords >= $minMeanWords
            && $stdDevWords <= $maxStdDevWords
            && $rangeWords <= $maxRangeWords;

        if (! $isUniform) {
            return RuleEvaluationResult::passed(
                "Sebaran panjang kalimat masih bervariasi ({$minWords}–{$maxWords} kata pada {$count} kalimat).",
                $this->baseMetadata($metrics)
            );
        }

        $meanText = number_format(round($meanWords, 2), 2, ',', '.');
        $stdText = number_format(round($stdDevWords, 2), 2, ',', '.');

        $indicator = $this->makeIndicator(
            rule: $rule,
            context: $context,
            message: "Panjang {$count} kalimat naratif cukup seragam: rentang {$minWords}–{$maxWords} kata (rata-rata {$meanText} kata, deviasi {$stdText} kata).",
            evidence: array_merge(['pattern' => 'uniform_sentence_length'], $metrics),
            block: $firstBlock,
            suggestion: 'Baca kembali variasi struktur kalimat di BAB I–IV; keseragaman panjang kalimat dapat terjadi wajar akibat penulisan ringkas atau penyuntingan ketat.',
        );

        return RuleEvaluationResult::needsHumanReview(
            "Terdeteksi pola panjang kalimat yang cukup seragam ({$minWords}–{$maxWords} kata, satuan kata) untuk ditinjau pembimbing.",
            $this->baseMetadata(array_merge($metrics, [
                'indicators' => [$indicator],
            ]))
        );
    }

    /**
     * AI-003: Pengulangan frasa transisi/penutup generik bergaya template.
     */
    private function evaluateGenericTemplatePhrases(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $params = $this->params($rule);
        $minTotalHits = max(2, (int) ($params['min_total_occurrences'] ?? 4));
        $minDistinctPhrases = max(1, (int) ($params['min_distinct_phrases'] ?? 2));
        $minSinglePhraseParagraphs = max(2, (int) ($params['min_single_phrase_paragraphs'] ?? 3));

        $paragraphs = $this->narrativeParagraphs($context, 8);
        if (count($paragraphs) < 2) {
            return RuleEvaluationResult::notApplicable(
                'Jumlah paragraf naratif belum cukup untuk memeriksa pengulangan frasa transisi generik.',
                $this->baseMetadata(['paragraphs_checked' => count($paragraphs)])
            );
        }

        $matchedPhrases = [];
        $totalHits = 0;
        $indicators = [];

        foreach ($paragraphs as $block) {
            $cleaned = $this->stripUrlsAndEmails((string) ($block['text_content'] ?? ''));

            foreach (self::GENERIC_TEMPLATE_PHRASES as $phrase) {
                $hitCount = preg_match_all(
                    '/(?<![\p{L}\p{N}])'.preg_quote($phrase, '/').'(?![\p{L}\p{N}])/iu',
                    $cleaned,
                    $matches
                );

                if (! is_int($hitCount) || $hitCount === 0) {
                    continue;
                }

                $totalHits += $hitCount;

                if (! isset($matchedPhrases[$phrase])) {
                    $matchedPhrases[$phrase] = [
                        'total_hits' => 0,
                        'block_orders' => [],
                        'first_block' => $block,
                    ];
                }

                $matchedPhrases[$phrase]['total_hits'] += $hitCount;
                $matchedPhrases[$phrase]['block_orders'][(int) $block['block_order']] = true;
            }
        }

        $distinctCount = count($matchedPhrases);
        $maxParagraphSpread = 0;
        foreach ($matchedPhrases as $info) {
            $spread = count($info['block_orders']);
            if ($spread > $maxParagraphSpread) {
                $maxParagraphSpread = $spread;
            }
        }

        $shouldFlag = ($totalHits >= $minTotalHits && $distinctCount >= $minDistinctPhrases)
            || $maxParagraphSpread >= $minSinglePhraseParagraphs;

        $summaryCounts = [];
        foreach ($matchedPhrases as $phrase => $info) {
            $summaryCounts[$phrase] = [
                'occurrences' => $info['total_hits'],
                'paragraph_count' => count($info['block_orders']),
            ];
        }

        if (! $shouldFlag) {
            return RuleEvaluationResult::passed(
                'Tidak ditemukan pengulangan frasa transisi generik yang melebihi ambang heuristik terbatas.',
                $this->baseMetadata([
                    'paragraphs_checked' => count($paragraphs),
                    'total_occurrences' => $totalHits,
                    'distinct_phrases' => $distinctCount,
                    'matched_phrases' => $summaryCounts,
                ])
            );
        }

        foreach (array_slice($matchedPhrases, 0, 10, true) as $phrase => $info) {
            $orders = array_keys($info['block_orders']);
            sort($orders);
            $occ = $info['total_hits'];
            $pCount = count($orders);

            $indicators[] = $this->makeIndicator(
                rule: $rule,
                context: $context,
                message: "Frasa transisi generik \"{$phrase}\" muncul {$occ} kali pada {$pCount} paragraf.",
                evidence: [
                    'pattern' => 'repeated_generic_template_phrase',
                    'phrase' => $phrase,
                    'occurrences' => $occ,
                    'paragraph_count' => $pCount,
                    'block_orders' => $orders,
                ],
                block: $info['first_block'],
                suggestion: 'Periksa apakah paragraf tetap memuat rincian kegiatan nyata tempat PKL, bukan kalimat pengantar yang terlalu umum.',
            );
        }

        return RuleEvaluationResult::needsHumanReview(
            "Terdeteksi {$totalHits} kemunculan frasa transisi generik ({$distinctCount} jenis frasa) untuk ditinjau pembimbing.",
            $this->baseMetadata([
                'paragraphs_checked' => count($paragraphs),
                'total_occurrences' => $totalHits,
                'distinct_phrases' => $distinctCount,
                'matched_phrases' => $summaryCounts,
                'indicators' => $indicators,
            ])
        );
    }

    /**
     * AI-004: Pola pembuka paragraf (2 kata awal) yang identik di beberapa paragraf.
     */
    private function evaluateRepeatedParagraphOpenings(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $params = $this->params($rule);
        $minRepeatedOpenings = max(3, (int) ($params['min_repeated_openings'] ?? 3));
        $minWordsPerParagraph = max(12, (int) ($params['min_paragraph_words'] ?? 15));

        $paragraphs = $this->narrativeParagraphs($context, $minWordsPerParagraph);
        if (count($paragraphs) < $minRepeatedOpenings) {
            return RuleEvaluationResult::notApplicable(
                "Jumlah paragraf naratif belum cukup untuk memeriksa pola pembuka paragraf (minimal {$minRepeatedOpenings} paragraf).",
                $this->baseMetadata([
                    'paragraphs_checked' => count($paragraphs),
                    'min_repeated_openings' => $minRepeatedOpenings,
                ])
            );
        }

        /** @var array<string, array{block_orders: list<int>, first_block: array<string, mixed>}> $openings */
        $openings = [];

        foreach ($paragraphs as $block) {
            $tokens = $this->tokenizeForPhrases((string) ($block['text_content'] ?? ''));
            if (count($tokens) < 3) {
                continue;
            }

            $first = $tokens[0];
            $second = $tokens[1];

            // Lewati awalan nama badan usaha/instansi umum
            if (in_array($first, ['pt', 'cv', 'ud', 'smk', 'bab'], true)) {
                continue;
            }

            $opening = $first.' '.$second;
            if (mb_strlen($opening, 'UTF-8') < 6) {
                continue;
            }

            if (! isset($openings[$opening])) {
                $openings[$opening] = [
                    'block_orders' => [],
                    'first_block' => $block,
                ];
            }

            $openings[$opening]['block_orders'][] = (int) $block['block_order'];
        }

        $repeated = array_filter(
            $openings,
            static fn (array $info): bool => count($info['block_orders']) >= $minRepeatedOpenings
        );

        if ($repeated === []) {
            return RuleEvaluationResult::passed(
                'Tidak ditemukan pengulangan pembuka paragraf identik pada ambang heuristik terbatas yang diperiksa.',
                $this->baseMetadata([
                    'paragraphs_checked' => count($paragraphs),
                    'min_repeated_openings' => $minRepeatedOpenings,
                ])
            );
        }

        uasort($repeated, static fn (array $a, array $b): int => count($b['block_orders']) <=> count($a['block_orders']));

        $indicators = [];
        foreach (array_slice($repeated, 0, 10, true) as $opening => $info) {
            $count = count($info['block_orders']);

            $indicators[] = $this->makeIndicator(
                rule: $rule,
                context: $context,
                message: "{$count} paragraf naratif diawali dua kata yang sama: \"{$opening}\".",
                evidence: [
                    'pattern' => 'repeated_paragraph_opening',
                    'opening_phrase' => $opening,
                    'paragraph_count' => $count,
                    'block_orders' => $info['block_orders'],
                ],
                block: $info['first_block'],
                suggestion: 'Variasikan kalimat pembuka antarparagraf bila dirasa terlalu seragam.',
            );
        }

        return RuleEvaluationResult::needsHumanReview(
            'Terdeteksi '.count($repeated).' pola pembuka paragraf berulang untuk ditinjau pembimbing.',
            $this->baseMetadata([
                'paragraphs_checked' => count($paragraphs),
                'min_repeated_openings' => $minRepeatedOpenings,
                'repeated_openings_count' => count($repeated),
                'indicators' => $indicators,
            ])
        );
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @param  array<string, mixed>|null  $block
     * @return array<string, mixed>
     */
    private function makeIndicator(
        InspectionRule $rule,
        InspectionRuleEvaluatorContext $context,
        string $message,
        array $evidence,
        ?array $block = null,
        ?string $suggestion = null,
    ): array {
        $evidence['source_type'] = 'ai_heuristic';
        $evidence['is_ai_indicator'] = true;
        $evidence['include_in_pdf_default'] = false;

        $item = $context->makeFinding(
            rule: $rule,
            message: $message,
            evidence: $evidence,
            block: $block,
            suggestion: $suggestion,
        );

        $item['category'] = 'ai_indicator';
        $item['source_type'] = 'ai_heuristic';
        $item['severity'] = 'info';
        $item['is_ai_indicator'] = true;
        $item['include_in_pdf_default'] = false;

        return $item;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function baseMetadata(array $extra = []): array
    {
        return array_merge([
            'source_type' => 'ai_heuristic',
            'category' => 'ai_indicator',
            'is_ai_indicator' => true,
            'include_in_pdf_default' => false,
            'disclaimer' => self::STANDARD_DISCLAIMER,
        ], $extra);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function narrativeParagraphs(InspectionRuleEvaluatorContext $context, int $minWords): array
    {
        $filtered = [];

        foreach ($context->blocks as $block) {
            if ($block['block_type'] !== DocumentBlockType::Paragraph->value) {
                continue;
            }

            if ($context->isTocBlock($block)) {
                continue;
            }

            $sectionCode = $context->sectionCodeForBlockOrder((int) $block['block_order']);
            if ($sectionCode !== null && in_array($sectionCode, self::EXCLUDED_SECTIONS, true)) {
                continue;
            }

            $text = trim((string) ($block['text_content'] ?? ''));
            if ($text === '' || $this->isCaptionOrListLead($text)) {
                continue;
            }

            if ($this->countWords($this->stripUrlsAndEmails($text)) < $minWords) {
                continue;
            }

            $filtered[] = $block;
        }

        return $filtered;
    }

    /**
     * @param  list<string>  $tokens
     */
    private function isMeaningfulPhrase(array $tokens, string $phrase): bool
    {
        foreach (self::IGNORED_BOILERPLATE_PHRASES as $ignored) {
            if (str_contains($phrase, $ignored)) {
                return false;
            }
        }

        $nonStopwords = 0;
        foreach ($tokens as $token) {
            if (preg_match('/^\d+$/', $token) === 1) {
                continue;
            }

            if (mb_strlen($token, 'UTF-8') >= 3 && ! in_array($token, self::STOPWORDS, true)) {
                $nonStopwords++;
            }
        }

        return $nonStopwords >= 2;
    }

    /**
     * Mengurangi duplikasi jendela n-gram yang beririsan pada kumpulan paragraf yang sama.
     *
     * @param  list<array{phrase: string, block_orders: list<int>, count: int, first_block: array<string, mixed>, tokens: list<string>}>  $candidates
     * @return list<array{phrase: string, block_orders: list<int>, count: int, first_block: array<string, mixed>, tokens: list<string>}>
     */
    private function deduplicateOverlappingPhrases(array $candidates): array
    {
        $accepted = [];

        foreach ($candidates as $candidate) {
            $isOverlapping = false;

            foreach ($accepted as $existing) {
                if ($existing['block_orders'] !== $candidate['block_orders']) {
                    continue;
                }

                $sharedTokens = count(array_intersect($existing['tokens'], $candidate['tokens']));
                if ($sharedTokens >= 3) {
                    $isOverlapping = true;
                    break;
                }
            }

            if (! $isOverlapping) {
                $accepted[] = $candidate;
            }
        }

        return $accepted;
    }

    /**
     * @return list<string>
     */
    private function tokenizeForPhrases(string $text): array
    {
        $cleaned = mb_strtolower($this->stripUrlsAndEmails($text), 'UTF-8');
        $parts = preg_split('/[^\p{L}\p{N}-]+/u', $cleaned) ?: [];
        $tokens = [];

        foreach ($parts as $part) {
            $token = trim($part, '-');
            if ($token !== '') {
                $tokens[] = $token;
            }
        }

        return $tokens;
    }

    /**
     * @return list<string>
     */
    private function splitSentences(string $text): array
    {
        $cleaned = trim($this->stripUrlsAndEmails($text));
        if ($cleaned === '') {
            return [];
        }

        // Lindungi singkatan umum agar tidak dianggap akhir kalimat
        $protected = preg_replace(
            '/\b(dkk|dsb|dll|dst|hlm|no|jl|dr|prof|bpk|pt|cv|ud|s\.pd|s\.kom|s\.t|s\.e|m\.m|s\.d)\./iu',
            '$1__DOT__',
            $cleaned
        ) ?? $cleaned;

        $parts = preg_split('/(?<=[.!?])\s+/u', $protected) ?: [];
        $sentences = [];

        foreach ($parts as $part) {
            $restored = trim(str_replace('__DOT__', '.', $part));
            if ($restored !== '') {
                $sentences[] = $restored;
            }
        }

        return $sentences;
    }

    private function stripUrlsAndEmails(string $text): string
    {
        $text = preg_replace('/https?:\/\/\S+/iu', ' ', $text) ?? $text;
        $text = preg_replace('/www\.\S+/iu', ' ', $text) ?? $text;
        $text = preg_replace('/[\w.+-]+@[\w.-]+\.\w+/u', ' ', $text) ?? $text;

        return $text;
    }

    private function isCaptionOrListLead(string $text): bool
    {
        return preg_match('/^(Gambar|Tabel|Sumber|Catatan)\s+\d/iu', $text) === 1
            || preg_match('/^\s*(?:[-•*–—]|\d+[.)]|[a-zA-Z][.)])\s+/u', $text) === 1;
    }

    private function countWords(string $text): int
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return 0;
        }

        $parts = preg_split('/\s+/u', $trimmed);

        return is_array($parts) ? count(array_filter($parts, static fn (string $part): bool => $part !== '')) : 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function params(InspectionRule $rule): array
    {
        return is_array($rule->parameters) ? $rule->parameters : [];
    }
}