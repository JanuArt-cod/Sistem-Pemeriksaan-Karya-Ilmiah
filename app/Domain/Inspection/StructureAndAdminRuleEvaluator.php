<?php

namespace App\Domain\Inspection;

use App\Enums\DocumentBlockType;
use App\Enums\InspectionRuleCheckMethod;
use App\Models\InspectionRule;

class StructureAndAdminRuleEvaluator
{
    /**
     * @var list<string>
     */
    public const SUPPORTED_RULE_CODES = [
        'STR-001', 'STR-002', 'STR-003', 'STR-004', 'STR-005', 'STR-006',
        'STR-007', 'STR-008', 'STR-009', 'STR-010', 'STR-011', 'STR-012',
        'STR-013', 'STR-014', 'STR-015', 'STR-016', 'STR-017',
        'COV-001', 'COV-002', 'COV-003', 'COV-004', 'COV-005', 'COV-006',
        'COV-007', 'COV-008', 'COV-009',
        'ADM-001', 'ADM-002', 'ADM-003', 'ADM-004', 'ADM-005', 'ADM-006',
    ];

    /**
     * Pemetaan aturan STR-001 s.d. STR-017 ke kode bagian kanonik DocumentStructureAnalyzer.
     *
     * @var array<string, array{section_code: string, label: string, missing_message: string, suggestion: string}>
     */
    private const STRUCTURE_RULES = [
        'STR-001' => [
            'section_code' => 'COVER',
            'label' => 'Sampul / Cover',
            'missing_message' => 'Halaman sampul/cover tidak terdeteksi.',
            'suggestion' => 'Pastikan halaman sampul tersedia dan memuat judul, tulisan LAPORAN PKL, nama/NIS, logo, kompetensi keahlian, sekolah, kota, dan tahun.',
        ],
        'STR-002' => [
            'section_code' => 'HALAMAN-JUDUL',
            'label' => 'Halaman Judul',
            'missing_message' => 'Halaman judul (cover dalam) tidak terdeteksi.',
            'suggestion' => 'Tambahkan halaman judul setelah cover dengan isi sama seperti cover dan bernomor Romawi kecil i.',
        ],
        'STR-003' => [
            'section_code' => 'LEMBAR-PERSETUJUAN',
            'label' => 'Halaman Persetujuan',
            'missing_message' => 'Halaman persetujuan tidak terdeteksi.',
            'suggestion' => 'Tambahkan Lembar Persetujuan sebelum Lembar Pengesahan.',
        ],
        'STR-004' => [
            'section_code' => 'LEMBAR-PENGESAHAN',
            'label' => 'Halaman Pengesahan',
            'missing_message' => 'Lembar pengesahan tidak terdeteksi.',
            'suggestion' => 'Tambahkan Lembar Pengesahan sesuai format contoh pedoman.',
        ],
        'STR-005' => [
            'section_code' => 'RIWAYAT-HIDUP',
            'label' => 'Riwayat Hidup',
            'missing_message' => 'Bagian Riwayat Hidup tidak terdeteksi.',
            'suggestion' => 'Tambahkan halaman Riwayat Hidup penulis beserta tempat foto 3×4.',
        ],
        'STR-006' => [
            'section_code' => 'IDENTITAS-SEKOLAH',
            'label' => 'Identitas Sekolah',
            'missing_message' => 'Bagian Identitas Sekolah tidak terdeteksi.',
            'suggestion' => 'Tambahkan halaman Identitas Sekolah sesuai rincian pada pedoman.',
        ],
        'STR-007' => [
            'section_code' => 'IDENTITAS-TEMPAT-PKL',
            'label' => 'Identitas Tempat PKL',
            'missing_message' => 'Bagian Identitas Tempat PKL tidak terdeteksi.',
            'suggestion' => 'Tambahkan halaman Identitas Tempat PKL (perusahaan/instansi).',
        ],
        'STR-008' => [
            'section_code' => 'KATA-PENGANTAR',
            'label' => 'Kata Pengantar',
            'missing_message' => 'Bagian Kata Pengantar tidak terdeteksi.',
            'suggestion' => 'Tambahkan Kata Pengantar sebelum Daftar Gambar/Tabel/Isi.',
        ],
        'STR-009' => [
            'section_code' => 'DAFTAR-GAMBAR',
            'label' => 'Daftar Gambar',
            'missing_message' => 'Bagian Daftar Gambar tidak terdeteksi.',
            'suggestion' => 'Tambahkan Daftar Gambar yang berurutan dan memuat nomor halaman bila laporan memuat gambar.',
        ],
        'STR-010' => [
            'section_code' => 'DAFTAR-TABEL',
            'label' => 'Daftar Tabel',
            'missing_message' => 'Bagian Daftar Tabel tidak terdeteksi.',
            'suggestion' => 'Tambahkan Daftar Tabel yang berurutan dan memuat nomor halaman bila laporan memuat tabel.',
        ],
        'STR-011' => [
            'section_code' => 'DAFTAR-ISI',
            'label' => 'Daftar Isi',
            'missing_message' => 'Bagian Daftar Isi tidak terdeteksi.',
            'suggestion' => 'Tambahkan Daftar Isi sesuai urutan bagian dan nomor halaman sebenarnya.',
        ],
        'STR-012' => [
            'section_code' => 'BAB-I',
            'label' => 'BAB I Pendahuluan',
            'missing_message' => 'Bagian BAB I (Pendahuluan) tidak terdeteksi.',
            'suggestion' => 'Tambahkan BAB I PENDAHULUAN di luar entri Daftar Isi.',
        ],
        'STR-013' => [
            'section_code' => 'BAB-II',
            'label' => 'BAB II Gambaran Umum Instansi',
            'missing_message' => 'Bagian BAB II (Gambaran Umum Instansi) tidak terdeteksi.',
            'suggestion' => 'Tambahkan BAB II dengan susunan A. Sejarah Singkat Instansi, B. Visi dan Misi, C. Struktur Organisasi, dan D. Tata Tertib dan Disiplin Kerja.',
        ],
        'STR-014' => [
            'section_code' => 'BAB-III',
            'label' => 'BAB III Pembahasan',
            'missing_message' => 'Bagian BAB III (Pembahasan) tidak terdeteksi.',
            'suggestion' => 'Tambahkan BAB III PEMBAHASAN sesuai topik/judul laporan PKL.',
        ],
        'STR-015' => [
            'section_code' => 'BAB-IV',
            'label' => 'BAB IV Penutup',
            'missing_message' => 'Bagian BAB IV (Penutup) tidak terdeteksi.',
            'suggestion' => 'Tambahkan BAB IV PENUTUP yang memuat Kesimpulan dan Saran.',
        ],
        'STR-016' => [
            'section_code' => 'DAFTAR-PUSTAKA',
            'label' => 'Daftar Pustaka',
            'missing_message' => 'Bagian Daftar Pustaka tidak terdeteksi.',
            'suggestion' => 'Tambahkan Daftar Pustaka yang disusun alfabetis sesuai sumber yang dikutip.',
        ],
        'STR-017' => [
            'section_code' => 'LAMPIRAN',
            'label' => 'Lampiran',
            'missing_message' => 'Bagian Lampiran tidak terdeteksi.',
            'suggestion' => 'Tambahkan bagian Lampiran (misalnya jurnal Prakerin, grafik, skema, dokumen, atau foto pendukung).',
        ],
    ];

    /**
     * @var list<string>
     */
    private const INDONESIAN_MONTHS = [
        'januari', 'februari', 'maret', 'april', 'mei', 'juni',
        'juli', 'agustus', 'september', 'oktober', 'november', 'nopember', 'desember',
    ];

    /**
     * @var list<string>
     */
    private const DEFAULT_CITY_KEYWORDS = [
        'bogor', 'jakarta', 'depok', 'tangerang', 'bekasi', 'bandung',
        'surabaya', 'semarang', 'yogyakarta', 'jogja', 'cibinong', 'cirebon',
        'sukabumi', 'karawang', 'serang', 'cilegon', 'medan', 'makassar',
    ];

    public function supports(string $ruleCode): bool
    {
        return in_array(strtoupper(trim($ruleCode)), self::SUPPORTED_RULE_CODES, true);
    }

    public function evaluate(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $code = strtoupper(trim((string) $rule->rule_code));
        $method = $rule->check_method;

        if ($method === InspectionRuleCheckMethod::Manual && $code !== 'COV-009') {
            return RuleEvaluationResult::needsHumanReview(
                "Aturan {$code} dikonfigurasi untuk verifikasi manual pembimbing.",
                ['rule_code' => $code, 'reason' => 'manual_check_method']
            );
        }

        if (isset(self::STRUCTURE_RULES[$code])) {
            return $this->evaluateStructureSection($rule, $context, self::STRUCTURE_RULES[$code]);
        }

        return match ($code) {
            'COV-001' => $this->evaluateCoverTitle($rule, $context),
            'COV-002' => $this->evaluateCoverLaporanPklLabel($rule, $context),
            'COV-003' => $this->evaluateCoverSubmissionReason($rule, $context),
            'COV-004' => $this->evaluateCoverAuthorAndNis($rule, $context),
            'COV-005' => $this->evaluateCoverLogo($rule, $context),
            'COV-006' => $this->evaluateCoverProgramSchoolCityYear($rule, $context),
            'COV-007' => $this->evaluateCoverTitleFontSize($rule, $context),
            'COV-008' => $this->evaluateTitlePageRomanNumbering($rule, $context),
            'COV-009' => $this->evaluateManualCoverColor($rule),
            'ADM-001' => $this->evaluateApprovalPage($rule, $context),
            'ADM-002' => $this->evaluateRatificationPage($rule, $context),
            'ADM-003' => $this->evaluateCurriculumVitaePrivacySafe($rule, $context),
            'ADM-004' => $this->evaluateSchoolIdentity($rule, $context),
            'ADM-005' => $this->evaluateCompanyIdentity($rule, $context),
            'ADM-006' => $this->evaluatePrefaceRubric($rule, $context),
            default => RuleEvaluationResult::error(
                "Evaluator struktur/administrasi belum mendukung kode aturan {$code}.",
                ['rule_code' => $code]
            ),
        };
    }

    /**
     * @param  array{section_code: string, label: string, missing_message: string, suggestion: string}  $spec
     */
    private function evaluateStructureSection(
        InspectionRule $rule,
        InspectionRuleEvaluatorContext $context,
        array $spec
    ): RuleEvaluationResult {
        $sectionCode = $spec['section_code'];
        $label = $spec['label'];
        $section = $context->structure->getSection($sectionCode);
        $params = $this->params($rule);

        if ($section === null) {
            if ($sectionCode === 'DAFTAR-GAMBAR' && ! $this->boolParam($params, 'require_always', false)) {
                $imageCount = $this->countBodyMediaBlocks($context, DocumentBlockType::Image->value);

                if ($imageCount === 0) {
                    return RuleEvaluationResult::needsHumanReview(
                        'Daftar Gambar tidak ditemukan dan tidak ada objek gambar yang terdeteksi di isi laporan; konfirmasi apakah Daftar Gambar tetap diperlukan.',
                        [
                            'section_code' => $sectionCode,
                            'detected' => false,
                            'body_image_count' => 0,
                            'ignored_candidates' => $this->ignoredCandidatesMatching($context, $sectionCode),
                        ]
                    );
                }
            }

            if ($sectionCode === 'DAFTAR-TABEL' && ! $this->boolParam($params, 'require_always', false)) {
                $tableCount = $this->countBodyMediaBlocks($context, DocumentBlockType::Table->value);

                if ($tableCount === 0) {
                    return RuleEvaluationResult::needsHumanReview(
                        'Daftar Tabel tidak ditemukan dan tidak ada tabel yang terdeteksi di isi laporan; konfirmasi apakah Daftar Tabel tetap diperlukan.',
                        [
                            'section_code' => $sectionCode,
                            'detected' => false,
                            'body_table_count' => 0,
                            'ignored_candidates' => $this->ignoredCandidatesMatching($context, $sectionCode),
                        ]
                    );
                }
            }

            $message = $rule->failure_message ?: $spec['missing_message'];
            $finding = $context->makeFinding(
                rule: $rule,
                message: $message,
                evidence: [
                    'section_code' => $sectionCode,
                    'detected' => false,
                    'actual_section_order' => $context->structure->sectionOrder,
                    'ignored_candidates_count' => count($this->ignoredCandidatesMatching($context, $sectionCode)),
                ],
                sectionCode: $sectionCode,
                suggestion: $spec['suggestion']
            );

            return RuleEvaluationResult::finding(
                $message,
                [$finding],
                [
                    'section_code' => $sectionCode,
                    'detected' => false,
                    'actual_section_order' => $context->structure->sectionOrder,
                ]
            );
        }

        $headingBlock = $section['heading_blocks'][0] ?? null;
        $contentBlocks = $this->nonHeadingContentBlocks($section, $sectionCode);
        $detectedSubsections = array_keys($section['subsections'] ?? []);
        $meta = [
            'section_code' => $sectionCode,
            'detected' => true,
            'detection_source' => $section['detection_source'] ?? null,
            'heading_block_order' => $section['heading_block_order'] ?? null,
            'numbering_style' => $section['numbering_style'] ?? null,
            'content_block_count' => count($contentBlocks),
            'detected_subsections' => $detectedSubsections,
            'is_out_of_order' => $context->structure->isOutOfOrder($sectionCode),
            'is_ambiguous' => (bool) ($section['is_ambiguous'] ?? false),
        ];

        if ($sectionCode === 'DAFTAR-ISI') {
            $meta['toc_blocks_count'] = count($context->structure->tocBlocks);
            $meta['has_toc_sdt'] = (bool) ($context->docxMetadata['has_toc_sdt'] ?? false);
        }

        if ($sectionCode === 'BAB-II' && count($detectedSubsections) > 4) {
            $meta['d029_note'] = 'Sesuai keputusan D-029, struktur BAB II adalah A. Sejarah Singkat, B. Visi dan Misi, C. Struktur Organisasi, dan D. Tata Tertib dan Disiplin Kerja.';
        }

        if ($sectionCode === 'COVER' && ($section['is_ambiguous'] ?? false) === true) {
            return RuleEvaluationResult::needsHumanReview(
                'Blok pra-isi terdeteksi sebagai kandidat sampul/cover, namun belum memuat penanda eksplisit "LAPORAN PKL"; perlu verifikasi pembimbing.',
                $meta
            );
        }

        $issues = [];

        if ($context->structure->isOutOfOrder($sectionCode)) {
            $issues[] = "posisi {$label} tidak sesuai urutan kerangka kanonik pedoman";
        }

        if (
            ! in_array($sectionCode, ['COVER', 'HALAMAN-JUDUL'], true)
            && $contentBlocks === []
            && ! ($sectionCode === 'DAFTAR-ISI' && ($context->docxMetadata['has_toc_sdt'] ?? false) === true)
        ) {
            $issues[] = "judul {$label} ditemukan tetapi tidak ada isi di bawahnya";
        }

        if (($section['numbering_style'] ?? null) === 'arabic') {
            $issues[] = "penomoran {$label} memakai angka Arab (seharusnya angka Romawi)";
        }

        if ($issues !== []) {
            $message = "Bagian {$label} ditemukan, namun: ".implode('; ', $issues).'.';
            $finding = $context->makeFinding(
                rule: $rule,
                message: $message,
                evidence: $meta,
                block: is_array($headingBlock) ? $headingBlock : null,
                sectionCode: $sectionCode,
                suggestion: $spec['suggestion']
            );

            return RuleEvaluationResult::finding($message, [$finding], $meta);
        }

        return RuleEvaluationResult::passed(
            "Bagian {$label} terdeteksi pada urutan yang sesuai.",
            $meta
        );
    }

    private function evaluateCoverTitle(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $cover = $context->structure->getSection('COVER');

        if ($cover === null) {
            return RuleEvaluationResult::notApplicable(
                'Halaman sampul (COVER) tidak terdeteksi; lengkapi aturan STR-001 terlebih dahulu.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $candidates = $this->findCoverTitleCandidates($cover['blocks'] ?? [], $context);

        if ($candidates === []) {
            $message = 'Judul laporan pada halaman cover tidak terdeteksi secara jelas.';
            $finding = $context->makeFinding(
                rule: $rule,
                message: $message,
                evidence: ['cover_blocks_checked' => count($cover['blocks'] ?? [])],
                sectionCode: 'COVER',
                suggestion: 'Cantumkan judul laporan PKL secara jelas pada bagian atas/tengah halaman sampul (font 14 pt).'
            );

            return RuleEvaluationResult::finding($message, [$finding], ['candidate_count' => 0]);
        }

        return RuleEvaluationResult::passed(
            'Judul laporan terdeteksi pada halaman cover.',
            [
                'candidate_count' => count($candidates),
                'candidate_block_orders' => array_map(static fn (array $b): int => (int) ($b['block_order'] ?? 0), $candidates),
                'title_excerpt' => InspectionRuleEvaluatorContext::excerpt((string) ($candidates[0]['text_content'] ?? ''), 120),
            ]
        );
    }

    private function evaluateCoverLaporanPklLabel(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $cover = $context->structure->getSection('COVER');

        if ($cover === null) {
            return RuleEvaluationResult::notApplicable(
                'Halaman sampul (COVER) tidak terdeteksi; lengkapi aturan STR-001 terlebih dahulu.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $text = $this->combinedSectionText($cover);

        if (preg_match('/\bLAPORAN\s+PKL\b/iu', $text) === 1) {
            return RuleEvaluationResult::passed(
                'Tulisan "LAPORAN PKL" ditemukan pada halaman cover.',
                ['matched_literal' => 'LAPORAN PKL']
            );
        }

        if (preg_match('/\bLAPORAN\s+(PRAKERIN|PRAKTIK\s+KERJA\s+LAPANG(?:AN)?)\b/iu', $text, $match) === 1) {
            return RuleEvaluationResult::needsHumanReview(
                "Ditemukan tulisan \"{$match[0]}\" pada cover, bukan tulisan persis \"LAPORAN PKL\"; konfirmasi kesesuaian dengan pembimbing.",
                ['matched_variant' => $match[0]]
            );
        }

        $message = 'Tulisan "LAPORAN PKL" tidak ditemukan pada halaman cover.';
        $finding = $context->makeFinding(
            rule: $rule,
            message: $message,
            evidence: ['matched_literal' => null],
            sectionCode: 'COVER',
            suggestion: 'Tambahkan tulisan "LAPORAN PKL" secara jelas pada halaman sampul sesuai pedoman.'
        );

        return RuleEvaluationResult::finding($message, [$finding], ['matched_literal' => null]);
    }

    private function evaluateCoverSubmissionReason(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $cover = $context->structure->getSection('COVER');

        if ($cover === null) {
            return RuleEvaluationResult::notApplicable(
                'Halaman sampul (COVER) tidak terdeteksi; lengkapi aturan STR-001 terlebih dahulu.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $text = $this->combinedSectionText($cover);
        $strongMatch = preg_match(
            '/(?:diajukan|disusun|sebagai)\s+(?:salah\s+satu\s+syarat|tugas\s+akhir|laporan\s+akhir|syarat\s+untuk|bukti\s+telah)|tugas\s+akhir\s+pelaksanaan\s+(?:pkl|prakerin)|memenuhi\s+(?:salah\s+satu\s+)?(?:syarat|tugas)/iu',
            $text
        ) === 1;

        if ($strongMatch) {
            return RuleEvaluationResult::passed(
                'Alasan pengajuan laporan terdeteksi pada halaman cover.',
                ['reason_indicator' => 'strong']
            );
        }

        $weakMatch = preg_match('/\b(syarat|tugas\s+akhir|pertanggungjawaban|diajukan|memenuhi)\b/iu', $text) === 1;

        if ($weakMatch) {
            return RuleEvaluationResult::needsHumanReview(
                'Ditemukan kata indikasi alasan pengajuan yang belum berbentuk kalimat lengkap pada cover; perlu verifikasi pembimbing.',
                ['reason_indicator' => 'weak']
            );
        }

        $message = 'Alasan pengajuan laporan (misalnya sebagai tugas akhir pelaksanaan PKL) tidak ditemukan pada cover.';
        $finding = $context->makeFinding(
            rule: $rule,
            message: $message,
            evidence: ['reason_indicator' => 'none'],
            sectionCode: 'COVER',
            suggestion: 'Tambahkan kalimat alasan pengajuan laporan pada cover, misalnya "Diajukan sebagai salah satu tugas akhir pelaksanaan Praktik Kerja Lapang (PKL)".'
        );

        return RuleEvaluationResult::finding($message, [$finding], ['reason_indicator' => 'none']);
    }

    private function evaluateCoverAuthorAndNis(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $cover = $context->structure->getSection('COVER');

        if ($cover === null) {
            return RuleEvaluationResult::notApplicable(
                'Halaman sampul (COVER) tidak terdeteksi; lengkapi aturan STR-001 terlebih dahulu.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $params = $this->params($rule);
        $expectedFontSize = $this->floatParam($params, 'font_size_pt', 12.0);
        $tolerance = $this->floatParam($params, 'tolerance_pt', 0.1);

        $textBlocks = $this->coverTextBlocks($cover['blocks'] ?? []);
        $extracted = $this->extractAuthorAndNisFromCover($textBlocks);

        $findings = [];
        $unresolvedFont = 0;

        if ($extracted['name_block'] === null) {
            $findings[] = $context->makeFinding(
                rule: $rule,
                message: 'Nama penyusun tidak terdeteksi secara jelas pada halaman cover.',
                evidence: ['field' => 'author_name', 'detected' => false],
                sectionCode: 'COVER',
                suggestion: 'Cantumkan nama lengkap penyusun dengan huruf kapital penuh ukuran 12 pt pada halaman cover.'
            );
        } else {
            $nameValue = $extracted['name_value'];
            $nameBlock = $extracted['name_block'];
            $issues = [];

            if (! $this->allLettersUppercase($nameValue)) {
                $issues[] = 'nama penyusun belum seluruhnya huruf kapital';
            }

            $fontCheck = $this->checkBlockFontSize($nameBlock, $context, $expectedFontSize, $tolerance);
            if ($fontCheck === 'unresolved') {
                $unresolvedFont++;
            } elseif ($fontCheck !== 'ok') {
                $issues[] = "ukuran font nama {$fontCheck} (seharusnya {$expectedFontSize} pt)";
            }

            if ($issues !== []) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Format nama penyusun pada cover belum sesuai: '.implode('; ', $issues).'.',
                    evidence: ['field' => 'author_name', 'issues' => $issues, 'expected_size_pt' => $expectedFontSize],
                    block: $nameBlock,
                    sectionCode: 'COVER',
                    suggestion: "Tulis nama penyusun dengan huruf kapital penuh dan ukuran font {$expectedFontSize} pt."
                );
            }
        }

        if ($extracted['nis_block'] === null) {
            $findings[] = $context->makeFinding(
                rule: $rule,
                message: 'Nomor Induk Siswa (NIS) tidak terdeteksi pada halaman cover.',
                evidence: ['field' => 'nis', 'detected' => false],
                sectionCode: 'COVER',
                suggestion: 'Cantumkan NIS siswa dengan huruf kapital penuh ukuran 12 pt di bawah nama penyusun.'
            );
        } else {
            $nisText = trim((string) ($extracted['nis_block']['text_content'] ?? ''));
            $nisBlock = $extracted['nis_block'];
            $issues = [];

            if (! $this->allLettersUppercase($nisText)) {
                $issues[] = 'label NIS belum seluruhnya huruf kapital';
            }

            $fontCheck = $this->checkBlockFontSize($nisBlock, $context, $expectedFontSize, $tolerance);
            if ($fontCheck === 'unresolved') {
                $unresolvedFont++;
            } elseif ($fontCheck !== 'ok') {
                $issues[] = "ukuran font NIS {$fontCheck} (seharusnya {$expectedFontSize} pt)";
            }

            if ($issues !== []) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Format NIS pada cover belum sesuai: '.implode('; ', $issues).'.',
                    evidence: ['field' => 'nis', 'issues' => $issues, 'expected_size_pt' => $expectedFontSize],
                    block: $nisBlock,
                    sectionCode: 'COVER',
                    suggestion: "Tulis NIS dengan huruf kapital penuh dan ukuran font {$expectedFontSize} pt."
                );
            }
        }

        $meta = [
            'author_detected' => $extracted['name_block'] !== null,
            'nis_detected' => $extracted['nis_block'] !== null,
            'expected_size_pt' => $expectedFontSize,
            'unresolved_font_checks' => $unresolvedFont,
        ];

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                'Ditemukan '.count($findings).' ketidaksesuaian pada nama penyusun/NIS di halaman cover.',
                $findings,
                $meta
            );
        }

        if ($unresolvedFont > 0) {
            return RuleEvaluationResult::needsHumanReview(
                'Nama penyusun dan NIS terdeteksi dengan huruf kapital, namun ukuran font pada XML belum dapat dipastikan.',
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            "Nama penyusun dan NIS terdeteksi dengan huruf kapital penuh dan ukuran font {$expectedFontSize} pt.",
            $meta
        );
    }

    private function evaluateCoverLogo(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $cover = $context->structure->getSection('COVER');

        if ($cover === null) {
            return RuleEvaluationResult::notApplicable(
                'Halaman sampul (COVER) tidak terdeteksi; lengkapi aturan STR-001 terlebih dahulu.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $imageCount = 0;

        foreach ($cover['blocks'] ?? [] as $block) {
            if ($block['block_type'] === DocumentBlockType::Image->value) {
                $imageCount++;
                continue;
            }

            $format = $context->formatForBlock($block);
            if (($format['has_drawing'] ?? false) === true) {
                $imageCount++;
            }
        }

        if ($imageCount === 0) {
            $message = 'Tidak ditemukan objek gambar/logo pada halaman cover.';
            $finding = $context->makeFinding(
                rule: $rule,
                message: $message,
                evidence: ['cover_image_count' => 0],
                sectionCode: 'COVER',
                suggestion: 'Sisipkan logo resmi SMK Bina Insan Mandiri pada halaman sampul dan halaman judul.'
            );

            return RuleEvaluationResult::finding($message, [$finding], ['cover_image_count' => 0]);
        }

        return RuleEvaluationResult::needsHumanReview(
            "Ditemukan {$imageCount} objek gambar pada halaman cover; verifikasi manual apakah gambar tersebut adalah logo resmi sekolah.",
            [
                'cover_image_count' => $imageCount,
                'verification_type' => 'manual_logo_verification',
            ]
        );
    }

    private function evaluateCoverProgramSchoolCityYear(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $cover = $context->structure->getSection('COVER');

        if ($cover === null) {
            return RuleEvaluationResult::notApplicable(
                'Halaman sampul (COVER) tidak terdeteksi; lengkapi aturan STR-001 terlebih dahulu.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $params = $this->params($rule);
        $cityKeywords = $this->stringListParam($params, 'city_keywords', self::DEFAULT_CITY_KEYWORDS);
        $text = $this->combinedSectionText($cover);

        $hasProgram = preg_match(
            '/(?:kompetensi\s+keahlian|program\s+keahlian|jurusan|\botkp\b|\btkj\b|otomatisasi\s+dan\s+tata\s+kelola|teknik\s+komputer\s+dan\s+jaringan)/iu',
            $text
        ) === 1;

        $hasExactSchool = preg_match('/smk\s+bina\s+insan\s+mandiri/iu', $text) === 1;
        $hasGenericSchool = $hasExactSchool || preg_match('/\bsmk\b|sekolah\s+menengah\s+kejuruan/iu', $text) === 1;

        $hasYear = preg_match('/\b20\d{2}\b/u', $text) === 1;

        $cityState = $this->detectCityOnCover($cover['blocks'] ?? [], $text, $cityKeywords);

        $missing = [];
        if (! $hasProgram) {
            $missing[] = 'kompetensi keahlian';
        }
        if (! $hasGenericSchool) {
            $missing[] = 'nama sekolah';
        }
        if (! $hasYear) {
            $missing[] = 'tahun';
        }
        if ($cityState === 'missing') {
            $missing[] = 'kota';
        }

        $meta = [
            'has_program' => $hasProgram,
            'has_school' => $hasGenericSchool,
            'has_exact_school_name' => $hasExactSchool,
            'city_status' => $cityState,
            'has_year' => $hasYear,
            'missing' => $missing,
        ];

        if ($missing !== []) {
            $message = 'Elemen identitas cover belum lengkap; belum terdeteksi: '.implode(', ', $missing).'.';
            $finding = $context->makeFinding(
                rule: $rule,
                message: $message,
                evidence: $meta,
                sectionCode: 'COVER',
                suggestion: 'Lengkapi kompetensi keahlian, nama sekolah (SMK Bina Insan Mandiri), kota, dan tahun pada bagian bawah cover.'
            );

            return RuleEvaluationResult::finding($message, [$finding], $meta);
        }

        if ($cityState === 'ambiguous' || ! $hasExactSchool) {
            $notes = [];
            if ($cityState === 'ambiguous') {
                $notes[] = 'nama kota belum dapat dipastikan secara otomatis';
            }
            if (! $hasExactSchool) {
                $notes[] = 'nama sekolah tidak cocok persis dengan "SMK Bina Insan Mandiri"';
            }

            return RuleEvaluationResult::needsHumanReview(
                'Elemen dasar cover terdeteksi, namun '.implode(' dan ', $notes).'; perlu verifikasi pembimbing.',
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            'Kompetensi keahlian, nama sekolah, kota, dan tahun terdeteksi pada halaman cover.',
            $meta
        );
    }

    private function evaluateCoverTitleFontSize(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $cover = $context->structure->getSection('COVER');

        if ($cover === null) {
            return RuleEvaluationResult::notApplicable(
                'Halaman sampul (COVER) tidak terdeteksi; lengkapi aturan STR-001 terlebih dahulu.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $candidates = $this->findCoverTitleCandidates($cover['blocks'] ?? [], $context);

        if ($candidates === []) {
            return RuleEvaluationResult::needsHumanReview(
                'Baris judul laporan pada cover belum teridentifikasi secara pasti sehingga ukuran font 14 pt perlu diperiksa manual.',
                ['rule_code' => $rule->rule_code, 'candidate_count' => 0]
            );
        }

        $params = $this->params($rule);
        $expectedSize = $this->floatParam($params, 'font_size_pt', 14.0);
        $tolerance = $this->floatParam($params, 'tolerance_pt', 0.1);

        $findings = [];
        $checked = 0;
        $unresolved = 0;

        foreach ($candidates as $block) {
            $result = $this->checkBlockFontSize($block, $context, $expectedSize, $tolerance);

            if ($result === 'unresolved') {
                $unresolved++;
                continue;
            }

            $checked++;

            if ($result !== 'ok') {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: "Ukuran font judul cover terdeteksi {$result}, seharusnya {$expectedSize} pt.",
                    evidence: [
                        'actual' => $result,
                        'expected_size_pt' => $expectedSize,
                        'tolerance_pt' => $tolerance,
                    ],
                    block: $block,
                    sectionCode: 'COVER',
                    suggestion: "Atur ukuran font judul laporan pada cover menjadi {$expectedSize} pt."
                );
            }
        }

        $meta = [
            'expected_size_pt' => $expectedSize,
            'checked_blocks' => $checked,
            'unresolved_blocks' => $unresolved,
            'total_mismatches' => count($findings),
        ];

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                "Ukuran font judul cover tidak sesuai ketentuan {$expectedSize} pt.",
                $findings,
                $meta
            );
        }

        if ($checked === 0 || $unresolved > 0) {
            return RuleEvaluationResult::needsHumanReview(
                'Metadata ukuran font judul cover tidak lengkap pada XML; perlu verifikasi manual.',
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            "Judul cover menggunakan ukuran font {$expectedSize} pt.",
            $meta
        );
    }

    private function evaluateTitlePageRomanNumbering(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $cover = $context->structure->getSection('COVER');
        $titlePage = $context->structure->getSection('HALAMAN-JUDUL');

        if ($cover === null && $titlePage === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian COVER dan HALAMAN-JUDUL tidak terdeteksi untuk pemeriksaan penomoran halaman awal.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $ooxmlSections = $context->sections();
        $hfParts = $context->headerFooterParts();

        if ($ooxmlSections === []) {
            return RuleEvaluationResult::needsHumanReview(
                'Metadata section dan header/footer OOXML tidak tersedia untuk memeriksa penomoran Romawi halaman judul.',
                ['rule_code' => $rule->rule_code, 'reason' => 'missing_ooxml_sections']
            );
        }

        $sectionsByIndex = [];
        foreach ($ooxmlSections as $sec) {
            $sectionsByIndex[(int) ($sec['section_index'] ?? 0)] = $sec;
        }

        $coverSectionIdx = $cover !== null ? $this->resolveSectionIndexForCanonicalSection($cover, $context) : null;
        $titleSectionIdx = $titlePage !== null ? $this->resolveSectionIndexForCanonicalSection($titlePage, $context) : null;

        if (($cover !== null && $coverSectionIdx === null) || ($titlePage !== null && $titleSectionIdx === null)) {
            return RuleEvaluationResult::needsHumanReview(
                'Pemetaan blok cover/halaman judul ke section OOXML tidak terkonfirmasi; verifikasi manual apakah cover tanpa nomor dan halaman judul bernomor i.',
                [
                    'cover_section_index' => $coverSectionIdx,
                    'title_section_index' => $titleSectionIdx,
                    'ooxml_sections_count' => count($ooxmlSections),
                ]
            );
        }

        $findings = [];
        $meta = [
            'cover_section_index' => $coverSectionIdx,
            'title_section_index' => $titleSectionIdx,
        ];

        // Kasus 1: COVER dan HALAMAN-JUDUL berada pada section OOXML yang sama
        if ($coverSectionIdx !== null && $titleSectionIdx !== null && $coverSectionIdx === $titleSectionIdx) {
            $sec = $sectionsByIndex[$coverSectionIdx] ?? null;

            if ($sec === null) {
                return RuleEvaluationResult::needsHumanReview(
                    'Definisi section cover/halaman judul tidak ditemukan pada metadata OOXML.',
                    $meta
                );
            }

            $hasTitlePg = (bool) ($sec['has_title_pg'] ?? false);
            $coverFooter = $this->activePartForSection($sec, $hfParts, 'footers', true);
            $coverHeader = $this->activePartForSection($sec, $hfParts, 'headers', true);
            $titleFooter = $this->activePartForSection($sec, $hfParts, 'footers', false);
            $titleHeader = $this->activePartForSection($sec, $hfParts, 'headers', false);

            $coverHasPageField = ($coverFooter['has_page_field'] ?? false) === true
                || ($coverHeader['has_page_field'] ?? false) === true;

            $titleHasFooterPage = ($titleFooter['has_page_field'] ?? false) === true;
            $titleHasHeaderPage = ($titleHeader['has_page_field'] ?? false) === true;
            $pgNumFmt = $sec['pg_num_fmt'] ?? null;
            $pgNumStart = $sec['pg_num_start'] ?? null;

            if (! $hasTitlePg || $coverHasPageField) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Halaman cover berpotensi menampilkan nomor halaman karena berada dalam satu section dengan halaman judul tanpa Different First Page yang menyembunyikan nomor pada halaman pertama.',
                    evidence: ['has_title_pg' => $hasTitlePg, 'cover_has_page_field' => $coverHasPageField],
                    sectionCode: 'COVER',
                    suggestion: 'Pisahkan cover dan halaman judul dengan Section Break (Next Page) atau aktifkan Different First Page tanpa nomor halaman pada cover.'
                );
            }

            if (! $titleHasFooterPage && ! $titleHasHeaderPage) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Tidak ditemukan field nomor halaman (PAGE) aktif untuk Halaman Judul.',
                    evidence: ['title_section_index' => $titleSectionIdx],
                    sectionCode: 'HALAMAN-JUDUL',
                    suggestion: 'Sisipkan field nomor halaman (Page Number) angka Romawi kecil (i) di tengah bawah pada Halaman Judul.'
                );
            }

            if ($pgNumFmt !== 'lowerRoman') {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Format penomoran section Halaman Judul bukan angka Romawi kecil (lowerRoman), terdeteksi: '.($pgNumFmt ?? 'default/decimal').'.',
                    evidence: ['pg_num_fmt' => $pgNumFmt],
                    sectionCode: 'HALAMAN-JUDUL',
                    suggestion: 'Atur Format Page Numbers menjadi angka Romawi kecil (i, ii, iii, ...).'
                );
            }

            if ($titleHasFooterPage && ! in_array('center', $titleFooter['page_field_alignments'] ?? [], true)) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Nomor halaman Romawi pada footer Halaman Judul tidak rata tengah.',
                    evidence: ['alignments' => $titleFooter['page_field_alignments'] ?? []],
                    sectionCode: 'HALAMAN-JUDUL',
                    suggestion: 'Letakkan nomor halaman Romawi kecil di tengah bawah (center footer).'
                );
            }

            if ($findings !== []) {
                return RuleEvaluationResult::finding(
                    'Ditemukan '.count($findings).' ketidaksesuaian penomoran halaman cover/halaman judul.',
                    $findings,
                    $meta
                );
            }

            if ($pgNumStart === 0) {
                return RuleEvaluationResult::passed(
                    'Cover disembunyikan melalui Different First Page dan Halaman Judul memakai penomoran Romawi kecil mulai dari i.',
                    $meta
                );
            }

            return RuleEvaluationResult::needsHumanReview(
                'Cover dan Halaman Judul berada dalam satu section dengan Different First Page serta format lowerRoman; verifikasi manual bahwa Halaman Judul bernomor "i" (bukan "ii").',
                array_merge($meta, ['pg_num_start' => $pgNumStart])
            );
        }

        // Kasus 2: COVER dan HALAMAN-JUDUL berada pada section terpisah
        if ($coverSectionIdx !== null && isset($sectionsByIndex[$coverSectionIdx])) {
            $cSec = $sectionsByIndex[$coverSectionIdx];
            $cFooter = $this->activePartForSection($cSec, $hfParts, 'footers', true);
            $cHeader = $this->activePartForSection($cSec, $hfParts, 'headers', true);

            if (($cFooter['has_page_field'] ?? false) === true || ($cHeader['has_page_field'] ?? false) === true) {
                $findings[] = $context->makeFinding(
                    rule: $rule,
                    message: 'Halaman cover masih memiliki field nomor halaman (PAGE) aktif; cover seharusnya tidak diberi nomor halaman.',
                    evidence: ['cover_section_index' => $coverSectionIdx],
                    sectionCode: 'COVER',
                    suggestion: 'Hapus field nomor halaman dari header/footer section cover.'
                );
            }
        }

        if ($titlePage === null || $titleSectionIdx === null || ! isset($sectionsByIndex[$titleSectionIdx])) {
            if ($findings !== []) {
                return RuleEvaluationResult::finding(
                    'Halaman cover masih bernomor halaman, dan section Halaman Judul belum tersedia untuk diverifikasi.',
                    $findings,
                    $meta
                );
            }

            return RuleEvaluationResult::needsHumanReview(
                'Halaman cover tidak bernomor, namun Halaman Judul tidak terdeteksi untuk pemeriksaan nomor Romawi i.',
                $meta
            );
        }

        $tSec = $sectionsByIndex[$titleSectionIdx];
        $tFooter = $this->activePartForSection($tSec, $hfParts, 'footers', true);
        $tHeader = $this->activePartForSection($tSec, $hfParts, 'headers', true);
        $pgNumFmt = $tSec['pg_num_fmt'] ?? null;
        $pgNumStart = $tSec['pg_num_start'] ?? null;

        $meta['title_pg_num_fmt'] = $pgNumFmt;
        $meta['title_pg_num_start'] = $pgNumStart;

        if (($tFooter['has_page_field'] ?? false) !== true && ($tHeader['has_page_field'] ?? false) !== true) {
            $findings[] = $context->makeFinding(
                rule: $rule,
                message: 'Section Halaman Judul tidak memiliki field nomor halaman (PAGE) aktif.',
                evidence: ['title_section_index' => $titleSectionIdx],
                sectionCode: 'HALAMAN-JUDUL',
                suggestion: 'Sisipkan nomor halaman angka Romawi kecil i di tengah bawah footer Halaman Judul.'
            );
        } elseif (($tFooter['has_page_field'] ?? false) !== true && ($tHeader['has_page_field'] ?? false) === true) {
            $findings[] = $context->makeFinding(
                rule: $rule,
                message: 'Nomor halaman pada Halaman Judul diletakkan di header; seharusnya berada di tengah bawah (footer).',
                evidence: ['location' => 'header'],
                sectionCode: 'HALAMAN-JUDUL',
                suggestion: 'Pindahkan nomor halaman Romawi kecil ke footer tengah bawah.'
            );
        } elseif (! in_array('center', $tFooter['page_field_alignments'] ?? [], true)) {
            $findings[] = $context->makeFinding(
                rule: $rule,
                message: 'Nomor halaman Romawi pada footer Halaman Judul tidak berada di tengah bawah.',
                evidence: ['alignments' => $tFooter['page_field_alignments'] ?? []],
                sectionCode: 'HALAMAN-JUDUL',
                suggestion: 'Atur perataan nomor halaman di footer menjadi Center.'
            );
        }

        if ($pgNumFmt !== 'lowerRoman') {
            $findings[] = $context->makeFinding(
                rule: $rule,
                message: 'Format penomoran Halaman Judul bukan angka Romawi kecil (lowerRoman), terdeteksi: '.($pgNumFmt ?? 'default/decimal').'.',
                evidence: ['pg_num_fmt' => $pgNumFmt],
                sectionCode: 'HALAMAN-JUDUL',
                suggestion: 'Ubah Number Format menjadi i, ii, iii, ... pada Page Number Format.'
            );
        }

        if ($pgNumStart !== null && $pgNumStart !== 1) {
            $findings[] = $context->makeFinding(
                rule: $rule,
                message: "Penomoran Halaman Judul dimulai dari {$pgNumStart}, seharusnya dimulai dari 1 (angka Romawi i).",
                evidence: ['pg_num_start' => $pgNumStart],
                sectionCode: 'HALAMAN-JUDUL',
                suggestion: 'Atur Start at: i (1) pada Page Number Format section Halaman Judul.'
            );
        }

        if ($findings !== []) {
            return RuleEvaluationResult::finding(
                'Ditemukan '.count($findings).' ketidaksesuaian penomoran halaman cover/halaman judul.',
                $findings,
                $meta
            );
        }

        if ($pgNumStart === null) {
            return RuleEvaluationResult::needsHumanReview(
                'Format nomor Halaman Judul sudah lowerRoman di footer tengah, namun atribut "Start at" tidak tertulis eksplisit; pastikan bernomor "i" dan tidak melanjutkan hitungan cover.',
                $meta
            );
        }

        return RuleEvaluationResult::passed(
            'Halaman cover tidak bernomor dan Halaman Judul memakai angka Romawi kecil dimulai dari i di tengah bawah.',
            $meta
        );
    }

    private function evaluateManualCoverColor(InspectionRule $rule): RuleEvaluationResult
    {
        return RuleEvaluationResult::needsHumanReview(
            'Warna cover fisik sesuai kompetensi keahlian (OTKP hijau tosca, TKJ kuning) tidak dapat diperiksa dari file DOCX; wajib diverifikasi manual.',
            [
                'rule_code' => $rule->rule_code,
                'verification_type' => 'manual_physical_check',
                'expected_colors' => [
                    'OTKP' => 'Hijau tosca',
                    'TKJ' => 'Kuning',
                ],
                'note' => 'Pemetaan otomatis kelas ke program belum dikunci (keputusan O-006).',
            ]
        );
    }

    private function evaluateApprovalPage(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $section = $context->structure->getSection('LEMBAR-PERSETUJUAN');

        if ($section === null) {
            return RuleEvaluationResult::notApplicable(
                'Lembar Persetujuan tidak terdeteksi; keberadaan bagian diperiksa pada STR-003.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $text = $this->combinedSectionText($section);
        $checks = [
            'nama' => preg_match('/\bnama\b/iu', $text) === 1,
            'nis' => preg_match('/\bnisn?\b/iu', $text) === 1,
            'jurusan' => preg_match('/(?:kompetensi\s+keahlian|program\s+keahlian|jurusan|\botkp\b|\btkj\b)/iu', $text) === 1,
            'judul' => preg_match('/\bjudul\b|laporan\s+(?:pkl|prakerin)/iu', $text) === 1,
            'tahun_pelajaran' => preg_match('/tahun\s+(?:pelajaran|ajaran)|\b20\d{2}\s*[\/\-]\s*20\d{2}\b/iu', $text) === 1,
            'tanggal' => $this->containsDate($text),
            'persetujuan' => preg_match('/(?:menyetujui|disetujui|persetujuan)/iu', $text) === 1
                && preg_match('/(?:pembimbing|kaprog|ketua\s+program|kepala\s+program)/iu', $text) === 1,
        ];

        return $this->finalizeIndicatorCheck(
            rule: $rule,
            context: $context,
            sectionCode: 'LEMBAR-PERSETUJUAN',
            sectionLabel: 'Halaman Persetujuan',
            checks: $checks,
            labels: [
                'nama' => 'nama penyusun',
                'nis' => 'NIS',
                'jurusan' => 'jurusan/kompetensi keahlian',
                'judul' => 'judul laporan',
                'tahun_pelajaran' => 'tahun pelajaran',
                'tanggal' => 'tanggal',
                'persetujuan' => 'persetujuan pembimbing/kaprog',
            ],
            suggestion: 'Lengkapi elemen Lembar Persetujuan: nama, NIS, jurusan, judul laporan, tahun pelajaran, tanggal, dan blok persetujuan pembimbing/kaprog.'
        );
    }

    private function evaluateRatificationPage(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $section = $context->structure->getSection('LEMBAR-PENGESAHAN');

        if ($section === null) {
            return RuleEvaluationResult::notApplicable(
                'Lembar Pengesahan tidak terdeteksi; keberadaan bagian diperiksa pada STR-004.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $text = $this->combinedSectionText($section);
        $checks = [
            'identitas_laporan' => preg_match('/(?:judul|nama|nisn?|laporan\s+(?:pkl|prakerin))/iu', $text) === 1,
            'tanggal' => $this->containsDate($text),
            'penguji' => preg_match('/\bpenguji\b/iu', $text) === 1,
            'kepala_sekolah' => preg_match('/kepala\s+sekolah/iu', $text) === 1
                && preg_match('/(?:mengesahkan|disahkan|pengesahan|mengetahui)/iu', $text) === 1,
        ];

        return $this->finalizeIndicatorCheck(
            rule: $rule,
            context: $context,
            sectionCode: 'LEMBAR-PENGESAHAN',
            sectionLabel: 'Halaman Pengesahan',
            checks: $checks,
            labels: [
                'identitas_laporan' => 'identitas laporan',
                'tanggal' => 'tanggal',
                'penguji' => 'penguji',
                'kepala_sekolah' => 'pengesahan kepala sekolah',
            ],
            suggestion: 'Lengkapi elemen Lembar Pengesahan: identitas laporan, tanggal, penguji, dan pengesahan kepala sekolah sesuai contoh pedoman.'
        );
    }

    private function evaluateCurriculumVitaePrivacySafe(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $section = $context->structure->getSection('RIWAYAT-HIDUP');

        if ($section === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian Riwayat Hidup tidak terdeteksi; keberadaan bagian diperiksa pada STR-005.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $text = $this->combinedSectionText($section);
        $hasImageObject = false;

        foreach ($section['blocks'] ?? [] as $block) {
            if ($block['block_type'] === DocumentBlockType::Image->value) {
                $hasImageObject = true;
                break;
            }

            $format = $context->formatForBlock($block);
            if (($format['has_drawing'] ?? false) === true) {
                $hasImageObject = true;
                break;
            }
        }

        $hasPhotoTextPlaceholder = preg_match('/(?:pas\s*foto|foto\s*3\s*[x×]\s*4|\b3\s*[x×]\s*4\b)/iu', $text) === 1;

        // Prinsip privasi: HANYA simpan status boolean keberadaan field, JANGAN ekstrak isi pribadi.
        $checks = [
            'nama' => preg_match('/\bnama\b/iu', $text) === 1,
            'tempat_tanggal_lahir' => preg_match('/(?:tempat\s*[,\/&]?\s*tanggal\s+lahir|ttl)/iu', $text) === 1,
            'alamat' => preg_match('/\balamat\b/iu', $text) === 1,
            'pendidikan' => preg_match('/(?:riwayat\s+pendidikan|pendidikan)/iu', $text) === 1,
            'foto' => $hasImageObject || $hasPhotoTextPlaceholder,
        ];

        $labels = [
            'nama' => 'field nama',
            'tempat_tanggal_lahir' => 'tempat/tanggal lahir',
            'alamat' => 'alamat',
            'pendidikan' => 'riwayat pendidikan',
            'foto' => 'foto 3×4',
        ];

        $missing = [];
        foreach ($checks as $key => $ok) {
            if (! $ok) {
                $missing[] = $labels[$key];
            }
        }

        $meta = [
            'field_presence' => $checks,
            'has_image_object' => $hasImageObject,
            'has_photo_placeholder_text' => $hasPhotoTextPlaceholder,
            'privacy_note' => 'Isi data pribadi Riwayat Hidup tidak diekstrak ke hasil evaluasi.',
        ];

        if ($missing !== []) {
            $message = 'Indikator Riwayat Hidup belum lengkap (belum terdeteksi: '.implode(', ', $missing).').';
            $finding = $context->makeFinding(
                rule: $rule,
                message: $message,
                evidence: $meta,
                block: null, // Jangan menyertakan kutipan isi pribadi
                sectionCode: 'RIWAYAT-HIDUP',
                suggestion: 'Lengkapi biodata, riwayat pendidikan, dan foto berwarna 3×4 berseragam lengkap dan almamater.'
            );

            return RuleEvaluationResult::finding($message, [$finding], $meta);
        }

        return RuleEvaluationResult::needsHumanReview(
            'Field biodata dan penanda/objek foto pada Riwayat Hidup terdeteksi (isi pribadi tidak disimpan); verifikasi manual bahwa foto berwarna 3×4 berseragam lengkap dan almamater.',
            $meta
        );
    }

    private function evaluateSchoolIdentity(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $section = $context->structure->getSection('IDENTITAS-SEKOLAH');

        if ($section === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian Identitas Sekolah tidak terdeteksi; keberadaan bagian diperiksa pada STR-006.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $text = $this->combinedSectionText($section);
        $checks = [
            'nama_sekolah' => preg_match('/(?:nama\s+sekolah|smk\s+bina\s+insan\s+mandiri)/iu', $text) === 1,
            'alamat' => preg_match('/\balamat\b/iu', $text) === 1,
            'status' => preg_match('/\b(?:status|negeri|swasta|akreditasi)\b/iu', $text) === 1,
            'telepon' => preg_match('/(?:telepon|telp|no\.?\s*hp|hp|whatsapp)/iu', $text) === 1,
            'email' => preg_match('/(?:email|e-mail|@)/iu', $text) === 1,
            'website' => preg_match('/(?:website|web|www\.|https?:\/\/)/iu', $text) === 1,
            'kepala_sekolah' => preg_match('/kepala\s+sekolah/iu', $text) === 1,
            'kompetensi_keahlian' => preg_match('/(?:kompetensi\s+keahlian|program\s+keahlian|jurusan|\botkp\b|\btkj\b)/iu', $text) === 1,
        ];

        return $this->finalizeIndicatorCheck(
            rule: $rule,
            context: $context,
            sectionCode: 'IDENTITAS-SEKOLAH',
            sectionLabel: 'Identitas Sekolah',
            checks: $checks,
            labels: [
                'nama_sekolah' => 'nama sekolah',
                'alamat' => 'alamat',
                'status' => 'status',
                'telepon' => 'telepon',
                'email' => 'email',
                'website' => 'website',
                'kepala_sekolah' => 'kepala sekolah beserta jajaran',
                'kompetensi_keahlian' => 'kompetensi keahlian',
            ],
            suggestion: 'Lengkapi seluruh data Identitas Sekolah: nama, alamat, status, telepon, email, website, kepala sekolah beserta jajaran, dan kompetensi keahlian.'
        );
    }

    private function evaluateCompanyIdentity(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $section = $context->structure->getSection('IDENTITAS-TEMPAT-PKL');

        if ($section === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian Identitas Tempat PKL tidak terdeteksi; keberadaan bagian diperiksa pada STR-007.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $text = $this->combinedSectionText($section);
        $checks = [
            'nama_instansi' => preg_match('/(?:nama\s+(?:perusahaan|instansi|tempat|dudi|du\/di|dunia\s+kerja)|\bpt\.?\b|\bcv\.?\b)/iu', $text) === 1,
            'alamat' => preg_match('/\balamat\b/iu', $text) === 1,
            'status' => preg_match('/\b(?:status|swasta|bumn|bumd|negeri|pemerintah|persero|yayasan)\b/iu', $text) === 1,
            'telepon' => preg_match('/(?:telepon|telp|no\.?\s*hp|hp|fax|kontak)/iu', $text) === 1,
            'email' => preg_match('/(?:email|e-mail|@)/iu', $text) === 1,
            'website' => preg_match('/(?:website|web|www\.|https?:\/\/)/iu', $text) === 1,
            'pimpinan' => preg_match('/(?:pimpinan|direktur|manajer|manager|kepala\s+(?:instansi|perusahaan|kantor|cabang))/iu', $text) === 1,
            'bidang_usaha' => preg_match('/(?:bidang\s+(?:usaha|pekerjaan|layanan)|jenis\s+usaha|bergerak\s+di\s+bidang)/iu', $text) === 1,
        ];

        return $this->finalizeIndicatorCheck(
            rule: $rule,
            context: $context,
            sectionCode: 'IDENTITAS-TEMPAT-PKL',
            sectionLabel: 'Identitas Tempat PKL',
            checks: $checks,
            labels: [
                'nama_instansi' => 'nama perusahaan/instansi',
                'alamat' => 'alamat',
                'status' => 'status',
                'telepon' => 'telepon',
                'email' => 'email',
                'website' => 'website',
                'pimpinan' => 'pimpinan beserta jajaran',
                'bidang_usaha' => 'bidang usaha',
            ],
            suggestion: 'Lengkapi Identitas Tempat PKL: nama perusahaan/instansi, alamat, status, telepon, email, website, pimpinan beserta jajaran, dan bidang usaha.'
        );
    }

    private function evaluatePrefaceRubric(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $section = $context->structure->getSection('KATA-PENGANTAR');

        if ($section === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian Kata Pengantar tidak terdeteksi; keberadaan bagian diperiksa pada STR-008.',
                ['rule_code' => $rule->rule_code]
            );
        }

        $text = $this->combinedSectionText($section);
        $hasThanksOptional = preg_match('/terima\s+kasih/iu', $text) === 1;

        $checks = [
            'gambaran_laporan' => preg_match('/(?:laporan\s+(?:pkl|prakerin|praktik\s+kerja)|gambaran|ruang\s+lingkup|manfaat|tujuan|penyusunan\s+laporan)/iu', $text) === 1,
            'penutup' => preg_match('/(?:kritik|saran|semoga\s+(?:laporan|bermanfaat)|akhir\s+kata|demikian|kesempurnaan)/iu', $text) === 1,
            'tempat_tanggal' => $this->containsDate($text),
        ];

        return $this->finalizeIndicatorCheck(
            rule: $rule,
            context: $context,
            sectionCode: 'KATA-PENGANTAR',
            sectionLabel: 'Kata Pengantar',
            checks: $checks,
            labels: [
                'gambaran_laporan' => 'gambaran topik/lingkup/manfaat laporan',
                'penutup' => 'paragraf penutup',
                'tempat_tanggal' => 'tempat dan tanggal',
            ],
            suggestion: 'Lengkapi Kata Pengantar dengan gambaran topik/lingkup/manfaat laporan, paragraf penutup, serta tempat dan tanggal penulisan (ucapan terima kasih bersifat opsional).',
            extraMeta: [
                'ucapan_terima_kasih_opsional' => $hasThanksOptional,
                'rubric_only' => true,
            ]
        );
    }

    /**
     * @param  array<string, bool>  $checks
     * @param  array<string, string>  $labels
     * @param  array<string, mixed>  $extraMeta
     */
    private function finalizeIndicatorCheck(
        InspectionRule $rule,
        InspectionRuleEvaluatorContext $context,
        string $sectionCode,
        string $sectionLabel,
        array $checks,
        array $labels,
        string $suggestion,
        array $extraMeta = []
    ): RuleEvaluationResult {
        $missing = [];

        foreach ($checks as $key => $passed) {
            if (! $passed) {
                $missing[] = $labels[$key] ?? $key;
            }
        }

        $meta = array_merge([
            'section_code' => $sectionCode,
            'indicator_presence' => $checks,
            'missing_indicators' => $missing,
            'verification_note' => 'Kelengkapan berbasis indikator/rubrik; kebenaran fakta tetap diverifikasi pembimbing.',
        ], $extraMeta);

        if ($missing !== []) {
            $message = "Indikator {$sectionLabel} belum lengkap; belum terdeteksi: ".implode(', ', $missing).'.';
            $finding = $context->makeFinding(
                rule: $rule,
                message: $message,
                evidence: $meta,
                sectionCode: $sectionCode,
                suggestion: $suggestion
            );

            return RuleEvaluationResult::finding($message, [$finding], $meta);
        }

        return RuleEvaluationResult::passed(
            "Seluruh indikator minimum {$sectionLabel} terdeteksi (kebenaran fakta tetap diverifikasi pembimbing).",
            $meta
        );
    }

    /**
     * @param  array<string, mixed>  $section
     * @return list<array<string, mixed>>
     */
    private function nonHeadingContentBlocks(array $section, string $sectionCode): array
    {
        $headingOrders = [];

        foreach ($section['heading_blocks'] ?? [] as $hb) {
            $headingOrders[(int) ($hb['block_order'] ?? 0)] = true;
        }

        $content = [];

        foreach ($section['blocks'] ?? [] as $block) {
            $order = (int) ($block['block_order'] ?? 0);

            if (isset($headingOrders[$order]) && ! in_array($sectionCode, ['COVER', 'HALAMAN-JUDUL'], true)) {
                continue;
            }

            if (
                $block['block_type'] === DocumentBlockType::Image->value
                || $block['block_type'] === DocumentBlockType::Table->value
                || trim((string) ($block['text_content'] ?? '')) !== ''
            ) {
                $content[] = $block;
            }
        }

        return $content;
    }

    private function countBodyMediaBlocks(InspectionRuleEvaluatorContext $context, string $blockType): int
    {
        $count = 0;

        foreach ($context->blocks as $block) {
            if ($block['block_type'] !== $blockType || $context->isTocBlock($block)) {
                continue;
            }

            $secCode = $context->sectionCodeForBlockOrder((int) ($block['block_order'] ?? 0));

            if (in_array($secCode, ['COVER', 'HALAMAN-JUDUL', 'DAFTAR-ISI', 'DAFTAR-GAMBAR', 'DAFTAR-TABEL'], true)) {
                continue;
            }

            $count++;
        }

        return $count;
    }

    /**
     * @return list<array{block_order: int, text: string, reason: string}>
     */
    private function ignoredCandidatesMatching(InspectionRuleEvaluatorContext $context, string $sectionCode): array
    {
        $keyword = str_replace('-', ' ', $sectionCode);
        $matched = [];

        foreach ($context->structure->ignoredHeadingCandidates as $candidate) {
            if (stripos((string) ($candidate['text'] ?? ''), $keyword) !== false) {
                $matched[] = $candidate;
            }
        }

        return $matched;
    }

    /**
     * @param  array<string, mixed>  $section
     */
    private function combinedSectionText(array $section): string
    {
        $parts = [];

        foreach ($section['blocks'] ?? [] as $block) {
            $text = trim((string) ($block['text_content'] ?? ''));

            if ($text !== '' && $block['block_type'] !== DocumentBlockType::Image->value) {
                $parts[] = $text;
            }
        }

        return implode("\n", $parts);
    }

    /**
     * @param  list<array<string, mixed>>  $coverBlocks
     * @return list<array<string, mixed>>
     */
    private function coverTextBlocks(array $coverBlocks): array
    {
        return array_values(array_filter(
            $coverBlocks,
            static fn (array $b): bool => in_array(
                $b['block_type'],
                [DocumentBlockType::Paragraph->value, DocumentBlockType::Heading->value],
                true
            ) && trim((string) ($b['text_content'] ?? '')) !== ''
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $coverBlocks
     * @return list<array<string, mixed>>
     */
    private function findCoverTitleCandidates(array $coverBlocks, InspectionRuleEvaluatorContext $context): array
    {
        $textBlocks = $this->coverTextBlocks($coverBlocks);
        $authorAndNis = $this->extractAuthorAndNisFromCover($textBlocks);
        $excludedOrders = [];

        if ($authorAndNis['name_block'] !== null) {
            $excludedOrders[(int) $authorAndNis['name_block']['block_order']] = true;
        }

        if ($authorAndNis['nis_block'] !== null) {
            $excludedOrders[(int) $authorAndNis['nis_block']['block_order']] = true;
        }

        $largeCandidates = [];
        $textCandidates = [];

        foreach ($textBlocks as $block) {
            $order = (int) ($block['block_order'] ?? 0);

            if (isset($excludedOrders[$order])) {
                continue;
            }

            $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($block['text_content'] ?? '')));

            if ($text === '' || $this->isNonTitleCoverText($text)) {
                continue;
            }

            $format = $context->formatForBlock($block);
            $size = isset($format['font_size_pt']) && is_numeric($format['font_size_pt'])
                ? (float) $format['font_size_pt']
                : null;

            if ($size !== null && $size >= 13.5) {
                $largeCandidates[] = $block;
            }

            $words = count(preg_split('/\s+/u', $text) ?: []);
            if ($words >= 3 && mb_strlen($text, 'UTF-8') >= 15) {
                $textCandidates[] = $block;
            }
        }

        return $largeCandidates !== [] ? $largeCandidates : $textCandidates;
    }

    private function isNonTitleCoverText(string $text): bool
    {
        if (preg_match('/^laporan\s+(?:pkl|prakerin|praktik\s+kerja\s+lapang(?:an)?)$/iu', $text) === 1) {
            return true;
        }

        if (preg_match('/^(?:diajukan|disusun|untuk\s+memenuhi|sebagai\s+salah\s+satu|tugas\s+akhir\s+pelaksanaan)/iu', $text) === 1) {
            return true;
        }

        if (preg_match('/^(?:disusun\s+oleh|oleh|nama|penyusun|nisn?|kelas|program\s+keahlian|kompetensi\s+keahlian|jurusan)\b/iu', $text) === 1) {
            return true;
        }

        if (preg_match('/\b(?:smk|sekolah\s+menengah\s+kejuruan|bina\s+insan\s+mandiri|otkp|tkj)\b/iu', $text) === 1) {
            return true;
        }

        if (preg_match('/^(?:kota\s+|kab\.?\s+|kabupaten\s+)?[a-z\s.]{0,25}\b20\d{2}\b$/iu', $text) === 1) {
            return true;
        }

        return preg_match('/^[\d.\-\/\s]+$/u', $text) === 1;
    }

    /**
     * @param  list<array<string, mixed>>  $textBlocks
     * @return array{name_block: ?array<string, mixed>, name_value: string, nis_block: ?array<string, mixed>}
     */
    private function extractAuthorAndNisFromCover(array $textBlocks): array
    {
        $nameBlock = null;
        $nameValue = '';
        $nisBlock = null;
        $nisIndex = null;

        foreach ($textBlocks as $index => $block) {
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($block['text_content'] ?? '')));

            if ($nisBlock === null && preg_match('/\bnisn?\s*[:.]?\s*\d[\d.\-\/\s]{2,}/iu', $text) === 1) {
                $nisBlock = $block;
                $nisIndex = $index;
            }

            if ($nameBlock === null && preg_match('/^(?:nama|disusun\s+oleh|penyusun)\s*[:.]\s*(.{2,80})$/iu', $text, $match) === 1) {
                $candidate = trim($match[1]);
                if ($candidate !== '' && preg_match('/\bnisn?\b/iu', $candidate) !== 1) {
                    $nameBlock = $block;
                    $nameValue = $candidate;
                }
            }
        }

        if ($nameBlock === null) {
            foreach ($textBlocks as $index => $block) {
                $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($block['text_content'] ?? '')));

                if (preg_match('/^(?:disusun\s+oleh|oleh|nama|penyusun)\s*[:.]?$/iu', $text) === 1) {
                    $next = $textBlocks[$index + 1] ?? null;

                    if ($next !== null) {
                        $nextText = trim((string) preg_replace('/\s+/u', ' ', (string) ($next['text_content'] ?? '')));

                        if ($nextText !== '' && preg_match('/\bnisn?\b/iu', $nextText) !== 1) {
                            $nameBlock = $next;
                            $nameValue = $nextText;
                            break;
                        }
                    }
                }
            }
        }

        if ($nameBlock === null && $nisIndex !== null && $nisIndex > 0) {
            $prev = $textBlocks[$nisIndex - 1];
            $prevText = trim((string) preg_replace('/\s+/u', ' ', (string) ($prev['text_content'] ?? '')));
            $words = count(preg_split('/\s+/u', $prevText) ?: []);

            if (
                $prevText !== ''
                && $words >= 1
                && $words <= 6
                && ! $this->isNonTitleCoverText($prevText)
                && preg_match('/\d/', $prevText) !== 1
            ) {
                $nameBlock = $prev;
                $nameValue = $prevText;
            }
        }

        return [
            'name_block' => $nameBlock,
            'name_value' => $nameValue,
            'nis_block' => $nisBlock,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $coverBlocks
     * @param  list<string>  $cityKeywords
     */
    private function detectCityOnCover(array $coverBlocks, string $combinedText, array $cityKeywords): string
    {
        $lowerText = mb_strtolower($combinedText, 'UTF-8');

        if (preg_match('/\b(?:kota|kabupaten|kab\.)\s+[a-z]{3,}/iu', $combinedText) === 1) {
            return 'detected';
        }

        foreach ($cityKeywords as $city) {
            $escaped = preg_quote(mb_strtolower(trim($city), 'UTF-8'), '/');
            if ($escaped !== '' && preg_match('/\b'.$escaped.'\b/u', $lowerText) === 1) {
                return 'detected';
            }
        }

        // Cek baris pendek dekat tahun di bagian bawah cover (misalnya "Cianjur" atau "Cianjur, 2026")
        $textBlocks = $this->coverTextBlocks($coverBlocks);
        $tail = array_slice($textBlocks, -4);

        foreach ($tail as $block) {
            $line = trim((string) preg_replace('/\s+/u', ' ', (string) ($block['text_content'] ?? '')));

            if (
                preg_match('/^[A-Za-z][A-Za-z\s.]{2,28}(?:,\s*20\d{2}|\s+20\d{2})?$/u', $line) === 1
                && preg_match('/\b(?:smk|bina|insan|mandiri|laporan|pkl|prakerin|kompetensi|keahlian|otkp|tkj|nama|nis)\b/iu', $line) !== 1
            ) {
                return 'ambiguous';
            }
        }

        return preg_match('/\b20\d{2}\b/u', $combinedText) === 1 ? 'ambiguous' : 'missing';
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function checkBlockFontSize(
        array $block,
        InspectionRuleEvaluatorContext $context,
        float $expectedSize,
        float $tolerance
    ): string {
        $format = $context->formatForBlock($block);
        $sizes = [];

        if (isset($format['font_sizes_seen']) && is_array($format['font_sizes_seen']) && $format['font_sizes_seen'] !== []) {
            foreach ($format['font_sizes_seen'] as $sz) {
                if (is_numeric($sz)) {
                    $sizes[] = (float) $sz;
                }
            }
        } elseif (isset($format['font_size_pt']) && is_numeric($format['font_size_pt'])) {
            $sizes[] = (float) $format['font_size_pt'];
        }

        if ($sizes === []) {
            return 'unresolved';
        }

        $mismatched = [];
        foreach (array_unique($sizes) as $sz) {
            if (abs($sz - $expectedSize) > $tolerance) {
                $mismatched[] = "{$sz} pt";
            }
        }

        return $mismatched === [] ? 'ok' : implode(', ', $mismatched);
    }

    /**
     * @param  array<string, mixed>  $canonicalSection
     */
    private function resolveSectionIndexForCanonicalSection(array $canonicalSection, InspectionRuleEvaluatorContext $context): ?int
    {
        foreach ($canonicalSection['blocks'] ?? [] as $block) {
            $format = $context->formatForBlock($block);

            if (isset($format['section_index']) && is_numeric($format['section_index'])) {
                return (int) $format['section_index'];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $sectionMeta
     * @param  array<string, array<string, mixed>>  $hfParts
     * @return array<string, mixed>|null
     */
    private function activePartForSection(
        array $sectionMeta,
        array $hfParts,
        string $collectionKey,
        bool $isFirstPage
    ): ?array {
        $refs = $sectionMeta[$collectionKey] ?? [];

        if (! is_array($refs) || $refs === []) {
            return null;
        }

        $hasTitlePg = (bool) ($sectionMeta['has_title_pg'] ?? false);

        if ($isFirstPage && $hasTitlePg) {
            $partName = $refs['first'] ?? null;

            return is_string($partName) ? ($hfParts[$partName] ?? null) : null;
        }

        $partName = $refs['default'] ?? null;

        return is_string($partName) ? ($hfParts[$partName] ?? null) : null;
    }

    private function allLettersUppercase(string $text): bool
    {
        if (preg_match('/\p{L}/u', $text) !== 1) {
            return true;
        }

        return mb_strtoupper($text, 'UTF-8') === $text;
    }

    private function containsDate(string $text): bool
    {
        $monthsPattern = implode('|', self::INDONESIAN_MONTHS);

        return preg_match('/\b(?:\d{1,2}\s+)?(?:'.$monthsPattern.')(?:\s+20\d{2})?\b/iu', $text) === 1
            || preg_match('/\b\d{1,2}[\/\-]\d{1,2}[\/\-]20\d{2}\b/u', $text) === 1;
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