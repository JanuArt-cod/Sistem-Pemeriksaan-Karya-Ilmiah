<?php

namespace App\Domain\Documents;

use App\Enums\DocumentBlockType;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use RuntimeException;
use ZipArchive;

class DocxExtractor
{
    private const W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const R_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const WP_NS = 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing';

    private const MAX_BLOCKS = 5000;

    private const MAX_XML_BYTES = 25 * 1024 * 1024; // 25 MB

    private const TWIPS_PER_CM = 566.9291;

    /**
     * Mengekstrak struktur, teks, dan metadata format dasar dari file DOCX yang sudah tervalidasi.
     */
    public function extract(string $filePath): DocxExtractionResult
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new RuntimeException('File DOCX tidak ditemukan atau tidak dapat dibaca.');
        }

        $zip = new ZipArchive();
        $openResult = $zip->open($filePath, ZipArchive::RDONLY);

        if ($openResult !== true) {
            throw new RuntimeException('Arsip DOCX tidak dapat dibuka untuk ekstraksi.');
        }

        try {
            $documentXml = $this->readZipEntry($zip, 'word/document.xml');

            if ($documentXml === null) {
                throw new RuntimeException('Komponen utama word/document.xml tidak ditemukan.');
            }

            $dom = $this->loadXmlSafely($documentXml, 'word/document.xml');
            $xpath = $this->createXPath($dom);

            $stylesMap = $this->parseStylesMap($zip);
            $defaultRunFormat = $this->parseDefaultRunFormat($zip);
            $sectionMetadata = $this->extractSectionMetadata($xpath);

            $blocks = [];
            $blockOrder = 0;

            $this->extractHeaderFooterBlocks($zip, 'header', DocumentBlockType::Header, $blocks, $blockOrder);
            $this->extractBodyBlocks($xpath, $stylesMap, $defaultRunFormat, $blocks, $blockOrder);
            $this->extractHeaderFooterBlocks($zip, 'footer', DocumentBlockType::Footer, $blocks, $blockOrder);

            $stats = $this->computeStats($blocks);

            return new DocxExtractionResult(
                documentMetadata: [
                    'sections' => $sectionMetadata,
                    'default_format' => $defaultRunFormat,
                    'extractor' => 'ooxml-dom-v1',
                ],
                blocks: $blocks,
                stats: $stats,
            );
        } finally {
            $zip->close();
        }
    }

    private function readZipEntry(ZipArchive $zip, string $entryName): ?string
    {
        $stat = $zip->statName($entryName);

        if ($stat === false) {
            return null;
        }

        $size = (int) ($stat['size'] ?? 0);

        if ($size <= 0 || $size > self::MAX_XML_BYTES) {
            return null;
        }

        $content = $zip->getFromName($entryName);

        return is_string($content) ? $content : null;
    }

    private function loadXmlSafely(string $xml, string $label): DOMDocument
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previousErrors = libxml_use_internal_errors(true);

        try {
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        if (! $loaded) {
            throw new RuntimeException("Struktur XML pada {$label} tidak dapat diurai.");
        }

        return $dom;
    }

    private function createXPath(DOMDocument $dom): DOMXPath
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W_NS);
        $xpath->registerNamespace('r', self::R_NS);
        $xpath->registerNamespace('wp', self::WP_NS);

        return $xpath;
    }

    /**
     * @return array<string, array{name: string, outline_level: ?int}>
     */
    private function parseStylesMap(ZipArchive $zip): array
    {
        $xml = $this->readZipEntry($zip, 'word/styles.xml');

        if ($xml === null) {
            return [];
        }

        $dom = $this->loadXmlSafely($xml, 'word/styles.xml');
        $xpath = $this->createXPath($dom);
        $map = [];

        $styleNodes = $xpath->query('/w:styles/w:style');

        if ($styleNodes === false) {
            return [];
        }

        foreach ($styleNodes as $styleNode) {
            if (! $styleNode instanceof DOMElement) {
                continue;
            }

            $styleId = $styleNode->getAttributeNS(self::W_NS, 'styleId');

            if ($styleId === '') {
                continue;
            }

            $nameNode = $xpath->query('w:name', $styleNode)?->item(0);
            $name = $nameNode instanceof DOMElement
                ? $nameNode->getAttributeNS(self::W_NS, 'val')
                : $styleId;

            $outlineNode = $xpath->query('w:pPr/w:outlineLvl', $styleNode)?->item(0);
            $outlineLevel = null;

            if ($outlineNode instanceof DOMElement) {
                $rawOutline = $outlineNode->getAttributeNS(self::W_NS, 'val');
                if (is_numeric($rawOutline)) {
                    $outlineLevel = (int) $rawOutline + 1;
                }
            }

            $map[$styleId] = [
                'name' => $name !== '' ? $name : $styleId,
                'outline_level' => $outlineLevel,
            ];
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseDefaultRunFormat(ZipArchive $zip): array
    {
        $xml = $this->readZipEntry($zip, 'word/styles.xml');

        if ($xml === null) {
            return [];
        }

        $dom = $this->loadXmlSafely($xml, 'word/styles.xml');
        $xpath = $this->createXPath($dom);
        $rPr = $xpath->query('/w:styles/w:docDefaults/w:rPrDefault/w:rPr')?->item(0);

        if (! $rPr instanceof DOMElement) {
            return [];
        }

        return $this->extractRunProperties($xpath, $rPr);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractSectionMetadata(DOMXPath $xpath): array
    {
        $sections = [];
        $nodes = $xpath->query('//w:sectPr');

        if ($nodes === false) {
            return [];
        }

        $index = 1;

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $pgSz = $xpath->query('w:pgSz', $node)?->item(0);
            $pgMar = $xpath->query('w:pgMar', $node)?->item(0);

            $widthTwips = $this->intAttr($pgSz, 'w');
            $heightTwips = $this->intAttr($pgSz, 'h');

            $topTwips = $this->intAttr($pgMar, 'top');
            $rightTwips = $this->intAttr($pgMar, 'right');
            $bottomTwips = $this->intAttr($pgMar, 'bottom');
            $leftTwips = $this->intAttr($pgMar, 'left');

            $sections[] = [
                'section_index' => $index++,
                'page_width_cm' => $this->twipsToCm($widthTwips),
                'page_height_cm' => $this->twipsToCm($heightTwips),
                'margin_top_cm' => $this->twipsToCm($topTwips),
                'margin_right_cm' => $this->twipsToCm($rightTwips),
                'margin_bottom_cm' => $this->twipsToCm($bottomTwips),
                'margin_left_cm' => $this->twipsToCm($leftTwips),
                'margins_twips' => [
                    'top' => $topTwips,
                    'right' => $rightTwips,
                    'bottom' => $bottomTwips,
                    'left' => $leftTwips,
                ],
            ];
        }

        return $sections;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    private function extractHeaderFooterBlocks(
        ZipArchive $zip,
        string $prefix,
        DocumentBlockType $blockType,
        array &$blocks,
        int &$blockOrder
    ): void {
        $entries = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) ($zip->getNameIndex($i) ?: '');

            if (preg_match('#^word/'.$prefix.'\d*\.xml$#i', $name) === 1) {
                $entries[] = $name;
            }
        }

        sort($entries);

        foreach ($entries as $entry) {
            if ($blockOrder >= self::MAX_BLOCKS) {
                break;
            }

            $xml = $this->readZipEntry($zip, $entry);

            if ($xml === null) {
                continue;
            }

            $dom = $this->loadXmlSafely($xml, $entry);
            $xpath = $this->createXPath($dom);
            $text = $this->normalizeText($this->collectTextFromNode($xpath, $dom->documentElement));

            if ($text === '') {
                continue;
            }

            $this->pushBlock($blocks, $blockOrder, [
                'block_type' => $blockType->value,
                'section_code' => null,
                'section_title' => null,
                'subsection_code' => null,
                'subsection_title' => null,
                'paragraph_code' => null,
                'text_content' => $text,
                'style_name' => null,
                'format_metadata' => [
                    'source_part' => $entry,
                ],
                'page_number' => null,
            ]);
        }
    }

    /**
     * @param  array<string, array{name: string, outline_level: ?int}>  $stylesMap
     * @param  array<string, mixed>  $defaultRunFormat
     * @param  list<array<string, mixed>>  $blocks
     */
    private function extractBodyBlocks(
        DOMXPath $xpath,
        array $stylesMap,
        array $defaultRunFormat,
        array &$blocks,
        int &$blockOrder
    ): void {
        $body = $xpath->query('/w:document/w:body')?->item(0);

        if (! $body instanceof DOMElement) {
            return;
        }

        $sectionCode = null;
        $sectionTitle = null;
        $subsectionCode = null;
        $subsectionTitle = null;
        $paragraphCounter = 0;

        foreach ($body->childNodes as $child) {
            if ($blockOrder >= self::MAX_BLOCKS) {
                break;
            }

            if (! $child instanceof DOMElement || $child->namespaceURI !== self::W_NS) {
                continue;
            }

            if ($child->localName === 'p') {
                $this->processParagraphElement(
                    $xpath,
                    $child,
                    $stylesMap,
                    $defaultRunFormat,
                    $sectionCode,
                    $sectionTitle,
                    $subsectionCode,
                    $subsectionTitle,
                    $paragraphCounter,
                    $blocks,
                    $blockOrder
                );
            } elseif ($child->localName === 'tbl') {
                $this->processTableElement(
                    $xpath,
                    $child,
                    $sectionCode,
                    $sectionTitle,
                    $subsectionCode,
                    $subsectionTitle,
                    $blocks,
                    $blockOrder
                );
            }
        }
    }

    /**
     * @param  array<string, array{name: string, outline_level: ?int}>  $stylesMap
     * @param  array<string, mixed>  $defaultRunFormat
     * @param  list<array<string, mixed>>  $blocks
     */
    private function processParagraphElement(
        DOMXPath $xpath,
        DOMElement $paragraph,
        array $stylesMap,
        array $defaultRunFormat,
        ?string &$sectionCode,
        ?string &$sectionTitle,
        ?string &$subsectionCode,
        ?string &$subsectionTitle,
        int &$paragraphCounter,
        array &$blocks,
        int &$blockOrder
    ): void {
        $pPr = $xpath->query('w:pPr', $paragraph)?->item(0);
        $styleId = null;
        $styleName = null;
        $outlineLevel = null;

        if ($pPr instanceof DOMElement) {
            $pStyleNode = $xpath->query('w:pStyle', $pPr)?->item(0);
            if ($pStyleNode instanceof DOMElement) {
                $styleId = $pStyleNode->getAttributeNS(self::W_NS, 'val');
                $styleMeta = $stylesMap[$styleId] ?? null;
                $styleName = $styleMeta['name'] ?? ($styleId !== '' ? $styleId : null);
                $outlineLevel = $styleMeta['outline_level'] ?? null;
            }

            $pageBreakBefore = $xpath->query('w:pageBreakBefore', $pPr)?->item(0);
            if ($pageBreakBefore instanceof DOMElement && $blockOrder < self::MAX_BLOCKS) {
                $this->pushBlock($blocks, $blockOrder, [
                    'block_type' => DocumentBlockType::PageBreak->value,
                    'section_code' => $sectionCode,
                    'section_title' => $sectionTitle,
                    'subsection_code' => $subsectionCode,
                    'subsection_title' => $subsectionTitle,
                    'paragraph_code' => null,
                    'text_content' => null,
                    'style_name' => $styleName,
                    'format_metadata' => ['reason' => 'pageBreakBefore'],
                    'page_number' => null,
                ]);
            }
        }

        $text = $this->normalizeText($this->collectTextFromNode($xpath, $paragraph));
        $hasExplicitPageBreak = ($xpath->query('.//w:br[@w:type="page"]', $paragraph)?->length ?? 0) > 0;
        $drawings = $xpath->query('.//w:drawing | .//w:pict', $paragraph);
        $imageCount = $drawings !== false ? $drawings->length : 0;

        if ($text !== '' && $blockOrder < self::MAX_BLOCKS) {
            $formatMetadata = array_merge(
                $defaultRunFormat,
                $this->extractParagraphFormat($xpath, $paragraph, $pPr instanceof DOMElement ? $pPr : null)
            );

            $detectedHeading = $this->detectHeading($text, $styleName, $outlineLevel);

            if ($detectedHeading !== null) {
                $formatMetadata['heading_level'] = $detectedHeading['level'];

                if ($detectedHeading['section_code'] !== null) {
                    $sectionCode = $detectedHeading['section_code'];
                    $sectionTitle = $detectedHeading['title'];
                    $subsectionCode = null;
                    $subsectionTitle = null;
                    $paragraphCounter = 0;
                } elseif ($detectedHeading['subsection_code'] !== null) {
                    $subsectionCode = $this->qualifySubsectionCode($sectionCode, $detectedHeading['subsection_code']);
                    $subsectionTitle = $detectedHeading['title'];
                    $paragraphCounter = 0;
                }

                $this->pushBlock($blocks, $blockOrder, [
                    'block_type' => DocumentBlockType::Heading->value,
                    'section_code' => $sectionCode,
                    'section_title' => $sectionTitle,
                    'subsection_code' => $subsectionCode,
                    'subsection_title' => $subsectionTitle,
                    'paragraph_code' => null,
                    'text_content' => $text,
                    'style_name' => $styleName,
                    'format_metadata' => $formatMetadata,
                    'page_number' => null,
                ]);
            } else {
                $paragraphCounter++;
                $paragraphCode = 'P'.str_pad((string) $paragraphCounter, 3, '0', STR_PAD_LEFT);

                $this->pushBlock($blocks, $blockOrder, [
                    'block_type' => DocumentBlockType::Paragraph->value,
                    'section_code' => $sectionCode,
                    'section_title' => $sectionTitle,
                    'subsection_code' => $subsectionCode,
                    'subsection_title' => $subsectionTitle,
                    'paragraph_code' => $paragraphCode,
                    'text_content' => $text,
                    'style_name' => $styleName,
                    'format_metadata' => $formatMetadata,
                    'page_number' => null,
                ]);
            }
        }

        if ($imageCount > 0 && $drawings !== false) {
            foreach ($drawings as $drawing) {
                if ($blockOrder >= self::MAX_BLOCKS) {
                    break;
                }

                $docPr = $drawing instanceof DOMElement
                    ? $xpath->query('.//wp:docPr', $drawing)?->item(0)
                    : null;

                $altText = $docPr instanceof DOMElement
                    ? trim($docPr->getAttribute('descr') ?: $docPr->getAttribute('name'))
                    : '';

                $this->pushBlock($blocks, $blockOrder, [
                    'block_type' => DocumentBlockType::Image->value,
                    'section_code' => $sectionCode,
                    'section_title' => $sectionTitle,
                    'subsection_code' => $subsectionCode,
                    'subsection_title' => $subsectionTitle,
                    'paragraph_code' => null,
                    'text_content' => $altText !== '' ? $altText : null,
                    'style_name' => $styleName,
                    'format_metadata' => [
                        'has_alt_text' => $altText !== '',
                        'caption_hint' => $text !== '' ? $text : null,
                    ],
                    'page_number' => null,
                ]);
            }
        }

        if ($hasExplicitPageBreak && $blockOrder < self::MAX_BLOCKS) {
            $this->pushBlock($blocks, $blockOrder, [
                'block_type' => DocumentBlockType::PageBreak->value,
                'section_code' => $sectionCode,
                'section_title' => $sectionTitle,
                'subsection_code' => $subsectionCode,
                'subsection_title' => $subsectionTitle,
                'paragraph_code' => null,
                'text_content' => null,
                'style_name' => $styleName,
                'format_metadata' => ['reason' => 'explicit_br'],
                'page_number' => null,
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    private function processTableElement(
        DOMXPath $xpath,
        DOMElement $table,
        ?string $sectionCode,
        ?string $sectionTitle,
        ?string $subsectionCode,
        ?string $subsectionTitle,
        array &$blocks,
        int &$blockOrder
    ): void {
        $rows = $xpath->query('w:tr', $table);
        $rowCount = $rows !== false ? $rows->length : 0;
        $maxCols = 0;
        $lines = [];

        if ($rows !== false) {
            foreach ($rows as $row) {
                if (! $row instanceof DOMElement) {
                    continue;
                }

                $cells = $xpath->query('w:tc', $row);
                $cellCount = $cells !== false ? $cells->length : 0;
                $maxCols = max($maxCols, $cellCount);

                $cellTexts = [];
                if ($cells !== false) {
                    foreach ($cells as $cell) {
                        if ($cell instanceof DOMNode) {
                            $cellTexts[] = $this->normalizeText($this->collectTextFromNode($xpath, $cell));
                        }
                    }
                }

                $rowLine = trim(implode(' | ', $cellTexts));
                if ($rowLine !== '') {
                    $lines[] = $rowLine;
                }
            }
        }

        $this->pushBlock($blocks, $blockOrder, [
            'block_type' => DocumentBlockType::Table->value,
            'section_code' => $sectionCode,
            'section_title' => $sectionTitle,
            'subsection_code' => $subsectionCode,
            'subsection_title' => $subsectionTitle,
            'paragraph_code' => null,
            'text_content' => $lines !== [] ? implode("\n", $lines) : null,
            'style_name' => 'Table',
            'format_metadata' => [
                'row_count' => $rowCount,
                'column_count' => $maxCols,
            ],
            'page_number' => null,
        ]);
    }

    /**
     * @return array{level: int, section_code: ?string, subsection_code: ?string, title: string}|null
     */
    private function detectHeading(string $text, ?string $styleName, ?int $outlineLevel): ?array
    {
        $upper = mb_strtoupper($text, 'UTF-8');
        $styleMatch = [];
        $hasHeadingStyle = ($styleName !== null && preg_match('/^(heading|judul)\s*(\d)?/i', $styleName, $styleMatch) === 1)
            || $outlineLevel !== null;

        if (preg_match('/^BAB\s+([IVXLC]+)(?:\s*[:\-]\s*(.*)|\s+(.*))?$/iu', $text, $matches) === 1) {
            $roman = mb_strtoupper($matches[1], 'UTF-8');
            $rawTitle = trim((string) (($matches[2] ?? '') !== '' ? $matches[2] : ($matches[3] ?? '')));

            if ($this->isPlausibleSectionHeading($text, $rawTitle, $hasHeadingStyle)) {
                return [
                    'level' => 1,
                    'section_code' => "BAB-{$roman}",
                    'subsection_code' => null,
                    'title' => $rawTitle !== '' ? $rawTitle : $text,
                ];
            }
        }

        $frontBackSections = [
            'LEMBAR PENGESAHAN' => 'LEMBAR-PENGESAHAN',
            'KATA PENGANTAR' => 'KATA-PENGANTAR',
            'DAFTAR ISI' => 'DAFTAR-ISI',
            'DAFTAR GAMBAR' => 'DAFTAR-GAMBAR',
            'DAFTAR TABEL' => 'DAFTAR-TABEL',
            'DAFTAR PUSTAKA' => 'DAFTAR-PUSTAKA',
            'LAMPIRAN' => 'LAMPIRAN',
        ];

        foreach ($frontBackSections as $prefix => $code) {
            if ($upper === $prefix || str_starts_with($upper, $prefix.' ')) {
                $suffix = trim(mb_substr($text, mb_strlen($prefix, 'UTF-8'), null, 'UTF-8'));

                if (! $this->isPlausibleSectionHeading($text, $suffix, $hasHeadingStyle)) {
                    break;
                }

                return [
                    'level' => 1,
                    'section_code' => $code,
                    'subsection_code' => null,
                    'title' => $text,
                ];
            }
        }

        if (preg_match('/^([A-Z])\.\s+(.{2,140})$/u', $text, $matches) === 1) {
            return [
                'level' => 2,
                'section_code' => null,
                'subsection_code' => $matches[1],
                'title' => trim($matches[2]),
            ];
        }

        if ($hasHeadingStyle) {
            $level = $outlineLevel ?? (isset($styleMatch[2]) && is_numeric($styleMatch[2]) ? (int) $styleMatch[2] : 1);

            return [
                'level' => max(1, min(6, $level)),
                'section_code' => null,
                'subsection_code' => null,
                'title' => $text,
            ];
        }

        return null;
    }

    private function isPlausibleSectionHeading(string $text, string $title, bool $hasHeadingStyle): bool
    {
        if ($title === '') {
            return true;
        }

        if (mb_strlen($text, 'UTF-8') > 140 || mb_strlen($title, 'UTF-8') > 120) {
            return false;
        }

        $words = preg_split('/\s+/u', $title, -1, PREG_SPLIT_NO_EMPTY);
        $wordCount = is_array($words) ? count($words) : 0;

        if ($wordCount > 14) {
            return false;
        }

        $hasLetters = preg_match('/\p{L}/u', $title) === 1;
        $isAllCaps = $hasLetters && $title === mb_strtoupper($title, 'UTF-8');

        if (str_ends_with($title, '.') && $wordCount >= 4 && ! $isAllCaps) {
            return false;
        }

        if (! $hasHeadingStyle && preg_match('/^\p{Ll}/u', $title) === 1) {
            return false;
        }

        return true;
    }

    private function qualifySubsectionCode(?string $sectionCode, string $letter): string
 {
     if ($sectionCode !== null && preg_match('/^BAB-([IVXLC]+)$/', $sectionCode, $matches) === 1) {
         $number = $this->romanToInt($matches[1]);

         return 'BAB'.($number > 0 ? $number : $matches[1]).'-'.$letter;
     }

     return $letter;
 }

 private function romanToInt(string $roman): int
 {
     $map = [
         'M' => 1000,
         'D' => 500,
         'C' => 100,
         'L' => 50,
         'X' => 10,
         'V' => 5,
         'I' => 1,
     ];

     $total = 0;
     $previous = 0;
     $roman = strtoupper($roman);

     for ($i = strlen($roman) - 1; $i >= 0; $i--) {
         $value = $map[$roman[$i]] ?? 0;

         if ($value < $previous) {
             $total -= $value;
         } else {
             $total += $value;
             $previous = $value;
         }
     }

     return $total;
 }

    /**
     * @return array<string, mixed>
     */
    private function extractParagraphFormat(DOMXPath $xpath, DOMElement $paragraph, ?DOMElement $pPr): array
    {
        $format = [];

        if ($pPr !== null) {
            $jcNode = $xpath->query('w:jc', $pPr)?->item(0);
            if ($jcNode instanceof DOMElement) {
                $format['alignment'] = $jcNode->getAttributeNS(self::W_NS, 'val');
            }

            $spacingNode = $xpath->query('w:spacing', $pPr)?->item(0);
            if ($spacingNode instanceof DOMElement) {
                $before = $this->intAttr($spacingNode, 'before');
                $after = $this->intAttr($spacingNode, 'after');
                $line = $this->intAttr($spacingNode, 'line');
                $lineRule = $spacingNode->getAttributeNS(self::W_NS, 'lineRule');

                if ($before !== null) {
                    $format['space_before_pt'] = round($before / 20, 2);
                }
                if ($after !== null) {
                    $format['space_after_pt'] = round($after / 20, 2);
                }
                if ($line !== null) {
                    $format['line_spacing'] = $lineRule === 'exact' || $lineRule === 'atLeast'
                        ? round($line / 20, 2)
                        : round($line / 240, 2);
                    $format['line_spacing_rule'] = $lineRule !== '' ? $lineRule : 'auto';
                }
            }

            $indNode = $xpath->query('w:ind', $pPr)?->item(0);
            if ($indNode instanceof DOMElement) {
                $left = $this->intAttr($indNode, 'left');
                $firstLine = $this->intAttr($indNode, 'firstLine');

                if ($left !== null) {
                    $format['indent_left_cm'] = $this->twipsToCm($left);
                }
                if ($firstLine !== null) {
                    $format['indent_first_line_cm'] = $this->twipsToCm($firstLine);
                }
            }
        }

        $firstRunProps = $xpath->query('w:r[w:t]/w:rPr', $paragraph)?->item(0)
            ?? $xpath->query('w:pPr/w:rPr', $paragraph)?->item(0);

        if ($firstRunProps instanceof DOMElement) {
            $format = array_merge($format, $this->extractRunProperties($xpath, $firstRunProps));
        }

        return $format;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractRunProperties(DOMXPath $xpath, DOMElement $rPr): array
    {
        $props = [];

        $rFonts = $xpath->query('w:rFonts', $rPr)?->item(0);
        if ($rFonts instanceof DOMElement) {
            $fontName = $rFonts->getAttributeNS(self::W_NS, 'ascii')
                ?: $rFonts->getAttributeNS(self::W_NS, 'hAnsi')
                ?: $rFonts->getAttributeNS(self::W_NS, 'cs');

            if ($fontName !== '') {
                $props['font_name'] = $fontName;
            }
        }

        $sz = $xpath->query('w:sz', $rPr)?->item(0);
        if ($sz instanceof DOMElement) {
            $halfPoints = $this->intAttr($sz, 'val');
            if ($halfPoints !== null) {
                $props['font_size_pt'] = round($halfPoints / 2, 1);
            }
        }

        $bold = $xpath->query('w:b', $rPr)?->item(0);
        if ($bold instanceof DOMElement) {
            $val = $bold->getAttributeNS(self::W_NS, 'val');
            $props['bold'] = ! in_array($val, ['0', 'false', 'none'], true);
        }

        $italic = $xpath->query('w:i', $rPr)?->item(0);
        if ($italic instanceof DOMElement) {
            $val = $italic->getAttributeNS(self::W_NS, 'val');
            $props['italic'] = ! in_array($val, ['0', 'false', 'none'], true);
        }

        $underline = $xpath->query('w:u', $rPr)?->item(0);
        if ($underline instanceof DOMElement) {
            $val = $underline->getAttributeNS(self::W_NS, 'val');
            $props['underline'] = $val !== 'none';
        }

        return $props;
    }

    private function collectTextFromNode(DOMXPath $xpath, ?DOMNode $node): string
    {
        if ($node === null) {
            return '';
        }

        $textNodes = $xpath->query('.//w:t | .//w:tab | .//w:br[not(@w:type="page")]', $node);

        if ($textNodes === false) {
            return '';
        }

        $buffer = '';

        foreach ($textNodes as $item) {
            if (! $item instanceof DOMElement) {
                continue;
            }

            $buffer .= match ($item->localName) {
                'tab' => ' ',
                'br' => "\n",
                default => $item->textContent,
            };
        }

        return $buffer;
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $block
     */
    private function pushBlock(array &$blocks, int &$blockOrder, array $block): void
    {
        $blockOrder++;
        $block['block_order'] = $blockOrder;
        $blocks[] = $block;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, int>
     */
    private function computeStats(array $blocks): array
    {
        $stats = ['total' => count($blocks)];

        foreach ($blocks as $block) {
            $type = (string) ($block['block_type'] ?? 'other');
            $stats[$type] = ($stats[$type] ?? 0) + 1;
        }

        return $stats;
    }

    private function intAttr(?DOMNode $node, string $localName): ?int
    {
        if (! $node instanceof DOMElement) {
            return null;
        }

        $value = $node->getAttributeNS(self::W_NS, $localName);

        return is_numeric($value) ? (int) $value : null;
    }

    private function twipsToCm(?int $twips): ?float
    {
        if ($twips === null) {
            return null;
        }

        return round($twips / self::TWIPS_PER_CM, 2);
    }

    
}