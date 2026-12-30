<?php

namespace App\Domain\Inspection;

use App\Enums\DocumentBlockType;
use App\Models\DocumentBlock;

class DocumentStructureAnalyzer
{
    /**
     * Urutan kanonik sesuai INSPECTION_RULES.md (STR-001 s.d. STR-017).
     *
     * @var list<string>
     */
    public const CANONICAL_ORDER = [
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
        'BAB-I',
        'BAB-II',
        'BAB-III',
        'BAB-IV',
        'DAFTAR-PUSTAKA',
        'LAMPIRAN',
    ];

    /**
     * @var array<string, list<string>>
     */
    private const SECTION_ALIASES = [
        'HALAMAN-JUDUL' => ['HALAMAN JUDUL', 'COVER DALAM'],
        'LEMBAR-PERSETUJUAN' => ['LEMBAR PERSETUJUAN', 'HALAMAN PERSETUJUAN', 'PERSETUJUAN'],
        'LEMBAR-PENGESAHAN' => ['LEMBAR PENGESAHAN', 'HALAMAN PENGESAHAN', 'PENGESAHAN'],
        'RIWAYAT-HIDUP' => ['DAFTAR RIWAYAT HIDUP', 'RIWAYAT HIDUP', 'BIODATA PENULIS', 'CURRICULUM VITAE'],
        'IDENTITAS-SEKOLAH' => ['IDENTITAS SEKOLAH', 'PROFIL SEKOLAH'],
        'IDENTITAS-TEMPAT-PKL' => [
            'IDENTITAS TEMPAT PKL',
            'IDENTITAS TEMPAT PRAKERIN',
            'IDENTITAS PERUSAHAAN',
            'IDENTITAS INSTANSI',
            'IDENTITAS DUNIA KERJA',
            'IDENTITAS DU/DI',
            'IDENTITAS DUDI',
        ],
        'KATA-PENGANTAR' => ['KATA PENGANTAR'],
        'DAFTAR-GAMBAR' => ['DAFTAR GAMBAR'],
        'DAFTAR-TABEL' => ['DAFTAR TABEL'],
        'DAFTAR-ISI' => ['DAFTAR ISI'],
        'DAFTAR-PUSTAKA' => ['DAFTAR PUSTAKA', 'DAFTAR REFERENSI'],
        'LAMPIRAN' => ['LAMPIRAN-LAMPIRAN', 'LAMPIRAN'],
    ];

    /**
     * @var list<string>
     */
    private const LIST_ZONES = [
        'DAFTAR-ISI',
        'DAFTAR-GAMBAR',
        'DAFTAR-TABEL',
    ];

    /**
     * @var array<string, string>
     */
    private const ARABIC_TO_ROMAN = [
        '1' => 'I',
        '2' => 'II',
        '3' => 'III',
        '4' => 'IV',
        '5' => 'V',
    ];

    /**
     * Mengubah koleksi model DocumentBlock menjadi array terstandar untuk dianalisis.
     *
     * @param  iterable<DocumentBlock>  $documentBlocks
     * @return list<array<string, mixed>>
     */
    public static function fromDocumentBlocks(iterable $documentBlocks): array
    {
        $normalized = [];

        foreach ($documentBlocks as $block) {
            $normalized[] = [
                'block_order' => (int) $block->block_order,
                'block_type' => $block->block_type instanceof DocumentBlockType
                    ? $block->block_type->value
                    : (string) $block->block_type,
                'section_code' => $block->section_code,
                'section_title' => $block->section_title,
                'subsection_code' => $block->subsection_code,
                'subsection_title' => $block->subsection_title,
                'paragraph_code' => $block->paragraph_code,
                'text_content' => $block->text_content,
                'style_name' => $block->style_name,
                'format_metadata' => is_array($block->format_metadata) ? $block->format_metadata : [],
                'page_number' => $block->page_number,
            ];
        }

        usort(
            $normalized,
            static fn (array $a, array $b): int => ((int) $a['block_order']) <=> ((int) $b['block_order'])
        );

        return $normalized;
    }

    /**
     * Menganalisis blok dokumen hasil ekstraksi tanpa memercayai section_code lama
     * agar kebal terhadap false positive Daftar Isi, Kata Pengantar, maupun kutipan.
     *
     * @param  list<array<string, mixed>>  $rawBlocks
     */
    public function analyze(array $rawBlocks): AnalyzedDocumentStructure
    {
        $blocks = array_values(array_map(fn (array $block): array => $this->normalizeBlock($block), $rawBlocks));
        usort($blocks, static fn (array $a, array $b): int => $a['block_order'] <=> $b['block_order']);

        $headerBlocks = [];
        $footerBlocks = [];
        $bodyStream = [];

        foreach ($blocks as $block) {
            if ($block['block_type'] === DocumentBlockType::Header->value) {
                $headerBlocks[] = $block;
            } elseif ($block['block_type'] === DocumentBlockType::Footer->value) {
                $footerBlocks[] = $block;
            } else {
                $bodyStream[] = $block;
            }
        }

        $sections = [];
        $sectionOrder = [];
        $tocBlocks = [];
        $ignoredCandidates = [];
        $bodyParagraphBlocks = [];
        $warnings = [];
        $preBodyBlocks = [];

        $currentSectionCode = null;
        $currentSubsectionLetter = null;
        $inListZone = null;
        $seenPageBreakAfterListZone = false;
        $count = count($bodyStream);

        for ($i = 0; $i < $count; $i++) {
            $block = $bodyStream[$i];
            $type = $block['block_type'];
            $text = trim((string) ($block['text_content'] ?? ''));

            if ($type === DocumentBlockType::PageBreak->value) {
                if ($inListZone !== null) {
                    $seenPageBreakAfterListZone = true;
                }

                if ($currentSectionCode === null) {
                    $preBodyBlocks[] = $block;
                }

                continue;
            }

            if ($type === DocumentBlockType::Table->value) {
                if ($inListZone !== null) {
                    $tocBlocks[] = $block;
                    if ($currentSectionCode !== null) {
                        $sections[$currentSectionCode]['blocks'][] = $block;
                    }
                } elseif ($currentSectionCode === null) {
                    $preBodyBlocks[] = $block;
                } else {
                    $this->appendBlockToCurrent($sections, $currentSectionCode, $currentSubsectionLetter, $block);
                }

                continue;
            }

            if ($type === DocumentBlockType::Image->value) {
                if ($currentSectionCode === null) {
                    $preBodyBlocks[] = $block;
                } else {
                    $this->appendBlockToCurrent($sections, $currentSectionCode, $currentSubsectionLetter, $block);
                }

                continue;
            }

            if ($text === '') {
                continue;
            }

            $isExplicitTocEntry = $this->isTocStyle($block['style_name'])
                || (($block['format_metadata']['is_toc_entry'] ?? false) === true);
            $isTocPattern = $this->isTocEntryText($text, $inListZone !== null);

            $sectionCandidate = $this->matchCanonicalSectionCandidate($text);
            $subsectionCandidate = $this->matchSubsectionCandidate($text);

            // Blok di dalam zona Daftar Isi / Daftar Gambar / Daftar Tabel
            if ($inListZone !== null) {
                if ($isExplicitTocEntry || $isTocPattern) {
                    $tocBlocks[] = $block;
                    $sections[$currentSectionCode]['blocks'][] = $block;

                    if ($sectionCandidate !== null) {
                        $ignoredCandidates[] = [
                            'block_order' => $block['block_order'],
                            'text' => $text,
                            'reason' => $isExplicitTocEntry ? 'toc_style' : 'toc_dot_leader_or_page_number',
                        ];
                    } elseif ($subsectionCandidate !== null) {
                        $ignoredCandidates[] = [
                            'block_order' => $block['block_order'],
                            'text' => $text,
                            'reason' => 'inside_toc_zone',
                        ];
                    }

                    continue;
                }

                if ($sectionCandidate !== null) {
                    $canExitListZone = $this->shouldExitListZone(
                        $inListZone,
                        $sectionCandidate['code'],
                        $block,
                        $bodyStream,
                        $i,
                        $seenPageBreakAfterListZone
                    );

                    if (! $canExitListZone) {
                        $tocBlocks[] = $block;
                        $sections[$currentSectionCode]['blocks'][] = $block;
                        $ignoredCandidates[] = [
                            'block_order' => $block['block_order'],
                            'text' => $text,
                            'reason' => 'inside_toc_zone',
                        ];

                        continue;
                    }

                    // Keluar dari zona daftar, lanjut daftarkan section baru di bawah
                    $inListZone = null;
                    $seenPageBreakAfterListZone = false;
                } elseif ($inListZone === 'DAFTAR-ISI') {
                    $tocBlocks[] = $block;
                    $sections[$currentSectionCode]['blocks'][] = $block;

                    if ($subsectionCandidate !== null) {
                        $ignoredCandidates[] = [
                            'block_order' => $block['block_order'],
                            'text' => $text,
                            'reason' => 'inside_toc_zone',
                        ];
                    }

                    continue;
                } elseif ($this->looksLikeListEntryItem($text, $inListZone)) {
                    $tocBlocks[] = $block;
                    $sections[$currentSectionCode]['blocks'][] = $block;
                    continue;
                } else {
                    $inListZone = null;
                    $seenPageBreakAfterListZone = false;
                }
            }

            // Proteksi entri TOC liar di luar zona (misalnya Daftar Isi tanpa judul eksplisit)
            if ($isExplicitTocEntry || $this->isStrongTocLeaderText($text)) {
                $tocBlocks[] = $block;

                if ($sectionCandidate !== null || $subsectionCandidate !== null) {
                    $ignoredCandidates[] = [
                        'block_order' => $block['block_order'],
                        'text' => $text,
                        'reason' => $isExplicitTocEntry ? 'toc_style' : 'toc_dot_leader',
                    ];
                }

                continue;
            }

            // Catat calon judul yang ditolak karena berupa kalimat prosa atau kutipan
            if ($sectionCandidate === null) {
                $rejectedReason = $this->detectRejectedSectionReferenceReason($text);
                if ($rejectedReason !== null) {
                    $ignoredCandidates[] = [
                        'block_order' => $block['block_order'],
                        'text' => $text,
                        'reason' => $rejectedReason,
                    ];
                }
            }

            // Deteksi section utama kanonik
            if ($sectionCandidate !== null) {
                $code = $sectionCandidate['code'];
                $title = $sectionCandidate['title'];
                $titleBlockOrder = null;
                $headingBlocks = [$block];

                // Tangani judul BAB dua baris: blok "BAB I" diikuti baris pendek "PENDAHULUAN"
                if (
                    str_starts_with($code, 'BAB-')
                    && $sectionCandidate['has_explicit_title'] === false
                    && isset($bodyStream[$i + 1])
                ) {
                    $nextBlock = $bodyStream[$i + 1];
                    $nextText = trim((string) ($nextBlock['text_content'] ?? ''));

                    if ($this->isContinuationBabTitle($nextBlock, $nextText)) {
                        $title = $nextText;
                        $titleBlockOrder = $nextBlock['block_order'];
                        $headingBlocks[] = $nextBlock;
                        $i++;
                    }
                }

                if (isset($sections[$code])) {
                    $warnings[] = "Bagian {$code} terdeteksi lebih dari satu kali (blok #{$block['block_order']}).";
                    $currentSectionCode = $code;
                    $currentSubsectionLetter = null;
                    $sections[$code]['blocks'][] = $block;
                } else {
                    $sections[$code] = [
                        'code' => $code,
                        'title' => $title !== '' ? $title : $text,
                        'heading_text' => $text,
                        'heading_block_order' => $block['block_order'],
                        'title_block_order' => $titleBlockOrder,
                        'heading_blocks' => $headingBlocks,
                        'blocks' => $headingBlocks,
                        'subsections' => [],
                        'detection_source' => $this->isExplicitHeadingStyle($block) ? 'style+pattern' : 'pattern',
                        'numbering_style' => $sectionCandidate['numbering_style'],
                        'is_ambiguous' => false,
                    ];
                    $sectionOrder[] = $code;
                    $currentSectionCode = $code;
                    $currentSubsectionLetter = null;
                }

                if (in_array($code, self::LIST_ZONES, true)) {
                    $inListZone = $code;
                    $seenPageBreakAfterListZone = false;
                }

                if ($sectionCandidate['numbering_style'] === 'arabic') {
                    $warnings[] = "Bagian {$code} memakai penomoran angka Arab (blok #{$block['block_order']}), sebaiknya angka Romawi.";
                }

                continue;
            }

            // Sebelum section pertama muncul, kumpulkan untuk analisis Cover & Halaman Judul
            if ($currentSectionCode === null) {
                $preBodyBlocks[] = $block;
                continue;
            }

            // Deteksi subbab di dalam BAB asli
            if (str_starts_with($currentSectionCode, 'BAB-') && $subsectionCandidate !== null) {
                $letter = $subsectionCandidate['letter'];
                $subCode = str_replace('BAB-', 'BAB', $currentSectionCode).'-'.$letter;

                if (! isset($sections[$currentSectionCode]['subsections'][$letter])) {
                    $sections[$currentSectionCode]['subsections'][$letter] = [
                        'code' => $subCode,
                        'letter' => $letter,
                        'title' => $subsectionCandidate['title'],
                        'heading_block' => $block,
                        'blocks' => [$block],
                    ];
                    $currentSubsectionLetter = $letter;
                } else {
                    $this->appendBlockToCurrent($sections, $currentSectionCode, $currentSubsectionLetter, $block);
                }

                $sections[$currentSectionCode]['blocks'][] = $block;
                continue;
            }

            // Paragraf isi biasa
            $this->appendBlockToCurrent($sections, $currentSectionCode, $currentSubsectionLetter, $block);
            $bodyParagraphBlocks[] = $block;
        }

        // Analisis Cover & Halaman Judul dari blok sebelum section pertama
        $coverGroupCount = $this->analyzePreBodyCoverPages($preBodyBlocks, $sections, $sectionOrder, $warnings);

        // Urutkan sectionOrder mengikuti posisi blok aktual (COVER & HALAMAN-JUDUL di awal)
        $sectionOrder = $this->sortSectionOrder($sections, $sectionOrder);

        // Catat peringatan urutan section yang melompat mundur
        $structure = new AnalyzedDocumentStructure(
            sections: $sections,
            sectionOrder: $sectionOrder,
            tocBlocks: $tocBlocks,
            ignoredHeadingCandidates: $ignoredCandidates,
            bodyParagraphBlocks: $bodyParagraphBlocks,
            headerBlocks: $headerBlocks,
            footerBlocks: $footerBlocks,
            warnings: $warnings,
            coverGroupCount: $coverGroupCount,
        );

        foreach ($structure->sectionOrder as $code) {
            if ($structure->isOutOfOrder($code)) {
                $warnings[] = "Urutan bagian {$code} tidak sesuai kerangka kanonik pedoman.";
            }
        }

        return new AnalyzedDocumentStructure(
            sections: $structure->sections,
            sectionOrder: $structure->sectionOrder,
            tocBlocks: $structure->tocBlocks,
            ignoredHeadingCandidates: $structure->ignoredHeadingCandidates,
            bodyParagraphBlocks: $structure->bodyParagraphBlocks,
            headerBlocks: $structure->headerBlocks,
            footerBlocks: $structure->footerBlocks,
            warnings: array_values(array_unique($warnings)),
            coverGroupCount: $coverGroupCount,
        );
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function normalizeBlock(array $block): array
    {
        $type = $block['block_type'] ?? DocumentBlockType::Other->value;

        return [
            'block_order' => (int) ($block['block_order'] ?? 0),
            'block_type' => $type instanceof DocumentBlockType ? $type->value : (string) $type,
            'section_code' => $block['section_code'] ?? null,
            'section_title' => $block['section_title'] ?? null,
            'subsection_code' => $block['subsection_code'] ?? null,
            'subsection_title' => $block['subsection_title'] ?? null,
            'paragraph_code' => $block['paragraph_code'] ?? null,
            'text_content' => $block['text_content'] ?? null,
            'style_name' => isset($block['style_name']) ? (string) $block['style_name'] : null,
            'format_metadata' => is_array($block['format_metadata'] ?? null) ? $block['format_metadata'] : [],
            'page_number' => isset($block['page_number']) ? (int) $block['page_number'] : null,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $sections
     * @param  array<string, mixed>  $block
     */
    private function appendBlockToCurrent(
        array &$sections,
        string $sectionCode,
        ?string $subsectionLetter,
        array $block
    ): void {
        $sections[$sectionCode]['blocks'][] = $block;

        if (
            $subsectionLetter !== null
            && isset($sections[$sectionCode]['subsections'][$subsectionLetter])
        ) {
            $sections[$sectionCode]['subsections'][$subsectionLetter]['blocks'][] = $block;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $preBodyBlocks
     * @param  array<string, array<string, mixed>>  $sections
     * @param  list<string>  $sectionOrder
     * @param  list<string>  $warnings
     */
    private function analyzePreBodyCoverPages(
        array $preBodyBlocks,
        array &$sections,
        array &$sectionOrder,
        array &$warnings
    ): int {
        if ($preBodyBlocks === []) {
            return 0;
        }

        $groups = [];
        $currentGroup = [];

        foreach ($preBodyBlocks as $block) {
            if ($block['block_type'] === DocumentBlockType::PageBreak->value) {
                if ($currentGroup !== []) {
                    $groups[] = $currentGroup;
                    $currentGroup = [];
                }
                continue;
            }

            $hasContent = trim((string) ($block['text_content'] ?? '')) !== ''
                || $block['block_type'] === DocumentBlockType::Image->value;

            if ($hasContent) {
                $currentGroup[] = $block;
            }
        }

        if ($currentGroup !== []) {
            $groups[] = $currentGroup;
        }

        $coverGroups = [];

        foreach ($groups as $group) {
            if ($this->groupLooksLikeCover($group)) {
                $coverGroups[] = $group;
            }
        }

        if ($coverGroups === [] && $groups !== []) {
            // Fallback: blok sebelum section pertama dianggap cover ambigu bila punya >= 2 blok teks
            $firstTextCount = count(array_filter(
                $groups[0],
                static fn (array $b): bool => trim((string) ($b['text_content'] ?? '')) !== ''
            ));

            if ($firstTextCount >= 2) {
                $firstBlock = $groups[0][0];
                $sections['COVER'] = [
                    'code' => 'COVER',
                    'title' => 'Sampul / Cover',
                    'heading_text' => trim((string) ($firstBlock['text_content'] ?? '')),
                    'heading_block_order' => $firstBlock['block_order'],
                    'title_block_order' => null,
                    'heading_blocks' => [$firstBlock],
                    'blocks' => $groups[0],
                    'subsections' => [],
                    'detection_source' => 'pre_body_heuristic',
                    'numbering_style' => null,
                    'is_ambiguous' => true,
                ];
                $sectionOrder[] = 'COVER';
                $warnings[] = 'Halaman sampul terdeteksi dari teks pra-isi tetapi belum memuat penanda eksplisit "LAPORAN PKL".';
            }

            return count($groups);
        }

        if ($coverGroups !== []) {
            $firstCover = $coverGroups[0];
            $firstBlock = $firstCover[0];
            $sections['COVER'] = [
                'code' => 'COVER',
                'title' => 'Sampul / Cover',
                'heading_text' => trim((string) ($firstBlock['text_content'] ?? '')),
                'heading_block_order' => $firstBlock['block_order'],
                'title_block_order' => null,
                'heading_blocks' => [$firstBlock],
                'blocks' => $firstCover,
                'subsections' => [],
                'detection_source' => 'cover_markers',
                'numbering_style' => null,
                'is_ambiguous' => false,
            ];
            $sectionOrder[] = 'COVER';
        }

        if (count($coverGroups) >= 2 && ! isset($sections['HALAMAN-JUDUL'])) {
            $titleCover = $coverGroups[1];
            $firstBlock = $titleCover[0];
            $sections['HALAMAN-JUDUL'] = [
                'code' => 'HALAMAN-JUDUL',
                'title' => 'Halaman Judul',
                'heading_text' => trim((string) ($firstBlock['text_content'] ?? '')),
                'heading_block_order' => $firstBlock['block_order'],
                'title_block_order' => null,
                'heading_blocks' => [$firstBlock],
                'blocks' => $titleCover,
                'subsections' => [],
                'detection_source' => 'cover_duplicate_after_page_break',
                'numbering_style' => null,
                'is_ambiguous' => false,
            ];
            $sectionOrder[] = 'HALAMAN-JUDUL';
        }

        return count($coverGroups);
    }

    /**
     * @param  list<array<string, mixed>>  $group
     */
    private function groupLooksLikeCover(array $group): bool
    {
        $combined = mb_strtoupper(
            implode(' ', array_map(static fn (array $b): string => (string) ($b['text_content'] ?? ''), $group)),
            'UTF-8'
        );

        $score = 0;

        if (preg_match('/LAPORAN\s+(PKL|PRAKERIN|PRAKTIK\s+KERJA\s+LAPANG)/u', $combined) === 1) {
            $score += 2;
        }
        if (str_contains($combined, 'NIS')) {
            $score++;
        }
        if (str_contains($combined, 'SMK') || str_contains($combined, 'KOMPETENSI KEAHLIAN')) {
            $score++;
        }
        if (preg_match('/\b20\d{2}\b/u', $combined) === 1) {
            $score++;
        }

        return $score >= 2;
    }

    /**
     * @param  array<string, array<string, mixed>>  $sections
     * @param  list<string>  $sectionOrder
     * @return list<string>
     */
    private function sortSectionOrder(array $sections, array $sectionOrder): array
    {
        $unique = array_values(array_unique($sectionOrder));

        usort($unique, static function (string $a, string $b) use ($sections): int {
            $orderA = (int) ($sections[$a]['heading_block_order'] ?? PHP_INT_MAX);
            $orderB = (int) ($sections[$b]['heading_block_order'] ?? PHP_INT_MAX);

            return $orderA <=> $orderB;
        });

        return $unique;
    }

    /**
     * @return array{code: string, title: string, has_explicit_title: bool, numbering_style: ?string}|null
     */
    private function matchCanonicalSectionCandidate(string $text): ?array
    {
        $trimmed = trim($text);

        if ($trimmed === '' || mb_strlen($trimmed, 'UTF-8') > 95 || substr_count($trimmed, "\n") > 2) {
            return null;
        }

        // Tolak teks yang diawali atau diakhiri tanda kutip
        if (preg_match('/^["\'“”‘’]|["\'“”‘’]$/u', $trimmed) === 1) {
            return null;
        }

        // Tolak kalimat tanya, seru, titik koma, atau kalimat berita panjang
        if (preg_match('/[?!;]/u', $trimmed) === 1) {
            return null;
        }

        if ($this->containsProseIndicator($trimmed)) {
            return null;
        }

        $singleLine = trim((string) preg_replace('/\s+/u', ' ', $trimmed));
        $wordCount = count(preg_split('/\s+/u', $singleLine) ?: []);

        if ($wordCount > 10) {
            return null;
        }

        if (str_ends_with($singleLine, '.') && $wordCount > 4) {
            return null;
        }

        $cleanedUpper = mb_strtoupper(rtrim($singleLine, " \t:."), 'UTF-8');

        // Deteksi BAB Romawi atau Arab (maks. 4–5)
        if (preg_match('/^BAB\s+([IVXLC]+)(?:\s*[:.\-]\s*(.*)|\s+(.*))?$/iu', $singleLine, $matches) === 1) {
            $roman = strtoupper($matches[1]);
            $title = trim((string) ($matches[2] ?? $matches[3] ?? ''), " \t:.");

            if ($title !== '' && (str_contains($title, ',') || preg_match('/\bDAN\s+BAB\b/iu', $title) === 1)) {
                return null;
            }

            return [
                'code' => "BAB-{$roman}",
                'title' => $title,
                'has_explicit_title' => $title !== '',
                'numbering_style' => 'roman',
            ];
        }

        if (preg_match('/^BAB\s+([1-5])(?:\s*[:.\-]\s*(.*)|\s+(.*))?$/iu', $singleLine, $matches) === 1) {
            $roman = self::ARABIC_TO_ROMAN[$matches[1]] ?? $matches[1];
            $title = trim((string) ($matches[2] ?? $matches[3] ?? ''), " \t:.");

            if ($title !== '' && str_contains($title, ',')) {
                return null;
            }

            return [
                'code' => "BAB-{$roman}",
                'title' => $title,
                'has_explicit_title' => $title !== '',
                'numbering_style' => 'arabic',
            ];
        }

        // Deteksi bagian awal & akhir
        foreach (self::SECTION_ALIASES as $code => $aliases) {
            foreach ($aliases as $alias) {
                if ($cleanedUpper === $alias) {
                    return [
                        'code' => $code,
                        'title' => $singleLine,
                        'has_explicit_title' => true,
                        'numbering_style' => null,
                    ];
                }

                if ($code === 'LAMPIRAN' && preg_match('/^LAMPIRAN\s+(?:\d+|[A-Z])\b/u', $cleanedUpper) === 1) {
                    return [
                        'code' => $code,
                        'title' => $singleLine,
                        'has_explicit_title' => true,
                        'numbering_style' => null,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @return array{letter: string, title: string}|null
     */
    private function matchSubsectionCandidate(string $text): ?array
    {
        $singleLine = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($singleLine === '' || mb_strlen($singleLine, 'UTF-8') > 85) {
            return null;
        }

        if (preg_match('/^["\'“”‘’]|[?!;"]/u', $singleLine) === 1) {
            return null;
        }

        if (preg_match('/^([A-H])\.\s+(.{2,80})$/u', $singleLine, $matches) !== 1) {
            return null;
        }

        $title = trim($matches[2]);
        $wordCount = count(preg_split('/\s+/u', $title) ?: []);

        if ($wordCount > 9 || (str_ends_with($title, '.') && $wordCount > 4) || $this->containsProseIndicator($title)) {
            return null;
        }

        return [
            'letter' => $matches[1],
            'title' => $title,
        ];
    }

    private function detectRejectedSectionReferenceReason(string $text): ?string
    {
        $singleLine = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (preg_match('/^["\'“”‘’]\s*(BAB\s+[IVXLC1-5]|DAFTAR\s+(ISI|PUSTAKA|GAMBAR|TABEL))/iu', $singleLine) === 1) {
            return 'quoted_reference';
        }

        if (preg_match('/^BAB\s+[IVXLC1-5]\b/iu', $singleLine) === 1) {
            return 'prose_sentence';
        }

        return null;
    }

    private function containsProseIndicator(string $text): bool
    {
        return preg_match(
            '/\b(membahas|merupakan|menjelaskan|berisi|terdiri\s+(?:atas|dari)|adalah|yaitu|yakni|sebagaimana|berikut\s+ini|dilihat\s+pada|uraian\s+mengenai|pada\s+bab|dijelaskan\s+bahwa)\b/iu',
            $text
        ) === 1;
    }

    private function isTocStyle(?string $styleName): bool
    {
        if ($styleName === null || trim($styleName) === '') {
            return false;
        }

        return preg_match('/\b(toc\s*\d*|table\s+of\s+contents|daftar\s+(isi|gambar|tabel))\b/i', $styleName) === 1;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function isExplicitHeadingStyle(array $block): bool
    {
        $styleName = (string) ($block['style_name'] ?? '');

        if ($this->isTocStyle($styleName)) {
            return false;
        }

        if (preg_match('/^(heading|judul)\s*\d*/i', $styleName) === 1) {
            return true;
        }

        return isset($block['format_metadata']['heading_level'])
            && is_numeric($block['format_metadata']['heading_level'])
            && (int) $block['format_metadata']['heading_level'] <= 2;
    }

    private function isStrongTocLeaderText(string $text): bool
    {
        $singleLine = trim((string) preg_replace('/\s+/u', ' ', $text));

        return preg_match('/(?:\.{3,}|…+|·{3,}|_{3,})\s*(?:[ivxlcdm]{1,6}|\d{1,4})?\s*$/iu', $singleLine) === 1
            || preg_match('/(?:\.\s+){3,}\.?\s*(?:[ivxlcdm]{1,6}|\d{1,4})?\s*$/iu', $singleLine) === 1;
    }

    private function isTocEntryText(string $text, bool $insideListZone): bool
    {
        if ($this->isStrongTocLeaderText($text)) {
            return true;
        }

        if (! $insideListZone) {
            return false;
        }

        $singleLine = trim((string) preg_replace('/\s+/u', ' ', $text));

        // Tabulasi ke nomor halaman yang berubah menjadi spasi di ekstraktor: "BAB I PENDAHULUAN 1" atau "KATA PENGANTAR iv"
        return preg_match('/\s+(?:\d{1,4}|[ivxlcdm]{1,6})\s*$/u', $singleLine) === 1;
    }

    private function looksLikeListEntryItem(string $text, string $zone): bool
    {
        return match ($zone) {
            'DAFTAR-GAMBAR' => preg_match('/^gambar\s+\d/iu', $text) === 1,
            'DAFTAR-TABEL' => preg_match('/^tabel\s+\d/iu', $text) === 1,
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  list<array<string, mixed>>  $bodyStream
     */
    private function shouldExitListZone(
        string $currentZone,
        string $candidateCode,
        array $block,
        array $bodyStream,
        int $currentIndex,
        bool $seenPageBreak
    ): bool {
        if ($candidateCode === $currentZone) {
            return false;
        }

        if ($seenPageBreak) {
            return true;
        }

        if ($this->isExplicitHeadingStyle($block)) {
            return true;
        }

        // Daftar Gambar dan Daftar Tabel dapat langsung diikuti daftar lain atau BAB
        if (in_array($currentZone, ['DAFTAR-GAMBAR', 'DAFTAR-TABEL'], true)) {
            return true;
        }

        // Di dalam DAFTAR-ISI tanpa page break/heading style: cek apakah ada isi asli di depannya
        if ($candidateCode === 'DAFTAR-GAMBAR' || $candidateCode === 'DAFTAR-TABEL') {
            $next = $bodyStream[$currentIndex + 1] ?? null;
            $nextText = trim((string) ($next['text_content'] ?? ''));

            return $next !== null && $this->looksLikeListEntryItem($nextText, $candidateCode);
        }

        return $this->looksFollowedByBodyProse($bodyStream, $currentIndex);
    }

    /**
     * @param  list<array<string, mixed>>  $bodyStream
     */
    private function looksFollowedByBodyProse(array $bodyStream, int $currentIndex): bool
    {
        $inspected = 0;
        $limit = count($bodyStream);

        for ($j = $currentIndex + 1; $j < $limit && $inspected < 6; $j++) {
            $next = $bodyStream[$j];
            $nextType = $next['block_type'];

            if ($nextType === DocumentBlockType::PageBreak->value) {
                return false;
            }

            if ($nextType !== DocumentBlockType::Paragraph->value && $nextType !== DocumentBlockType::Heading->value) {
                continue;
            }

            $nextText = trim((string) ($next['text_content'] ?? ''));

            if ($nextText === '') {
                continue;
            }

            $inspected++;

            if ($this->isTocStyle($next['style_name']) || $this->isTocEntryText($nextText, true)) {
                return false;
            }

            if ($this->matchCanonicalSectionCandidate($nextText) !== null) {
                return false;
            }

            if ($this->matchSubsectionCandidate($nextText) !== null) {
                continue;
            }

            $words = count(preg_split('/\s+/u', $nextText) ?: []);

            if (mb_strlen($nextText, 'UTF-8') >= 60 && $words >= 8) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $nextBlock
     */
    private function isContinuationBabTitle(array $nextBlock, string $nextText): bool
    {
        if ($nextText === '' || mb_strlen($nextText, 'UTF-8') > 60) {
            return false;
        }

        if (
            $nextBlock['block_type'] !== DocumentBlockType::Heading->value
            && $nextBlock['block_type'] !== DocumentBlockType::Paragraph->value
        ) {
            return false;
        }

        if (
            $this->isTocStyle($nextBlock['style_name'])
            || $this->isStrongTocLeaderText($nextText)
            || $this->matchCanonicalSectionCandidate($nextText) !== null
            || $this->matchSubsectionCandidate($nextText) !== null
            || $this->containsProseIndicator($nextText)
            || str_ends_with($nextText, '.')
        ) {
            return false;
        }

        return true;
    }
}