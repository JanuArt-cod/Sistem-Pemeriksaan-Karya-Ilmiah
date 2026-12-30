<?php

namespace App\Domain\Inspection;

use App\Domain\Inspection\Dictionary\DictionaryProviderInterface;
use App\Domain\Inspection\Dictionary\LocalTextDictionaryProvider;
use App\Enums\DocumentBlockType;
use App\Models\InspectionRule;

class LanguageAndReferenceRuleEvaluator
{
    /**
     * @var list<string>
     */
    public const SUPPORTED_RULE_CODES = [
        'LNG-001',
        'LNG-002',
        'LNG-003',
        'LNG-004',
        'LNG-005',
        'LNG-006',
        'REF-001',
        'REF-002',
        'REF-003',
        'REF-004',
        'REF-005',
        'REF-006',
        'REF-007',
        'APP-001',
    ];

    /**
     * Bagian yang dikecualikan dari pemeriksaan ejaan/bahasa utama untuk mencegah
     * false positive dan menjaga privasi data pribadi (COVER, RIWAYAT-HIDUP, dll.).
     *
     * @var list<string>
     */
    private const EXCLUDED_LANGUAGE_SECTIONS = [
        'COVER',
        'HALAMAN-JUDUL',
        'LEMBAR-PERSETUJUAN',
        'LEMBAR-PENGESAHAN',
        'RIWAYAT-HIDUP',
        'IDENTITAS-SEKOLAH',
        'IDENTITAS-TEMPAT-PKL',
        'DAFTAR-GAMBAR',
        'DAFTAR-TABEL',
        'DAFTAR-ISI',
        'DAFTAR-PUSTAKA',
        'LAMPIRAN',
    ];

    /**
     * @var list<string>
     */
    private const BODY_CHAPTER_SECTIONS = [
        'BAB-I',
        'BAB-II',
        'BAB-III',
        'BAB-IV',
    ];

    /**
     * Peta kata cakapan / gabungan preposisi tempat -> saran formal (EYD V).
     *
     * @var array<string, string>
     */
    private const INFORMAL_DICTION_MAP = [
        'disini' => 'di sini',
        'disana' => 'di sana',
        'disitu' => 'di situ',
        'diatas' => 'di atas',
        'dibawah' => 'di bawah',
        'didalam' => 'di dalam',
        'diluar' => 'di luar',
        'didepan' => 'di depan',
        'dibelakang' => 'di belakang',
        'disamping' => 'di samping',
        'diantara' => 'di antara',
        'kesini' => 'ke sini',
        'kesana' => 'ke sana',
        'kedalam' => 'ke dalam',
        'banget' => 'sangat',
        'bikin' => 'membuat',
        'dibilang' => 'disebut / dikatakan',
        'dipake' => 'digunakan / dipakai',
        'pake' => 'menggunakan / memakai',
        'gitu' => 'demikian / seperti itu',
        'kayak' => 'seperti',
        'liat' => 'melihat',
        'makasih' => 'terima kasih',
        'ngapain' => 'melakukan apa',
        'nyari' => 'mencari',
        'pengen' => 'ingin',
        'pingin' => 'ingin',
        'soalnya' => 'karena',
        'tau' => 'tahu',
        'udah' => 'sudah',
        'biar' => 'agar / supaya',
    ];

    /**
     * Bentuk bergantung konteks yang sebaiknya ditinjau pembimbing (bukan error keras).
     *
     * @var list<string>
     */
    private const CONTEXT_DEPENDENT_DICTION = [
        'dimana',
        'kemana',
    ];

    public function __construct(
        private readonly DictionaryProviderInterface $dictionary = new LocalTextDictionaryProvider(),
    ) {}

    public function supports(string $ruleCode): bool
    {
        return in_array(strtoupper(trim($ruleCode)), self::SUPPORTED_RULE_CODES, true);
    }

    public function evaluate(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $code = strtoupper(trim((string) $rule->rule_code));

        return match ($code) {
            'LNG-001' => $this->evaluateStandardIndonesian($rule, $context),
            'LNG-002' => $this->evaluateCompleteSentences($rule, $context),
            'LNG-003' => $this->evaluateDictionaryWords($rule, $context),
            'LNG-004' => $this->evaluateContextCompleteness($rule, $context),
            'LNG-005' => $this->evaluateWordChoice($rule, $context),
            'LNG-006' => $this->evaluateBabUppercase($rule, $context),
            'REF-001' => $this->evaluateReferenceSources($rule, $context),
            'REF-002' => $this->evaluateShortDirectQuotes($rule, $context),
            'REF-003' => $this->evaluateLongDirectQuotes($rule, $context),
            'REF-004' => $this->evaluateInternetReferences($rule, $context),
            'REF-005' => $this->evaluateCitationBibliographyMatch($rule, $context),
            'REF-006' => $this->evaluateBibliographyAlphabetical($rule, $context),
            'REF-007' => $this->evaluateBibliographyElements($rule, $context),
            'APP-001' => $this->evaluateAppendixContent($rule, $context),
            default => RuleEvaluationResult::notApplicable(
                "Aturan {$code} bukan cakupan evaluator bahasa, referensi, atau lampiran.",
                ['reason' => 'not_supported_by_language_reference_evaluator', 'rule_code' => $code]
            ),
        };
    }

    /**
     * LNG-001: Bahasa Indonesia baku (cek daftar kata tidak baku & singkatan informal).
     */
    private function evaluateStandardIndonesian(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $blocks = $this->languageTargetBlocks($context);
        if ($blocks === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ditemukan paragraf isi di luar bagian awal/daftar/lampiran untuk pemeriksaan kata baku.',
                ['source_type' => 'dictionary', 'blocks_checked' => 0]
            );
        }

        $ignoreTerms = $this->stringListParam($rule, 'ignore_terms');
        $findings = [];
        $matchedTokens = [];

        foreach ($blocks as $block) {
            $cleaned = $this->stripUrlsAndEmails((string) ($block['text_content'] ?? ''));

            foreach ($this->extractTokensWithOffsets($cleaned) as $tokenInfo) {
                $token = $tokenInfo['token'];

                if ($this->dictionary->isTechnicalOrIgnored($token, $ignoreTerms)) {
                    continue;
                }

                $standard = $this->dictionary->suggestStandardForm($token);
                if ($standard === null) {
                    continue;
                }

                $key = mb_strtolower($token, 'UTF-8');
                $matchedTokens[$key] = ($matchedTokens[$key] ?? 0) + 1;

                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: "Terdeteksi bentuk tidak baku/singkatan informal '{$token}' (saran baku: '{$standard}').",
                    evidence: [
                        'source_type' => 'dictionary',
                        'detected_word' => $token,
                        'suggested_form' => $standard,
                        'dictionary_source' => $this->dictionary->sourceInfo()['name'],
                    ],
                    block: $block,
                    suggestion: "Pertimbangkan mengganti '{$token}' menjadi '{$standard}' sesuai konteks kalimat EYD V.",
                );
            }
        }

        if ($findings === []) {
            return RuleEvaluationResult::passed(
                'Tidak ditemukan kata tidak baku atau singkatan informal dari daftar referensi lokal.',
                [
                    'source_type' => 'dictionary',
                    'blocks_checked' => count($blocks),
                    'dictionary_info' => $this->dictionary->sourceInfo(),
                    'note' => 'Pemeriksaan berbasis peta padanan lokal; konteks kalimat tetap perlu dibaca manusia.',
                ]
            );
        }

        $uniqueCount = count($matchedTokens);
        $totalCount = count($findings);

        return RuleEvaluationResult::finding(
            "Ditemukan {$totalCount} kemunculan kata tidak baku/informal ({$uniqueCount} bentuk berbeda) untuk ditinjau.",
            InspectionRuleEvaluatorContext::limitFindings($findings, 20),
            [
                'source_type' => 'dictionary',
                'blocks_checked' => count($blocks),
                'total_matches' => $totalCount,
                'unique_tokens' => $matchedTokens,
                'dictionary_info' => $this->dictionary->sourceInfo(),
                'note' => 'Kamus tidak memahami seluruh konteks; abaikan bila kata berada di dalam kutipan asli atau nama diri.',
            ]
        );
    }

    /**
     * LNG-002: Indikator keutuhan kalimat (heuristik terbatas).
     */
    private function evaluateCompleteSentences(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $blocks = $this->languageTargetBlocks($context);
        if ($blocks === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ditemukan paragraf isi untuk pemeriksaan indikator keutuhan kalimat.',
                ['source_type' => 'heuristic', 'blocks_checked' => 0]
            );
        }

        $maxWords = max(25, (int) ($this->params($rule)['max_sentence_words'] ?? 45));
        $indicators = [];

        foreach ($blocks as $block) {
            $rawText = trim((string) ($block['text_content'] ?? ''));
            if ($rawText === '' || $this->isCaptionOrListLead($rawText)) {
                continue;
            }

            $words = $this->countWords($rawText);

            // Hanya cek paragraf naratif (>= 8 kata) agar label pendek/poin tabel tidak salah tandai
            if ($words < 8) {
                continue;
            }

            $firstChar = mb_substr($rawText, 0, 1, 'UTF-8');
            $endsProperly = preg_match('/[.!?:"”’)\]]$/u', $rawText) === 1;

            if (preg_match('/^\p{Ll}/u', $firstChar) === 1) {
                $indicators[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Paragraf naratif diawali huruf kecil; periksa apakah terpotong dari kalimat sebelumnya.',
                    evidence: ['source_type' => 'heuristic', 'indicator' => 'starts_lowercase', 'word_count' => $words],
                    block: $block,
                    suggestion: 'Pastikan paragraf dimulai dengan kalimat utuh berhuruf kapital atau digabung dengan kalimat sebelumnya.',
                );
            }

            if (! $endsProperly && $words >= 12) {
                $indicators[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Paragraf naratif belum diakhiri tanda baca penutup kalimat (., !, atau ?).',
                    evidence: ['source_type' => 'heuristic', 'indicator' => 'missing_terminal_punctuation', 'word_count' => $words],
                    block: $block,
                    suggestion: 'Tambahkan tanda baca akhir kalimat yang sesuai atau periksa apakah kalimat terputus.',
                );
            }

            $sentences = preg_split('/[.!?]+(?:\s+|$)/u', $this->stripUrlsAndEmails($rawText)) ?: [];
            foreach ($sentences as $sentence) {
                $sentenceTrim = trim($sentence);
                $sentenceWords = $this->countWords($sentenceTrim);

                if ($sentenceWords > $maxWords) {
                    $indicators[] = $context->makeFinding(
                        rule: $rule,
                        message: "Ditemukan kalimat sangat panjang ({$sentenceWords} kata) tanpa tanda akhir kalimat.",
                        evidence: [
                            'source_type' => 'heuristic',
                            'indicator' => 'very_long_sentence',
                            'sentence_word_count' => $sentenceWords,
                            'threshold_words' => $maxWords,
                        ],
                        block: $block,
                        suggestion: 'Pertimbangkan memecah kalimat menjadi dua kalimat efektif agar lebih mudah dibaca.',
                    );
                    break;
                }
            }
        }

        if ($indicators === []) {
            return RuleEvaluationResult::passed(
                'Tidak terdeteksi pola paragraf terpotong atau kalimat terlalu panjang berdasarkan heuristik dasar.',
                [
                    'source_type' => 'heuristic',
                    'blocks_checked' => count($blocks),
                    'note' => 'Pemeriksaan heuristik terbatas dan tidak menjamin ketepatan tata bahasa menyeluruh.',
                ]
            );
        }

        return RuleEvaluationResult::needsHumanReview(
            'Terdeteksi '.count($indicators).' indikator kalimat yang perlu ditinjau pembimbing (bukan kepastian kesalahan grammar).',
            [
                'source_type' => 'heuristic',
                'blocks_checked' => count($blocks),
                'indicator_count' => count($indicators),
                'indicators' => InspectionRuleEvaluatorContext::limitFindings($indicators, 20),
                'note' => 'Heuristik keutuhan kalimat bukan parser sintaksis penuh.',
            ]
        );
    }

    /**
     * LNG-003: Kata baik dan benar (pemeriksaan kata tak dikenal terhadap kamus lokal).
     */
    private function evaluateDictionaryWords(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $sourceInfo = $this->dictionary->sourceInfo();

        if (! $this->dictionary->isAvailable()) {
            return RuleEvaluationResult::needsHumanReview(
                'Kamus kata dasar Bahasa Indonesia lokal belum terpasang; pemeriksaan kata tak dikenal dialihkan ke verifikasi manual.',
                [
                    'source_type' => 'dictionary',
                    'reason' => 'dictionary_unavailable',
                    'dictionary_info' => $sourceInfo,
                ]
            );
        }

        $blocks = $this->languageTargetBlocks($context);
        if ($blocks === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ditemukan paragraf isi di luar bagian awal/daftar/lampiran untuk pemeriksaan kamus.',
                ['source_type' => 'dictionary', 'blocks_checked' => 0, 'dictionary_info' => $sourceInfo]
            );
        }

        $ignoreTerms = $this->stringListParam($rule, 'ignore_terms');
        $seenUnknown = [];
        $findings = [];
        $totalTokensChecked = 0;

        foreach ($blocks as $block) {
            $cleaned = $this->stripUrlsAndEmails((string) ($block['text_content'] ?? ''));

            foreach ($this->extractTokensWithOffsets($cleaned) as $tokenInfo) {
                $token = $tokenInfo['token'];
                $offset = $tokenInfo['offset'];

                if (! $this->shouldCheckInDictionary($token, $cleaned, $offset, $ignoreTerms)) {
                    continue;
                }

                $totalTokensChecked++;

                if ($this->dictionary->contains($token)) {
                    continue;
                }

                $lower = mb_strtolower($token, 'UTF-8');

                // Hindari duplikasi dengan LNG-001 (peta kata tidak baku)
                if ($this->dictionary->suggestStandardForm($token) !== null) {
                    continue;
                }

                $seenUnknown[$lower] = ($seenUnknown[$lower] ?? 0) + 1;

                // Hanya tampilkan 1 temuan contoh per kata unik agar daftar temuan ringkas
                if ($seenUnknown[$lower] > 1) {
                    continue;
                }

                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: "Kata '{$token}' tidak ditemukan pada kamus lokal; periksa kemungkinan salah ketik (typo).",
                    evidence: [
                        'source_type' => 'dictionary',
                        'unknown_word' => $token,
                        'dictionary_source' => $sourceInfo['name'],
                    ],
                    block: $block,
                    suggestion: "Periksa ejaan '{$token}'. Abaikan bila kata tersebut adalah nama diri, merek, istilah teknis baru, atau kata serapan resmi.",
                );
            }
        }

        if ($findings === []) {
            return RuleEvaluationResult::passed(
                'Seluruh kata yang diperiksa dikenali pada kamus lokal atau daftar pengecualian istilah.',
                [
                    'source_type' => 'dictionary',
                    'blocks_checked' => count($blocks),
                    'tokens_checked' => $totalTokensChecked,
                    'dictionary_info' => $sourceInfo,
                ]
            );
        }

        $uniqueUnknownCount = count($seenUnknown);

        return RuleEvaluationResult::finding(
            "Ditemukan {$uniqueUnknownCount} kata unik yang tidak dikenali kamus lokal (kandidat salah ketik/istilah khusus).",
            InspectionRuleEvaluatorContext::limitFindings($findings, 20),
            [
                'source_type' => 'dictionary',
                'blocks_checked' => count($blocks),
                'tokens_checked' => $totalTokensChecked,
                'unique_unknown_count' => $uniqueUnknownCount,
                'unknown_frequencies' => array_slice($seenUnknown, 0, 30, true),
                'dictionary_info' => $sourceInfo,
                'note' => 'Kamus lokal menggunakan pencocokan lemma + imbuhan dasar; abaikan nama diri atau istilah khusus tempat PKL.',
            ]
        );
    }

    /**
     * LNG-004: Keterangan lengkap (rubrik indikator konteks bagian laporan).
     */
    private function evaluateContextCompleteness(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $coreSections = ['BAB-I', 'BAB-II', 'BAB-III', 'BAB-IV'];
        $presentSections = [];
        $missingSections = [];

        foreach ($coreSections as $sectionCode) {
            if ($context->structure->hasSection($sectionCode)) {
                $presentSections[] = $sectionCode;
            } else {
                $missingSections[] = $sectionCode;
            }
        }

        $bodyText = $this->concatBlocksText($this->languageTargetBlocks($context));
        if (trim($bodyText) === '' && $presentSections === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak terdapat isi laporan yang cukup untuk menilai kelengkapan keterangan.',
                ['source_type' => 'content_rubric']
            );
        }

        $dimensions = [
            'pelaku' => ['siswa', 'penulis', 'peserta', 'kami', 'karyawan', 'pembimbing'],
            'tempat' => ['instansi', 'perusahaan', 'pt ', 'cv ', 'kantor', 'sekolah', 'smk', 'tempat pkl', 'lokasi'],
            'waktu' => ['tanggal', 'bulan', 'tahun', 'selama', 'mulai', 'hingga', 'sampai', 'senin', 'januari', 'februari', 'maret', 'april', 'mei', 'juni', 'juli', 'agustus', 'september', 'oktober', 'november', 'desember'],
            'kegiatan' => ['kegiatan', 'pekerjaan', 'pelaksanaan', 'dilaksanakan', 'melakukan', 'membuat', 'menggunakan', 'praktik'],
            'tujuan' => ['tujuan', 'bertujuan', 'manfaat', 'agar', 'supaya', 'untuk'],
        ];

        $lowerText = mb_strtolower($bodyText, 'UTF-8');
        $matchedDimensions = [];
        $missingDimensions = [];

        foreach ($dimensions as $dimension => $keywords) {
            if ($this->containsAny($lowerText, $keywords)) {
                $matchedDimensions[] = $dimension;
            } else {
                $missingDimensions[] = $dimension;
            }
        }

        $evidence = [
            'source_type' => 'content_rubric',
            'present_sections' => $presentSections,
            'missing_sections' => $missingSections,
            'matched_dimensions' => $matchedDimensions,
            'missing_dimensions' => $missingDimensions,
        ];

        if ($missingSections === [] && count($missingDimensions) === 0) {
            return RuleEvaluationResult::passed(
                'Indikator kelengkapan keterangan laporan (pelaku, tempat, waktu, kegiatan, tujuan) terdeteksi pada isi laporan.',
                $evidence
            );
        }

        if ($missingSections !== [] || count($missingDimensions) >= 2) {
            $details = [];
            if ($missingSections !== []) {
                $details[] = 'bagian belum lengkap: '.implode(', ', $missingSections);
            }
            if ($missingDimensions !== []) {
                $details[] = 'indikator keterangan belum terdeteksi: '.implode(', ', $missingDimensions);
            }

            return RuleEvaluationResult::finding(
                'Keterangan laporan belum lengkap berdasarkan indikator rubrik ('.implode('; ', $details).').',
                [
                    $context->makeFinding(
                        rule: $rule,
                        message: 'Lengkapi bagian/keterangan laporan yang belum terdeteksi: '.implode('; ', $details).'.',
                        evidence: $evidence,
                        sectionCode: $missingSections[0] ?? 'BAB-I',
                        suggestion: 'Pastikan laporan menjelaskan pelaku, lokasi PKL, rentang waktu, rincian kegiatan, dan tujuan secara utuh.',
                    ),
                ],
                $evidence
            );
        }

        return RuleEvaluationResult::needsHumanReview(
            'Sebagian besar indikator keterangan terdeteksi, namun ada unsur yang perlu dicek pembimbing: '.implode(', ', $missingDimensions).'.',
            $evidence
        );
    }

    /**
     * LNG-005: Pemilihan kata tepat (heuristik diksi formal & preposisi tempat).
     */
    private function evaluateWordChoice(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $blocks = $this->languageTargetBlocks($context);
        if ($blocks === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ditemukan paragraf isi untuk pemeriksaan heuristik pemilihan kata.',
                ['source_type' => 'heuristic', 'blocks_checked' => 0]
            );
        }

        $ignoreTerms = $this->stringListParam($rule, 'ignore_terms');
        $clearFindings = [];
        $contextNotes = [];

        foreach ($blocks as $block) {
            $cleaned = $this->stripUrlsAndEmails((string) ($block['text_content'] ?? ''));

            foreach ($this->extractTokensWithOffsets($cleaned) as $tokenInfo) {
                $token = $tokenInfo['token'];
                if ($this->dictionary->isTechnicalOrIgnored($token, $ignoreTerms)) {
                    continue;
                }

                $lower = mb_strtolower($token, 'UTF-8');

                if (isset(self::INFORMAL_DICTION_MAP[$lower])) {
                    $suggestion = self::INFORMAL_DICTION_MAP[$lower];
                    $clearFindings[] = $context->makeFinding(
                        rule: $rule,
                        message: "Pilihan kata kurang formal/preposisi tergabung '{$token}' (saran: '{$suggestion}').",
                        evidence: [
                            'source_type' => 'heuristic',
                            'detected_word' => $token,
                            'suggested_form' => $suggestion,
                        ],
                        block: $block,
                        suggestion: "Ganti '{$token}' menjadi '{$suggestion}' bila bukan bagian dari kutipan atau nama diri.",
                    );
                } elseif (in_array($lower, self::CONTEXT_DEPENDENT_DICTION, true)) {
                    $contextNotes[] = $context->makeFinding(
                        rule: $rule,
                        message: "Penggunaan '{$token}' perlu diperiksa konteksnya (umumnya ditulis terpisah sebagai kata tanya atau diganti 'tempat'/'yang').",
                        evidence: [
                            'source_type' => 'heuristic',
                            'detected_word' => $token,
                            'context_dependent' => true,
                        ],
                        block: $block,
                        suggestion: "Pisahkan penulisan bila menyatakan tempat/arah ('di mana'/'ke mana'), atau ganti dengan kata penghubung yang tepat.",
                    );
                }
            }
        }

        if ($clearFindings === [] && $contextNotes === []) {
            return RuleEvaluationResult::passed(
                'Tidak ditemukan indikator diksi cakapan atau gabungan preposisi tempat pada pemeriksaan heuristik terbatas.',
                [
                    'source_type' => 'heuristic',
                    'blocks_checked' => count($blocks),
                    'note' => 'Heuristik terbatas dan tidak menggantikan pemeriksaan gaya bahasa manusia.',
                ]
            );
        }

        if ($clearFindings !== []) {
            $combined = array_merge($clearFindings, $contextNotes);

            return RuleEvaluationResult::finding(
                'Ditemukan '.count($clearFindings).' indikator diksi kurang formal/preposisi tergabung'.($contextNotes !== [] ? ' dan '.count($contextNotes).' catatan konteks.' : '.'),
                InspectionRuleEvaluatorContext::limitFindings($combined, 20),
                [
                    'source_type' => 'heuristic',
                    'blocks_checked' => count($blocks),
                    'clear_count' => count($clearFindings),
                    'context_review_count' => count($contextNotes),
                    'note' => 'Heuristik terbatas; tinjau ulang konteks kalimat sebelum merevisi.',
                ]
            );
        }

        return RuleEvaluationResult::needsHumanReview(
            'Ditemukan '.count($contextNotes).' penggunaan kata bergantung konteks (mis. dimana/kemana) untuk ditinjau pembimbing.',
            [
                'source_type' => 'heuristic',
                'blocks_checked' => count($blocks),
                'context_review_count' => count($contextNotes),
                'indicators' => InspectionRuleEvaluatorContext::limitFindings($contextNotes, 20),
            ]
        );
    }

    /**
     * LNG-006: Huruf kapital pada judul BAB (selaras FMT-010).
     */
    private function evaluateBabUppercase(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $checked = 0;
        $findings = [];

        foreach (self::BODY_CHAPTER_SECTIONS as $sectionCode) {
            $section = $context->structure->getSection($sectionCode);
            if ($section === null) {
                continue;
            }

            $headingBlocks = is_array($section['heading_blocks'] ?? null) ? $section['heading_blocks'] : [];
            if ($headingBlocks === []) {
                $headingText = trim((string) ($section['heading_text'] ?? ''));
                if ($headingText === '') {
                    continue;
                }

                $checked++;
                if (! $this->isAllUppercaseLetters($headingText)) {
                    $findings[] = $context->makeFinding(
                        rule: $rule,
                        message: "Judul {$sectionCode} ('{$headingText}') belum seluruhnya menggunakan huruf kapital.",
                        evidence: ['source_type' => 'rule_engine', 'heading_text' => $headingText],
                        sectionCode: $sectionCode,
                        suggestion: 'Ubah seluruh huruf pada judul BAB menjadi huruf kapital (UPPERCASE).',
                    );
                }

                continue;
            }

            foreach ($headingBlocks as $headingBlock) {
                $text = trim((string) ($headingBlock['text_content'] ?? ''));
                if ($text === '') {
                    continue;
                }

                $checked++;
                if (! $this->isAllUppercaseLetters($text)) {
                    $findings[] = $context->makeFinding(
                        rule: $rule,
                        message: "Judul {$sectionCode} ('{$text}') belum seluruhnya menggunakan huruf kapital.",
                        evidence: ['source_type' => 'rule_engine', 'heading_text' => $text],
                        block: $headingBlock,
                        sectionCode: $sectionCode,
                        suggestion: 'Ubah seluruh huruf pada judul BAB menjadi huruf kapital (UPPERCASE).',
                    );
                }
            }
        }

        if ($checked === 0) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ditemukan judul BAB I–IV untuk diperiksa huruf kapitalnya (ketiadaan BAB dicatat aturan STR).',
                ['source_type' => 'rule_engine', 'headings_checked' => 0]
            );
        }

        if ($findings === []) {
            return RuleEvaluationResult::passed(
                "Seluruh {$checked} baris judul BAB yang terdeteksi telah menggunakan huruf kapital penuh.",
                ['source_type' => 'rule_engine', 'headings_checked' => $checked]
            );
        }

        return RuleEvaluationResult::finding(
            count($findings).' baris judul BAB belum seluruhnya memakai huruf kapital.',
            InspectionRuleEvaluatorContext::limitFindings($findings, 10),
            ['source_type' => 'rule_engine', 'headings_checked' => $checked]
        );
    }

    /**
     * REF-001: Jenis sumber kutipan/referensi pada Daftar Pustaka.
     */
    private function evaluateReferenceSources(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        if (! $context->structure->hasSection('DAFTAR-PUSTAKA')) {
            return RuleEvaluationResult::notApplicable(
                'Bagian Daftar Pustaka tidak terdeteksi (ditangani aturan STR-016).',
                ['source_type' => 'rule_engine']
            );
        }

        $entries = $this->extractBibliographyEntries($context);
        if ($entries === []) {
            return RuleEvaluationResult::finding(
                'Bagian Daftar Pustaka ditemukan, tetapi belum memuat entri sumber referensi.',
                [
                    $context->makeFinding(
                        rule: $rule,
                        message: 'Daftar Pustaka masih kosong.',
                        evidence: ['source_type' => 'rule_engine', 'entry_count' => 0],
                        sectionCode: 'DAFTAR-PUSTAKA',
                        suggestion: 'Tambahkan sumber referensi berupa buku, jurnal, surat kabar, ensiklopedia, atau website yang dikutip.',
                    ),
                ],
                ['source_type' => 'rule_engine', 'entry_count' => 0]
            );
        }

        $typeCounts = [
            'website' => 0,
            'jurnal_majalah' => 0,
            'surat_kabar' => 0,
            'ensiklopedia' => 0,
            'buku_atau_umum' => 0,
        ];

        foreach ($entries as $entry) {
            $typeCounts[$this->classifyBibliographyEntry($entry['text'])]++;
        }

        return RuleEvaluationResult::passed(
            'Terdeteksi '.count($entries).' entri sumber pada Daftar Pustaka.',
            [
                'source_type' => 'rule_engine',
                'entry_count' => count($entries),
                'source_type_counts' => $typeCounts,
                'note' => 'Klasifikasi jenis sumber bersifat estimasi berbasis pola teks.',
            ]
        );
    }

    /**
     * REF-002: Kutipan langsung pendek (< ~4 baris / ~300 karakter) memakai tanda kutip.
     */
    private function evaluateShortDirectQuotes(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $blocks = $this->chapterParagraphBlocks($context);
        if ($blocks === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ditemukan paragraf isi BAB I–IV untuk pemeriksaan kutipan langsung pendek.',
                ['source_type' => 'rule_engine']
            );
        }

        $quotedCount = 0;
        $findings = [];

        foreach ($blocks as $block) {
            $rawText = (string) ($block['text_content'] ?? '');
            $normalized = str_replace(["\u{201C}", "\u{201D}"], '"', $rawText);
            $doubleQuoteCount = substr_count($normalized, '"');

            if ($doubleQuoteCount === 0) {
                continue;
            }

            if ($doubleQuoteCount % 2 !== 0) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Terdapat tanda kutip ganda yang tidak berpasangan pada paragraf ini.',
                    evidence: ['source_type' => 'rule_engine', 'double_quote_count' => $doubleQuoteCount],
                    block: $block,
                    suggestion: 'Pastikan setiap kutipan langsung pendek dibuka dan ditutup dengan pasangan tanda kutip ganda.',
                );
                continue;
            }

            if (preg_match_all('/"([^"]+)"/u', $normalized, $matches) > 0) {
                foreach ($matches[1] as $quotedText) {
                    $quotedText = trim($quotedText);
                    if (mb_strlen($quotedText, 'UTF-8') < 15) {
                        continue;
                    }

                    $quotedCount++;
                    $charLength = mb_strlen($quotedText, 'UTF-8');
                    $wordCount = $this->countWords($quotedText);

                    // Estimasi >= 4 baris pada font 12 pt spasi A4 (~80 karakter/baris -> >= 320 karakter)
                    if ($charLength >= 320 && $wordCount >= 45) {
                        $findings[] = $context->makeFinding(
                            rule: $rule,
                            message: "Kutipan langsung dalam tanda kutip tampak panjang (~{$wordCount} kata / {$charLength} karakter; kemungkinan ≥ 4 baris).",
                            evidence: [
                                'source_type' => 'rule_engine',
                                'quote_char_length' => $charLength,
                                'quote_word_count' => $wordCount,
                                'line_estimate_note' => 'Estimasi panjang berbasis karakter/kata karena pemutusan baris Word dapat berbeda.',
                            ],
                            block: $block,
                            suggestion: 'Bila kutipan mencapai 4 baris atau lebih, pisahkan menjadi paragraf tersendiri dengan spasi tunggal dan menjorok ke dalam (REF-003).',
                        );
                    }
                }
            }
        }

        if ($quotedCount === 0 && $findings === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak terdeteksi kutipan langsung bertanda kutip ganda pada paragraf BAB I–IV.',
                ['source_type' => 'rule_engine', 'quoted_segments_found' => 0]
            );
        }

        if ($findings === []) {
            return RuleEvaluationResult::passed(
                "Seluruh {$quotedCount} kutipan langsung pendek yang terdeteksi memiliki pasangan tanda kutip dan panjang di bawah estimasi 4 baris.",
                [
                    'source_type' => 'rule_engine',
                    'quoted_segments_found' => $quotedCount,
                    'note' => 'Jumlah baris dihitung secara estimasi karena tata letak akhir Word dapat bervariasi.',
                ]
            );
        }

        return RuleEvaluationResult::needsHumanReview(
            'Ditemukan '.count($findings).' catatan terkait pasangan tanda kutip atau panjang kutipan langsung (estimasi baris perlu diverifikasi).',
            [
                'source_type' => 'rule_engine',
                'quoted_segments_found' => $quotedCount,
                'indicators' => InspectionRuleEvaluatorContext::limitFindings($findings, 15),
                'note' => 'Jumlah baris pada tampilan Microsoft Word dapat berbeda dari estimasi karakter.',
            ]
        );
    }

    /**
     * REF-003: Kutipan langsung panjang berupa paragraf sendiri, satu spasi, menjorok ke dalam.
     */
    private function evaluateLongDirectQuotes(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $blocks = $this->chapterParagraphBlocks($context);
        if ($blocks === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ditemukan paragraf isi BAB I–IV untuk pemeriksaan format kutipan langsung panjang.',
                ['source_type' => 'rule_engine']
            );
        }

        $candidates = [];
        $findings = [];
        $missingMetadataCount = 0;

        foreach ($blocks as $block) {
            $text = trim((string) ($block['text_content'] ?? ''));
            $style = strtolower((string) ($block['style_name'] ?? ''));
            $format = $context->formatForBlock($block);
            $indentLeft = $this->floatValue($format['indent_left_cm'] ?? null);
            $lineSpacing = $this->floatValue($format['line_spacing'] ?? $format['line_spacing_multiple'] ?? null);
            $spacingRule = strtolower((string) ($format['line_spacing_rule'] ?? 'auto'));

            $charLen = mb_strlen($text, 'UTF-8');
            $normalized = str_replace(["\u{201C}", "\u{201D}"], '"', $text);
            $isWrappedLongQuote = $charLen >= 300 && str_starts_with($normalized, '"') && str_ends_with($normalized, '"');
            $isQuoteStyle = str_contains($style, 'quote');
            $isIndentedQuoteCandidate = $indentLeft !== null && $indentLeft >= 0.8 && $charLen >= 220 && ! $this->isListItemText($text);

            if (! $isWrappedLongQuote && ! $isQuoteStyle && ! $isIndentedQuoteCandidate) {
                continue;
            }

            $candidates[] = $block;

            if ($lineSpacing === null && $indentLeft === null) {
                $missingMetadataCount++;
                continue;
            }

            $issues = [];
            if ($lineSpacing !== null && ($spacingRule === 'auto' || $spacingRule === '') && $lineSpacing > 1.15) {
                $issues[] = "spasi baris terdeteksi {$lineSpacing} (diharapkan spasi tunggal / 1,0)";
            }

            if ($indentLeft === null || $indentLeft < 0.5) {
                $issues[] = 'indentasi kiri paragraf kutipan belum menjorok ke dalam (>= 0,5 cm)';
            }

            if ($issues !== []) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Format kandidat kutipan langsung panjang perlu disesuaikan: '.implode('; ', $issues).'.',
                    evidence: [
                        'source_type' => 'rule_engine',
                        'line_spacing' => $lineSpacing,
                        'line_spacing_rule' => $spacingRule,
                        'indent_left_cm' => $indentLeft,
                    ],
                    block: $block,
                    suggestion: 'Tulis kutipan langsung panjang sebagai paragraf tersendiri, berspasi tunggal (1,0), dan menjorok ke dalam.',
                );
            }
        }

        if ($candidates === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak terdeteksi kandidat kutipan langsung panjang pada paragraf BAB I–IV.',
                ['source_type' => 'rule_engine', 'candidates_checked' => 0]
            );
        }

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                count($findings).' kandidat kutipan langsung panjang belum memenuhi format spasi tunggal/menjorok.',
                InspectionRuleEvaluatorContext::limitFindings($findings, 15),
                ['source_type' => 'rule_engine', 'candidates_checked' => count($candidates)]
            );
        }

        if ($missingMetadataCount > 0) {
            return RuleEvaluationResult::needsHumanReview(
                'Ditemukan '.count($candidates).' kandidat kutipan panjang, namun metadata spasi/indentasi belum lengkap untuk verifikasi otomatis.',
                ['source_type' => 'rule_engine', 'candidates_checked' => count($candidates), 'missing_metadata_count' => $missingMetadataCount]
            );
        }

        return RuleEvaluationResult::passed(
            'Seluruh '.count($candidates).' kandidat kutipan langsung panjang telah memakai spasi tunggal dan menjorok ke dalam.',
            ['source_type' => 'rule_engine', 'candidates_checked' => count($candidates)]
        );
    }

    /**
     * REF-004: Kelengkapan unsur referensi sumber internet.
     */
    private function evaluateInternetReferences(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        if (! $context->structure->hasSection('DAFTAR-PUSTAKA')) {
            return RuleEvaluationResult::notApplicable(
                'Bagian Daftar Pustaka tidak terdeteksi.',
                ['source_type' => 'content_rubric']
            );
        }

        $entries = $this->extractBibliographyEntries($context);
        $webEntries = array_values(array_filter(
            $entries,
            fn (array $entry): bool => $this->isInternetReference($entry['text'])
        ));

        if ($webEntries === []) {
            return RuleEvaluationResult::notApplicable(
                'Tidak ditemukan referensi sumber internet pada Daftar Pustaka.',
                ['source_type' => 'content_rubric', 'internet_entries_count' => 0]
            );
        }

        $findings = [];
        foreach ($webEntries as $entry) {
            $text = $entry['text'];
            $missing = [];

            if (! $this->hasAuthorPrefix($text)) {
                $missing[] = 'penulis/instansi';
            }

            if (preg_match('/\b(19|20)\d{2}\b/', $text) !== 1) {
                $missing[] = 'tahun';
            }

            if (! $this->hasWebTitleSegment($text)) {
                $missing[] = 'judul halaman/artikel';
            }

            if (preg_match('/(?:https?:\/\/|www\.)\S+/i', $text) !== 1) {
                $missing[] = 'alamat URL';
            }

            if (preg_match('/\b(diakses|diunduh|retrieved|accessed|tersedia)\b/i', $text) !== 1) {
                $missing[] = 'tanggal akses';
            }

            if ($missing !== []) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Sumber internet pada Daftar Pustaka belum mencantumkan unsur: '.implode(', ', $missing).'.',
                    evidence: ['source_type' => 'content_rubric', 'missing_elements' => $missing],
                    block: $entry['block'],
                    sectionCode: 'DAFTAR-PUSTAKA',
                    suggestion: 'Lengkapi entri website dengan penulis/instansi, tahun, judul halaman, URL lengkap, dan tanggal akses.',
                );
            }
        }

        if ($findings === []) {
            return RuleEvaluationResult::passed(
                'Seluruh '.count($webEntries).' sumber internet pada Daftar Pustaka memuat unsur minimum yang disyaratkan.',
                ['source_type' => 'content_rubric', 'internet_entries_count' => count($webEntries)]
            );
        }

        return RuleEvaluationResult::finding(
            count($findings).' dari '.count($webEntries).' sumber internet belum mencantumkan seluruh unsur minimum.',
            InspectionRuleEvaluatorContext::limitFindings($findings, 15),
            ['source_type' => 'content_rubric', 'internet_entries_count' => count($webEntries)]
        );
    }

    /**
     * REF-005: Kesesuaian kutipan di isi laporan ↔ Daftar Pustaka.
     */
    private function evaluateCitationBibliographyMatch(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        if (! $context->structure->hasSection('DAFTAR-PUSTAKA')) {
            return RuleEvaluationResult::notApplicable(
                'Bagian Daftar Pustaka tidak terdeteksi untuk dicocokkan dengan kutipan isi.',
                ['source_type' => 'rule_engine']
            );
        }

        $entries = $this->extractBibliographyEntries($context);
        if ($entries === []) {
            return RuleEvaluationResult::finding(
                'Daftar Pustaka kosong sehingga tidak dapat mencocokkan sumber yang dikutip di isi laporan.',
                [
                    $context->makeFinding(
                        rule: $rule,
                        message: 'Tambahkan sumber yang dikutip ke dalam Daftar Pustaka.',
                        evidence: ['source_type' => 'rule_engine', 'bibliography_entries' => 0],
                        sectionCode: 'DAFTAR-PUSTAKA',
                    ),
                ],
                ['source_type' => 'rule_engine', 'bibliography_entries' => 0]
            );
        }

        $bodyText = $this->concatBlocksText($this->chapterParagraphBlocks($context));
        $citations = $this->extractInlineCitations($bodyText);

        if ($citations === []) {
            return RuleEvaluationResult::needsHumanReview(
                'Tidak ditemukan pola sitasi (Penulis, Tahun) pada BAB I–IV; kesesuaian '.count($entries).' entri Daftar Pustaka perlu diverifikasi pembimbing.',
                [
                    'source_type' => 'rule_engine',
                    'bibliography_entries' => count($entries),
                    'inline_citations_detected' => 0,
                ]
            );
        }

        $bibNormalized = array_map(
            static fn (array $entry): string => mb_strtolower($entry['text'], 'UTF-8'),
            $entries
        );

        $unmatchedCitations = [];
        foreach ($citations as $citation) {
            $surname = mb_strtolower($citation['author'], 'UTF-8');
            $year = $citation['year'];
            $found = false;

            foreach ($bibNormalized as $bibText) {
                if (str_contains($bibText, $surname) && ($year === '' || str_contains($bibText, $year))) {
                    $found = true;
                    break;
                }
            }

            if (! $found) {
                $unmatchedCitations[] = $citation['raw'];
            }
        }

        if ($unmatchedCitations === []) {
            return RuleEvaluationResult::passed(
                'Seluruh '.count($citations).' pola sitasi yang terdeteksi memiliki padanan kata kunci penulis/tahun pada Daftar Pustaka.',
                [
                    'source_type' => 'rule_engine',
                    'bibliography_entries' => count($entries),
                    'inline_citations_detected' => count($citations),
                    'note' => 'Verifikasi manusia tetap dianjurkan untuk parafrasa tanpa tanda kurung sitasi.',
                ]
            );
        }

        return RuleEvaluationResult::needsHumanReview(
            count($unmatchedCitations).' pola sitasi di isi laporan tidak ditemukan kecocokan langsung pada Daftar Pustaka; mohon verifikasi manual.',
            [
                'source_type' => 'rule_engine',
                'bibliography_entries' => count($entries),
                'inline_citations_detected' => count($citations),
                'unmatched_citations' => array_slice(array_values(array_unique($unmatchedCitations)), 0, 15),
                'note' => 'Pencocokan teks otomatis dapat melewatkan singkatan instansi atau format nama terbalik.',
            ]
        );
    }

    /**
     * REF-006: Urutan alfabetis Daftar Pustaka.
     */
    private function evaluateBibliographyAlphabetical(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        if (! $context->structure->hasSection('DAFTAR-PUSTAKA')) {
            return RuleEvaluationResult::notApplicable(
                'Bagian Daftar Pustaka tidak terdeteksi.',
                ['source_type' => 'rule_engine']
            );
        }

        $entries = $this->extractBibliographyEntries($context);
        if (count($entries) === 0) {
            return RuleEvaluationResult::finding(
                'Bagian Daftar Pustaka kosong sehingga urutan alfabetis tidak dapat dipenuhi.',
                [
                    $context->makeFinding(
                        rule: $rule,
                        message: 'Isi Daftar Pustaka dan urutkan secara alfabetis.',
                        evidence: ['source_type' => 'rule_engine', 'entry_count' => 0],
                        sectionCode: 'DAFTAR-PUSTAKA',
                    ),
                ],
                ['source_type' => 'rule_engine', 'entry_count' => 0]
            );
        }

        if (count($entries) === 1) {
            return RuleEvaluationResult::passed(
                'Hanya terdapat 1 entri Daftar Pustaka (urutan alfabetis otomatis terpenuhi).',
                ['source_type' => 'rule_engine', 'entry_count' => 1]
            );
        }

        $findings = [];
        $previousKey = null;
        $previousPreview = '';

        foreach ($entries as $entry) {
            $key = $this->bibliographySortKey($entry['text']);
            if ($key === '') {
                continue;
            }

            if ($previousKey !== null && strcmp($previousKey, $key) > 0) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: "Urutan alfabetis Daftar Pustaka tidak sesuai: entri '{$this->shortPreview($entry['text'])}' muncul setelah '{$previousPreview}'.",
                    evidence: [
                        'source_type' => 'rule_engine',
                        'previous_sort_key' => $previousKey,
                        'current_sort_key' => $key,
                    ],
                    block: $entry['block'],
                    sectionCode: 'DAFTAR-PUSTAKA',
                    suggestion: 'Urutkan entri Daftar Pustaka secara alfabetis (A–Z) berdasarkan nama penulis pertama atau nama instansi.',
                );
            }

            $previousKey = $key;
            $previousPreview = $this->shortPreview($entry['text']);
        }

        if ($findings === []) {
            return RuleEvaluationResult::passed(
                'Seluruh '.count($entries).' entri Daftar Pustaka tersusun sesuai urutan alfabetis A–Z.',
                ['source_type' => 'rule_engine', 'entry_count' => count($entries)]
            );
        }

        return RuleEvaluationResult::finding(
            'Ditemukan '.count($findings).' ketidaksesuaian urutan alfabetis pada Daftar Pustaka.',
            InspectionRuleEvaluatorContext::limitFindings($findings, 15),
            ['source_type' => 'rule_engine', 'entry_count' => count($entries)]
        );
    }

    /**
     * REF-007: Kelengkapan elemen bibliografi dasar pada setiap entri Daftar Pustaka.
     */
    private function evaluateBibliographyElements(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        if (! $context->structure->hasSection('DAFTAR-PUSTAKA')) {
            return RuleEvaluationResult::notApplicable(
                'Bagian Daftar Pustaka tidak terdeteksi.',
                ['source_type' => 'content_rubric']
            );
        }

        $entries = $this->extractBibliographyEntries($context);
        if ($entries === []) {
            return RuleEvaluationResult::finding(
                'Daftar Pustaka ditemukan namun belum memuat entri bibliografi.',
                [
                    $context->makeFinding(
                        rule: $rule,
                        message: 'Tambahkan entri Daftar Pustaka yang memuat penulis, tahun, judul, dan penerbit/sumber.',
                        evidence: ['source_type' => 'content_rubric', 'entry_count' => 0],
                        sectionCode: 'DAFTAR-PUSTAKA',
                    ),
                ],
                ['source_type' => 'content_rubric', 'entry_count' => 0]
            );
        }

        $findings = [];
        foreach ($entries as $entry) {
            $text = $entry['text'];
            $missing = [];

            if (! $this->hasAuthorPrefix($text)) {
                $missing[] = 'penulis/instansi';
            }

            if (preg_match('/\b(19|20)\d{2}\b/', $text) !== 1 && stripos($text, 't.t.') === false) {
                $missing[] = 'tahun terbit';
            }

            if ($this->countWords($this->stripUrlsAndEmails($text)) < 4) {
                $missing[] = 'judul/detail pustaka yang memadai';
            }

            $hasSourceIndicator = $this->isInternetReference($text)
                || str_contains($text, ':')
                || preg_match('/\b(vol\.?|no\.?|jurnal|prosiding|ed\.?|press|penerbit|smk|universitas|pt\.?|cv\.?|jakarta|bandung|bogor|yogyakarta|surabaya|semarang|malang|depok|bekasi)\b/i', $text) === 1;

            if (! $hasSourceIndicator) {
                $missing[] = 'kota/penerbit/sumber publikasi';
            }

            if ($missing !== []) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Elemen bibliografi entri Daftar Pustaka belum lengkap: '.implode(', ', $missing).'.',
                    evidence: ['source_type' => 'content_rubric', 'missing_elements' => $missing],
                    block: $entry['block'],
                    sectionCode: 'DAFTAR-PUSTAKA',
                    suggestion: 'Lengkapi entri sesuai format pedoman (penulis, tahun, judul, kota/penerbit atau detail jurnal/URL).',
                );
            }
        }

        if ($findings === []) {
            return RuleEvaluationResult::passed(
                'Seluruh '.count($entries).' entri Daftar Pustaka memenuhi elemen bibliografi dasar.',
                [
                    'source_type' => 'content_rubric',
                    'entry_count' => count($entries),
                    'note' => 'Tanda baca rinci (titik/koma/miring) tetap menyesuaikan jenis sumber dan verifikasi pembimbing.',
                ]
            );
        }

        return RuleEvaluationResult::finding(
            count($findings).' dari '.count($entries).' entri Daftar Pustaka belum memuat elemen bibliografi minimum.',
            InspectionRuleEvaluatorContext::limitFindings($findings, 15),
            ['source_type' => 'content_rubric', 'entry_count' => count($entries)]
        );
    }

    /**
     * APP-001: Lampiran merupakan materi pelengkap terkait laporan.
     */
    private function evaluateAppendixContent(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        if (! $context->structure->hasSection('LAMPIRAN')) {
            return RuleEvaluationResult::notApplicable(
                'Bagian Lampiran tidak terdeteksi (ketiadaan bagian ditangani STR-017).',
                ['source_type' => 'rule_engine']
            );
        }

        $blocks = $this->sectionContentBlocks($context, 'LAMPIRAN', true, true);
        $textCount = 0;
        $imageCount = 0;
        $tableCount = 0;
        $combinedText = '';

        foreach ($blocks as $block) {
            $type = $block['block_type'];
            if ($type === DocumentBlockType::Image->value) {
                $imageCount++;
            } elseif ($type === DocumentBlockType::Table->value) {
                $tableCount++;
            } elseif (trim((string) ($block['text_content'] ?? '')) !== '') {
                $textCount++;
                $combinedText .= ' '.(string) $block['text_content'];
            }
        }

        if ($textCount === 0 && $imageCount === 0 && $tableCount === 0) {
            return RuleEvaluationResult::finding(
                'Judul LAMPIRAN ditemukan, tetapi belum ada materi teks, gambar, atau tabel pendukung di dalamnya.',
                [
                    $context->makeFinding(
                        rule: $rule,
                        message: 'Bagian Lampiran masih kosong.',
                        evidence: ['source_type' => 'rule_engine', 'text_blocks' => 0, 'images' => 0, 'tables' => 0],
                        sectionCode: 'LAMPIRAN',
                        suggestion: 'Tambahkan jurnal kegiatan Prakerin, grafik, skema, dokumen, atau foto dokumentasi PKL yang relevan.',
                    ),
                ],
                ['source_type' => 'rule_engine', 'text_blocks' => 0, 'images' => 0, 'tables' => 0]
            );
        }

        $lower = mb_strtolower($combinedText, 'UTF-8');
        $matchedKinds = [];
        foreach (['jurnal', 'prakerin', 'pkl', 'grafik', 'skema', 'dokumen', 'foto', 'dokumentasi', 'absen', 'daftar hadir', 'sertifikat', 'nilai', 'denah', 'surat'] as $keyword) {
            if (str_contains($lower, $keyword)) {
                $matchedKinds[] = $keyword;
            }
        }

        return RuleEvaluationResult::needsHumanReview(
            'Bagian Lampiran memuat materi pelengkap (teks: '.$textCount.', gambar: '.$imageCount.', tabel: '.$tableCount.'); relevansi materi perlu dikonfirmasi pembimbing.',
            [
                'source_type' => 'rule_engine',
                'text_blocks' => $textCount,
                'images' => $imageCount,
                'tables' => $tableCount,
                'detected_keywords' => $matchedKinds,
            ]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function languageTargetBlocks(InspectionRuleEvaluatorContext $context): array
    {
        $filtered = [];

        foreach ($context->blocks as $block) {
            if ($block['block_type'] !== DocumentBlockType::Paragraph->value) {
                continue;
            }

            if ($context->isTocBlock($block)) {
                continue;
            }

            $text = trim((string) ($block['text_content'] ?? ''));
            if ($text === '') {
                continue;
            }

            $sectionCode = $context->sectionCodeForBlockOrder((int) $block['block_order']);
            if ($sectionCode !== null && in_array($sectionCode, self::EXCLUDED_LANGUAGE_SECTIONS, true)) {
                continue;
            }

            $filtered[] = $block;
        }

        return $filtered;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chapterParagraphBlocks(InspectionRuleEvaluatorContext $context): array
    {
        $hasAnyChapter = false;
        foreach (self::BODY_CHAPTER_SECTIONS as $code) {
            if ($context->structure->hasSection($code)) {
                $hasAnyChapter = true;
                break;
            }
        }

        $filtered = [];
        foreach ($context->blocks as $block) {
            if ($block['block_type'] !== DocumentBlockType::Paragraph->value) {
                continue;
            }

            if ($context->isTocBlock($block) || trim((string) ($block['text_content'] ?? '')) === '') {
                continue;
            }

            $sectionCode = $context->sectionCodeForBlockOrder((int) $block['block_order']);

            if ($hasAnyChapter) {
                if ($sectionCode !== null && in_array($sectionCode, self::BODY_CHAPTER_SECTIONS, true)) {
                    $filtered[] = $block;
                }
            } elseif ($sectionCode === null || ! in_array($sectionCode, self::EXCLUDED_LANGUAGE_SECTIONS, true)) {
                $filtered[] = $block;
            }
        }

        return $filtered;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sectionContentBlocks(
        InspectionRuleEvaluatorContext $context,
        string $sectionCode,
        bool $skipHeadings = true,
        bool $includeMedia = false
    ): array {
        $section = $context->structure->getSection($sectionCode);
        if ($section === null) {
            return [];
        }

        $skipOrders = [];
        foreach (['heading_block_order', 'title_block_order'] as $key) {
            if (isset($section[$key]) && is_int($section[$key])) {
                $skipOrders[$section[$key]] = true;
            }
        }
        foreach ($section['heading_blocks'] ?? [] as $headingBlock) {
            $order = (int) ($headingBlock['block_order'] ?? 0);
            if ($order > 0) {
                $skipOrders[$order] = true;
            }
        }

        $result = [];
        foreach ($section['blocks'] ?? [] as $block) {
            $order = (int) ($block['block_order'] ?? 0);
            if (isset($skipOrders[$order]) || $context->isTocBlock($block)) {
                continue;
            }

            $type = $block['block_type'];
            if ($type === DocumentBlockType::Heading->value && $skipHeadings) {
                continue;
            }

            if ($type === DocumentBlockType::PageBreak->value) {
                continue;
            }

            if ($includeMedia && in_array($type, [DocumentBlockType::Image->value, DocumentBlockType::Table->value], true)) {
                $result[] = $block;
                continue;
            }

            if ($type === DocumentBlockType::Paragraph->value && trim((string) ($block['text_content'] ?? '')) !== '') {
                $result[] = $block;
            } elseif (! $skipHeadings && $type === DocumentBlockType::Heading->value && trim((string) ($block['text_content'] ?? '')) !== '') {
                $result[] = $block;
            }
        }

        return $result;
    }

    /**
     * @return list<array{block: array<string, mixed>, text: string}>
     */
    private function extractBibliographyEntries(InspectionRuleEvaluatorContext $context): array
    {
        $blocks = $this->sectionContentBlocks($context, 'DAFTAR-PUSTAKA', true, false);
        $entries = [];

        foreach ($blocks as $block) {
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($block['text_content'] ?? '')));
            if ($text === '' || mb_strlen($text, 'UTF-8') < 5) {
                continue;
            }

            $entries[] = [
                'block' => $block,
                'text' => $text,
            ];
        }

        return $entries;
    }

    /**
     * @return list<array{token: string, offset: int}>
     */
    private function extractTokensWithOffsets(string $text): array
    {
        $count = preg_match_all(
            '/(?<![\p{L}\p{N}])([\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*)(?![\p{L}\p{N}])/u',
            $text,
            $matches,
            PREG_OFFSET_CAPTURE
        );

        if ($count === false || $count === 0) {
            return [];
        }

        $tokens = [];
        foreach ($matches[1] as $match) {
            $tokens[] = [
                'token' => (string) $match[0],
                'offset' => (int) $match[1],
            ];
        }

        return $tokens;
    }

    /**
     * @param  list<string>  $ignoreTerms
     */
    private function shouldCheckInDictionary(string $token, string $fullText, int $byteOffset, array $ignoreTerms): bool
    {
        if (mb_strlen($token, 'UTF-8') < 3) {
            return false;
        }

        // Lewati token yang mengandung angka atau campuran kode teknis (mis. RJ45, IPv4, 2026)
        if (preg_match('/\d/', $token) === 1) {
            return false;
        }

        // Lewati singkatan/akronim huruf kapital penuh pendek (2-8 huruf)
        if (preg_match('/^[A-Z]{2,8}$/', $token) === 1) {
            return false;
        }

        // Lewati angka Romawi kecil/besar pendek (mis. iii, viii, xii)
        if (preg_match('/^[ivxlcdm]{2,7}$/i', $token) === 1 && $this->isRomanNumeral($token)) {
            return false;
        }

        // Lewati istilah teknis TKJ/OTKP/PKL dan ignore_terms aturan
        if ($this->dictionary->isTechnicalOrIgnored($token, $ignoreTerms)) {
            return false;
        }

        // Lewati dugaan nama diri / merek / instansi (huruf awal kapital di tengah kalimat)
        $isProperCase = preg_match('/^\p{Lu}[\p{Ll}]+(?:-\p{Lu}[\p{Ll}]+)*$/u', $token) === 1;
        if ($isProperCase && ! $this->isAtSentenceStart($fullText, $byteOffset)) {
            return false;
        }

        return true;
    }

    private function isAtSentenceStart(string $text, int $byteOffset): bool
    {
        if ($byteOffset <= 0) {
            return true;
        }

        $prefix = rtrim(substr($text, 0, $byteOffset));
        if ($prefix === '') {
            return true;
        }

        if (preg_match('/[.!?:"“(\[\n–—•-]$/u', $prefix) === 1) {
            return true;
        }

        // Penomoran daftar seperti "1." atau "a)" di awal baris
        if (preg_match('/(?:^|\n)\s*(?:\d+|[a-zA-Z])[.)]$/u', $prefix) === 1) {
            return true;
        }

        return false;
    }

    private function isRomanNumeral(string $token): bool
    {
        return preg_match('/^m{0,3}(cm|cd|d?c{0,3})(xc|xl|l?x{0,3})(ix|iv|v?i{0,3})$/i', $token) === 1;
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
            || $this->isListItemText($text);
    }

    private function isListItemText(string $text): bool
    {
        return preg_match('/^\s*(?:[-•*–—]|\d+[.)]|[a-zA-Z][.)])\s+/u', $text) === 1;
    }

    private function isAllUppercaseLetters(string $text): bool
    {
        $lettersOnly = preg_replace('/[^\p{L}]+/u', '', $text) ?? '';
        if ($lettersOnly === '') {
            return true;
        }

        return mb_strtoupper($lettersOnly, 'UTF-8') === $lettersOnly;
    }

    private function classifyBibliographyEntry(string $text): string
    {
        if ($this->isInternetReference($text)) {
            return 'website';
        }

        if (preg_match('/\b(ensiklopedia|encyclopedia)\b/i', $text) === 1) {
            return 'ensiklopedia';
        }

        if (preg_match('/\b(jurnal|journal|vol\.?|majalah|prosiding|issn)\b/i', $text) === 1) {
            return 'jurnal_majalah';
        }

        if (preg_match('/\b(surat kabar|koran|kompas|tempo|republika|tribun|detik|hlm\.?\s*\d+\s*kolom)\b/i', $text) === 1) {
            return 'surat_kabar';
        }

        return 'buku_atau_umum';
    }

    private function isInternetReference(string $text): bool
    {
        return preg_match('/(?:https?:\/\/|www\.|\bdiakses\b|\bdiunduh\b|\bretrieved\b)/i', $text) === 1;
    }

    private function hasAuthorPrefix(string $text): bool
    {
        $cleaned = preg_replace('/^\s*(?:\[\d+\]|\d+[.)]|[-•*])\s+/u', '', $text) ?? $text;

        return preg_match('/^[\p{Lu}][\p{L}\'.\s,&-]{1,}/u', trim($cleaned)) === 1;
    }

    private function hasWebTitleSegment(string $text): bool
    {
        $withoutUrl = $this->stripUrlsAndEmails($text);
        $withoutAccess = preg_replace('/\b(diakses|diunduh|retrieved|accessed)\b.*$/iu', '', $withoutUrl) ?? $withoutUrl;

        return $this->countWords($withoutAccess) >= 3;
    }

    /**
     * @return list<array{author: string, year: string, raw: string}>
     */
    private function extractInlineCitations(string $text): array
    {
        $citations = [];
        $seen = [];

        // Pola 1: (Penulis, 2022) atau (Penulis dkk., 2022: 14)
        if (preg_match_all('/\(([A-Z][\p{L}-]+)(?:\s+(?:dkk\.?|et\s+al\.?|&|dan)\s*[A-Za-z.\s-]*)?,\s*((?:19|20)\d{2})[^)]*\)/u', $text, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $raw = trim((string) $match[0]);
                if (! isset($seen[$raw])) {
                    $seen[$raw] = true;
                    $citations[] = [
                        'author' => (string) $match[1],
                        'year' => (string) $match[2],
                        'raw' => $raw,
                    ];
                }
            }
        }

        // Pola 2: Penulis (2022)
        if (preg_match_all('/\b([A-Z][\p{L}-]{2,})\s+\(((?:19|20)\d{2})(?:[^)]*)\)/u', $text, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $author = (string) $match[1];
                if (in_array(mb_strtolower($author, 'UTF-8'), ['tahun', 'mei', 'juni', 'juli', 'smk', 'bab'], true)) {
                    continue;
                }

                $raw = trim((string) $match[0]);
                if (! isset($seen[$raw])) {
                    $seen[$raw] = true;
                    $citations[] = [
                        'author' => $author,
                        'year' => (string) $match[2],
                        'raw' => $raw,
                    ];
                }
            }
        }

        return $citations;
    }

    private function bibliographySortKey(string $text): string
    {
        $cleaned = preg_replace('/^\s*(?:\[\d+\]|\d+[.)]|[-•*])\s+/u', '', $text) ?? $text;
        $cleaned = ltrim($cleaned, "\"'“‘([ ");
        $cleaned = mb_strtolower($cleaned, 'UTF-8');
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = trim((string) preg_replace('/\s+/u', ' ', $cleaned));

        return $cleaned;
    }

    private function shortPreview(string $text): string
    {
        return mb_strlen($text, 'UTF-8') <= 55
            ? $text
            : rtrim(mb_substr($text, 0, 52, 'UTF-8')).'...';
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    private function concatBlocksText(array $blocks): string
    {
        $parts = [];
        foreach ($blocks as $block) {
            $text = trim((string) ($block['text_content'] ?? ''));
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return implode("\n", $parts);
    }

    /**
     * @param  list<string>  $needles
     */
    private function containsAny(string $haystackLower, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystackLower, $needle)) {
                return true;
            }
        }

        return false;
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

    /**
     * @return list<string>
     */
    private function stringListParam(InspectionRule $rule, string $key): array
    {
        $raw = $this->params($rule)[$key] ?? [];
        if (! is_array($raw)) {
            return [];
        }

        $items = [];
        foreach ($raw as $item) {
            $value = trim((string) $item);
            if ($value !== '') {
                $items[] = $value;
            }
        }

        return $items;
    }

    private function floatValue(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return (float) trim($value);
        }

        return null;
    }
}