<?php

namespace App\Domain\Inspection;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use RuntimeException;
use ZipArchive;

class DocxFormatMetadataReader
{
    private const W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const R_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const A_NS = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const MAX_XML_BYTES = 25 * 1024 * 1024;

    private const MAX_STYLE_DEPTH = 20;

    private const TWIPS_PER_CM = 566.9291;

    /**
     * Membaca metadata format OOXML mendalam (section, pgNumType, titlePg,
     * header/footer field PAGE, pewarisan style & theme font, serta format paragraf)
     * tanpa mengubah file DOCX asli maupun DocxExtractor Phase 5.
     *
     * @return array{
     *     sections: list<array<string, mixed>>,
     *     header_footer_parts: array<string, array<string, mixed>>,
     *     paragraph_formats: array<int, array<string, mixed>>,
     *     doc_defaults: array{pPr: array<string, mixed>, rPr: array<string, mixed>},
     *     theme_fonts: array{major: ?string, minor: ?string},
     *     has_toc_sdt: bool
     * }
     */
    public function read(string $filePath): array
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new RuntimeException('File DOCX tidak ditemukan atau tidak dapat dibaca.');
        }

        $zip = new ZipArchive();
        $openResult = $zip->open($filePath, ZipArchive::RDONLY);

        if ($openResult !== true) {
            throw new RuntimeException('Arsip DOCX tidak dapat dibuka untuk membaca metadata format.');
        }

        try {
            $documentXml = $this->readZipEntry($zip, 'word/document.xml');

            if ($documentXml === null) {
                throw new RuntimeException('Komponen utama word/document.xml tidak ditemukan.');
            }

            $dom = $this->loadXmlSafely($documentXml, 'word/document.xml');
            $xpath = $this->createXPath($dom);

            $themeFonts = $this->parseThemeFonts($zip);
            $stylesData = $this->parseStyles($zip, $themeFonts);
            $relationships = $this->parseRelationships($zip);
            $headerFooterParts = $this->parseHeaderFooterParts($zip, $stylesData, $themeFonts);
            $hasTocSdt = $this->detectTocSdt($xpath);

            [$sections, $paragraphFormats] = $this->extractBodySectionsAndParagraphs(
                $xpath,
                $stylesData,
                $themeFonts,
                $relationships
            );

            return [
                'sections' => $sections,
                'header_footer_parts' => $headerFooterParts,
                'paragraph_formats' => $paragraphFormats,
                'doc_defaults' => $stylesData['doc_defaults'],
                'theme_fonts' => $themeFonts,
                'has_toc_sdt' => $hasTocSdt,
            ];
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
        $xpath->registerNamespace('a', self::A_NS);
        $xpath->registerNamespace('rel', self::REL_NS);

        return $xpath;
    }

    /**
     * @return array{major: ?string, minor: ?string}
     */
    private function parseThemeFonts(ZipArchive $zip): array
    {
        $xml = $this->readZipEntry($zip, 'word/theme/theme1.xml');

        if ($xml === null) {
            return ['major' => null, 'minor' => null];
        }

        try {
            $dom = $this->loadXmlSafely($xml, 'word/theme/theme1.xml');
        } catch (RuntimeException) {
            return ['major' => null, 'minor' => null];
        }

        $xpath = $this->createXPath($dom);
        $majorNode = $xpath->query('//a:fontScheme/a:majorFont/a:latin')?->item(0);
        $minorNode = $xpath->query('//a:fontScheme/a:minorFont/a:latin')?->item(0);

        $major = $majorNode instanceof DOMElement ? trim($majorNode->getAttribute('typeface')) : '';
        $minor = $minorNode instanceof DOMElement ? trim($minorNode->getAttribute('typeface')) : '';

        return [
            'major' => $major !== '' ? $major : null,
            'minor' => $minor !== '' ? $minor : null,
        ];
    }

    /**
     * @param  array{major: ?string, minor: ?string}  $themeFonts
     * @return array{
     *     doc_defaults: array{pPr: array<string, mixed>, rPr: array<string, mixed>},
     *     styles: array<string, array{
     *         id: string,
     *         type: string,
     *         name: string,
     *         based_on: ?string,
     *         pPr: array<string, mixed>,
     *         rPr: array<string, mixed>
     *     }>,
     *     default_paragraph_style_id: ?string,
     *     default_character_style_id: ?string
     * }
     */
    private function parseStyles(ZipArchive $zip, array $themeFonts): array
    {
        $empty = [
            'doc_defaults' => ['pPr' => [], 'rPr' => []],
            'styles' => [],
            'default_paragraph_style_id' => null,
            'default_character_style_id' => null,
        ];

        $xml = $this->readZipEntry($zip, 'word/styles.xml');

        if ($xml === null) {
            return $empty;
        }

        $dom = $this->loadXmlSafely($xml, 'word/styles.xml');
        $xpath = $this->createXPath($dom);

        $defaultPPrNode = $xpath->query('/w:styles/w:docDefaults/w:pPrDefault/w:pPr')?->item(0);
        $defaultRPrNode = $xpath->query('/w:styles/w:docDefaults/w:rPrDefault/w:rPr')?->item(0);

        $docDefaults = [
            'pPr' => $defaultPPrNode instanceof DOMElement ? $this->extractPPrProperties($xpath, $defaultPPrNode) : [],
            'rPr' => $defaultRPrNode instanceof DOMElement ? $this->extractRPrProperties($xpath, $defaultRPrNode, $themeFonts) : [],
        ];

        $styles = [];
        $defaultParagraphStyleId = null;
        $defaultCharacterStyleId = null;
        $styleNodes = $xpath->query('/w:styles/w:style');

        if ($styleNodes !== false) {
            foreach ($styleNodes as $styleNode) {
                if (! $styleNode instanceof DOMElement) {
                    continue;
                }

                $styleId = $styleNode->getAttributeNS(self::W_NS, 'styleId');

                if ($styleId === '') {
                    continue;
                }

                $type = strtolower($styleNode->getAttributeNS(self::W_NS, 'type'));
                $isDefault = in_array(strtolower($styleNode->getAttributeNS(self::W_NS, 'default')), ['1', 'true'], true);

                $nameNode = $xpath->query('w:name', $styleNode)?->item(0);
                $name = $nameNode instanceof DOMElement ? $nameNode->getAttributeNS(self::W_NS, 'val') : $styleId;

                $basedOnNode = $xpath->query('w:basedOn', $styleNode)?->item(0);
                $basedOn = $basedOnNode instanceof DOMElement ? $basedOnNode->getAttributeNS(self::W_NS, 'val') : '';

                $pPrNode = $xpath->query('w:pPr', $styleNode)?->item(0);
                $rPrNode = $xpath->query('w:rPr', $styleNode)?->item(0);

                $styles[$styleId] = [
                    'id' => $styleId,
                    'type' => $type,
                    'name' => $name !== '' ? $name : $styleId,
                    'based_on' => $basedOn !== '' ? $basedOn : null,
                    'pPr' => $pPrNode instanceof DOMElement ? $this->extractPPrProperties($xpath, $pPrNode) : [],
                    'rPr' => $rPrNode instanceof DOMElement ? $this->extractRPrProperties($xpath, $rPrNode, $themeFonts) : [],
                ];

                if ($isDefault && $type === 'paragraph' && $defaultParagraphStyleId === null) {
                    $defaultParagraphStyleId = $styleId;
                }

                if ($isDefault && $type === 'character' && $defaultCharacterStyleId === null) {
                    $defaultCharacterStyleId = $styleId;
                }
            }
        }

        return [
            'doc_defaults' => $docDefaults,
            'styles' => $styles,
            'default_paragraph_style_id' => $defaultParagraphStyleId,
            'default_character_style_id' => $defaultCharacterStyleId,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function parseRelationships(ZipArchive $zip): array
    {
        $xml = $this->readZipEntry($zip, 'word/_rels/document.xml.rels');

        if ($xml === null) {
            return [];
        }

        try {
            $dom = $this->loadXmlSafely($xml, 'word/_rels/document.xml.rels');
        } catch (RuntimeException) {
            return [];
        }

        $xpath = $this->createXPath($dom);
        $nodes = $xpath->query('//rel:Relationship');
        $map = [];

        if ($nodes === false) {
            return [];
        }

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $id = trim($node->getAttribute('Id'));
            $target = trim(str_replace('\\', '/', $node->getAttribute('Target')));
            $mode = strtolower(trim($node->getAttribute('TargetMode')));

            if ($id === '' || $target === '' || $mode === 'external') {
                continue;
            }

            $normalized = ltrim($target, '/');

            if (str_contains($normalized, '..')) {
                continue;
            }

            if (! str_starts_with($normalized, 'word/')) {
                $normalized = 'word/'.$normalized;
            }

            $map[$id] = $normalized;
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $stylesData
     * @param  array{major: ?string, minor: ?string}  $themeFonts
     * @return array<string, array<string, mixed>>
     */
    private function parseHeaderFooterParts(ZipArchive $zip, array $stylesData, array $themeFonts): array
    {
        $parts = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) ($zip->getNameIndex($i) ?: '');

            if (preg_match('#^word/(header|footer)\d*\.xml$#i', $name, $match) !== 1) {
                continue;
            }

            $xml = $this->readZipEntry($zip, $name);

            if ($xml === null) {
                continue;
            }

            $dom = $this->loadXmlSafely($xml, $name);
            $xpath = $this->createXPath($dom);

            $kind = strtolower($match[1]);
            $hasPageField = false;
            $hasNumPagesField = false;
            $pageFieldAlignments = [];
            $paragraphAlignments = [];
            $texts = [];

            $paragraphs = $xpath->query('.//w:p');

            if ($paragraphs !== false) {
                foreach ($paragraphs as $paragraph) {
                    if (! $paragraph instanceof DOMElement) {
                        continue;
                    }

                    $pPrNode = $xpath->query('w:pPr', $paragraph)?->item(0);
                    $styleId = $this->resolveParagraphStyleId($xpath, $pPrNode, $stylesData);
                    $stylePPr = $this->resolveStyleChain($stylesData['styles'], $styleId, 'paragraph', 'pPr');
                    $directPPr = $pPrNode instanceof DOMElement ? $this->extractPPrProperties($xpath, $pPrNode) : [];
                    $effectivePPr = array_merge($stylesData['doc_defaults']['pPr'], $stylePPr, $directPPr);
                    $alignment = (string) ($effectivePPr['alignment'] ?? 'left');

                    $instructions = $this->collectFieldInstructions($xpath, $paragraph);
                    $pHasPage = false;

                    foreach ($instructions as $instr) {
                        if (preg_match('/\bNUMPAGES\b/i', $instr) === 1) {
                            $hasNumPagesField = true;
                        }

                        if (preg_match('/\bPAGE\b/i', $instr) === 1) {
                            $hasPageField = true;
                            $pHasPage = true;
                        }
                    }

                    if ($pHasPage) {
                        $pageFieldAlignments[] = $alignment;
                    }

                    $text = $this->normalizeText($this->collectTextFromNode($xpath, $paragraph));

                    if ($text !== '' || $pHasPage) {
                        $paragraphAlignments[] = $alignment;
                    }

                    if ($text !== '') {
                        $texts[] = $text;
                    }
                }
            }

            $parts[$name] = [
                'part' => $name,
                'kind' => $kind,
                'text' => trim(implode("\n", $texts)),
                'has_page_field' => $hasPageField,
                'has_numpages_field' => $hasNumPagesField,
                'page_field_alignments' => array_values(array_unique($pageFieldAlignments)),
                'paragraph_alignments' => array_values(array_unique($paragraphAlignments)),
            ];
        }

        ksort($parts);

        return $parts;
    }

    private function detectTocSdt(DOMXPath $xpath): bool
    {
        $galleryNodes = $xpath->query('//w:sdt/w:sdtPr/w:docPartObj/w:docPartGallery');

        if ($galleryNodes !== false) {
            foreach ($galleryNodes as $node) {
                if (
                    $node instanceof DOMElement
                    && stripos($node->getAttributeNS(self::W_NS, 'val'), 'Table of Contents') !== false
                ) {
                    return true;
                }
            }
        }

        $paragraphs = $xpath->query('//w:sdt//w:p');

        if ($paragraphs !== false) {
            foreach ($paragraphs as $paragraph) {
                if (! $paragraph instanceof DOMElement) {
                    continue;
                }

                foreach ($this->collectFieldInstructions($xpath, $paragraph) as $instr) {
                    if (preg_match('/^\s*TOC\b/i', $instr) === 1) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $stylesData
     * @param  array{major: ?string, minor: ?string}  $themeFonts
     * @param  array<string, string>  $relationships
     * @return array{0: list<array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function extractBodySectionsAndParagraphs(
        DOMXPath $xpath,
        array $stylesData,
        array $themeFonts,
        array $relationships
    ): array {
        $body = $xpath->query('/w:document/w:body')?->item(0);

        if (! $body instanceof DOMElement) {
            return [[], []];
        }

        $sections = [];
        $paragraphFormats = [];
        $sectionIndex = 1;
        $sectionStartP = 1;
        $nonEmptyPIndex = 0;

        foreach ($body->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->namespaceURI !== self::W_NS) {
                continue;
            }

            if ($child->localName === 'p') {
                $pPrNode = $xpath->query('w:pPr', $child)?->item(0);
                $text = $this->normalizeText($this->collectTextFromNode($xpath, $child));

                if ($text !== '') {
                    $nonEmptyPIndex++;
                    $paragraphFormats[$nonEmptyPIndex] = $this->buildParagraphFormat(
                        $xpath,
                        $child,
                        $pPrNode instanceof DOMElement ? $pPrNode : null,
                        $text,
                        $nonEmptyPIndex,
                        $sectionIndex,
                        $stylesData,
                        $themeFonts
                    );
                }

                if ($pPrNode instanceof DOMElement) {
                    $inlineSectPr = $xpath->query('w:sectPr', $pPrNode)?->item(0);

                    if ($inlineSectPr instanceof DOMElement) {
                        $sections[] = $this->parseSectionProperties(
                            $xpath,
                            $inlineSectPr,
                            $sectionIndex,
                            $sectionStartP,
                            $nonEmptyPIndex,
                            $relationships
                        );
                        $sectionIndex++;
                        $sectionStartP = $nonEmptyPIndex + 1;
                    }
                }
            } elseif ($child->localName === 'sectPr') {
                $sections[] = $this->parseSectionProperties(
                    $xpath,
                    $child,
                    $sectionIndex,
                    $sectionStartP,
                    $nonEmptyPIndex,
                    $relationships
                );
            }
        }

        return [$sections, $paragraphFormats];
    }

    /**
     * @param  array<string, string>  $relationships
     * @return array<string, mixed>
     */
    private function parseSectionProperties(
        DOMXPath $xpath,
        DOMElement $sectPr,
        int $sectionIndex,
        int $startNonEmptyP,
        int $endNonEmptyP,
        array $relationships
    ): array {
        $pgSz = $xpath->query('w:pgSz', $sectPr)?->item(0);
        $pgMar = $xpath->query('w:pgMar', $sectPr)?->item(0);
        $pgNumType = $xpath->query('w:pgNumType', $sectPr)?->item(0);
        $titlePg = $xpath->query('w:titlePg', $sectPr)?->item(0);

        $widthTwips = $this->intAttr($pgSz, 'w');
        $heightTwips = $this->intAttr($pgSz, 'h');
        $orient = $pgSz instanceof DOMElement ? strtolower($pgSz->getAttributeNS(self::W_NS, 'orient')) : '';

        if ($orient === '') {
            $orient = ($widthTwips !== null && $heightTwips !== null && $widthTwips > $heightTwips)
                ? 'landscape'
                : 'portrait';
        }

        $hasTitlePg = false;

        if ($titlePg instanceof DOMElement) {
            $val = strtolower($titlePg->getAttributeNS(self::W_NS, 'val'));
            $hasTitlePg = ! in_array($val, ['0', 'false', 'none'], true);
        }

        $headers = [];
        $headerRefs = $xpath->query('w:headerReference', $sectPr);

        if ($headerRefs !== false) {
            foreach ($headerRefs as $ref) {
                if (! $ref instanceof DOMElement) {
                    continue;
                }

                $type = strtolower($ref->getAttributeNS(self::W_NS, 'type')) ?: 'default';
                $rId = $ref->getAttributeNS(self::R_NS, 'id');

                if ($rId !== '' && isset($relationships[$rId])) {
                    $headers[$type] = $relationships[$rId];
                }
            }
        }

        $footers = [];
        $footerRefs = $xpath->query('w:footerReference', $sectPr);

        if ($footerRefs !== false) {
            foreach ($footerRefs as $ref) {
                if (! $ref instanceof DOMElement) {
                    continue;
                }

                $type = strtolower($ref->getAttributeNS(self::W_NS, 'type')) ?: 'default';
                $rId = $ref->getAttributeNS(self::R_NS, 'id');

                if ($rId !== '' && isset($relationships[$rId])) {
                    $footers[$type] = $relationships[$rId];
                }
            }
        }

        return [
            'section_index' => $sectionIndex,
            'start_non_empty_p_index' => $endNonEmptyP >= $startNonEmptyP ? $startNonEmptyP : null,
            'end_non_empty_p_index' => $endNonEmptyP >= $startNonEmptyP ? $endNonEmptyP : null,
            'page_width_cm' => $this->twipsToCm($widthTwips),
            'page_height_cm' => $this->twipsToCm($heightTwips),
            'orientation' => $orient,
            'margin_top_cm' => $this->twipsToCm($this->intAttr($pgMar, 'top')),
            'margin_right_cm' => $this->twipsToCm($this->intAttr($pgMar, 'right')),
            'margin_bottom_cm' => $this->twipsToCm($this->intAttr($pgMar, 'bottom')),
            'margin_left_cm' => $this->twipsToCm($this->intAttr($pgMar, 'left')),
            'pg_num_fmt' => $pgNumType instanceof DOMElement
                ? ($pgNumType->getAttributeNS(self::W_NS, 'fmt') ?: null)
                : null,
            'pg_num_start' => $this->intAttr($pgNumType, 'start'),
            'has_title_pg' => $hasTitlePg,
            'headers' => $headers,
            'footers' => $footers,
        ];
    }

    /**
     * @param  array<string, mixed>  $stylesData
     * @param  array{major: ?string, minor: ?string}  $themeFonts
     * @return array<string, mixed>
     */
    private function buildParagraphFormat(
        DOMXPath $xpath,
        DOMElement $paragraph,
        ?DOMElement $pPrNode,
        string $text,
        int $nonEmptyPIndex,
        int $sectionIndex,
        array $stylesData,
        array $themeFonts
    ): array {
        $styleId = $this->resolveParagraphStyleId($xpath, $pPrNode, $stylesData);
        $styleName = $styleId !== null ? ($stylesData['styles'][$styleId]['name'] ?? $styleId) : null;

        $stylePPr = $this->resolveStyleChain($stylesData['styles'], $styleId, 'paragraph', 'pPr');
        $directPPr = $pPrNode instanceof DOMElement ? $this->extractPPrProperties($xpath, $pPrNode) : [];
        $effectivePPr = array_merge($stylesData['doc_defaults']['pPr'], $stylePPr, $directPPr);

        $styleRPr = $this->resolveStyleChain($stylesData['styles'], $styleId, 'paragraph', 'rPr');
        $pMarkRPrNode = $pPrNode instanceof DOMElement ? $xpath->query('w:rPr', $pPrNode)?->item(0) : null;
        $pMarkRPr = $pMarkRPrNode instanceof DOMElement
            ? $this->extractRPrProperties($xpath, $pMarkRPrNode, $themeFonts)
            : [];
        $baseRPr = array_merge($stylesData['doc_defaults']['rPr'], $styleRPr, $pMarkRPr);

        $runs = $xpath->query('.//w:r[not(ancestor::w:txbxContent)]', $paragraph);
        $fontNamesSeen = [];
        $fontSizesSeen = [];
        $resolvedRuns = [];
        $nonEmptyRunCount = 0;
        $boldRunCount = 0;

        if ($runs !== false) {
            foreach ($runs as $run) {
                if (! $run instanceof DOMElement) {
                    continue;
                }

                $runText = $this->collectDirectRunText($xpath, $run);

                if (trim($runText) === '') {
                    continue;
                }

                $nonEmptyRunCount++;
                $rPrNode = $xpath->query('w:rPr', $run)?->item(0);
                $charStyleRPr = [];
                $directRPr = [];

                if ($rPrNode instanceof DOMElement) {
                    $rStyleNode = $xpath->query('w:rStyle', $rPrNode)?->item(0);

                    if ($rStyleNode instanceof DOMElement) {
                        $rStyleId = $rStyleNode->getAttributeNS(self::W_NS, 'val');
                        $charStyleRPr = $this->resolveStyleChain($stylesData['styles'], $rStyleId, 'character', 'rPr');
                    }

                    $directRPr = $this->extractRPrProperties($xpath, $rPrNode, $themeFonts);
                }

                $effectiveRun = array_merge($stylesData['doc_defaults']['rPr'], $styleRPr, $charStyleRPr, $directRPr);
                $resolvedRuns[] = $effectiveRun;

                if (isset($effectiveRun['font_name']) && $effectiveRun['font_name'] !== '') {
                    $fontNamesSeen[] = (string) $effectiveRun['font_name'];
                }

                if (isset($effectiveRun['font_size_pt'])) {
                    $fontSizesSeen[] = (float) $effectiveRun['font_size_pt'];
                }

                if (($effectiveRun['bold'] ?? false) === true) {
                    $boldRunCount++;
                }
            }
        }

        $primaryRun = $resolvedRuns[0] ?? $baseRPr;
        $fontNamesSeen = array_values(array_unique($fontNamesSeen));
        $fontSizesSeen = array_values(array_unique($fontSizesSeen));

        $instructions = $this->collectFieldInstructions($xpath, $paragraph);
        $isTocField = false;

        foreach ($instructions as $instr) {
            if (preg_match('/^\s*TOC\b/i', $instr) === 1) {
                $isTocField = true;
                break;
            }
        }

        $hasDrawing = ($xpath->query('.//w:drawing | .//w:pict', $paragraph)?->length ?? 0) > 0;
        $isAllCaps = preg_match('/\p{L}/u', $text) === 1 && mb_strtoupper($text, 'UTF-8') === $text;

        return [
            'non_empty_p_index' => $nonEmptyPIndex,
            'section_index' => $sectionIndex,
            'text' => $text,
            'style_id' => $styleId,
            'style_name' => $styleName,
            'font_name' => $primaryRun['font_name'] ?? null,
            'font_names_seen' => $fontNamesSeen !== [] ? $fontNamesSeen : (isset($primaryRun['font_name']) ? [(string) $primaryRun['font_name']] : []),
            'font_size_pt' => isset($primaryRun['font_size_pt']) ? (float) $primaryRun['font_size_pt'] : null,
            'font_sizes_seen' => $fontSizesSeen !== [] ? $fontSizesSeen : (isset($primaryRun['font_size_pt']) ? [(float) $primaryRun['font_size_pt']] : []),
            'bold' => (bool) ($primaryRun['bold'] ?? false),
            'all_runs_bold' => $nonEmptyRunCount > 0 ? ($boldRunCount === $nonEmptyRunCount) : (bool) ($baseRPr['bold'] ?? false),
            'any_run_bold' => $boldRunCount > 0 || (bool) ($baseRPr['bold'] ?? false),
            'italic' => (bool) ($primaryRun['italic'] ?? false),
            'underline' => (bool) ($primaryRun['underline'] ?? false),
            'alignment' => $effectivePPr['alignment'] ?? null,
            'line_spacing' => $effectivePPr['line_spacing'] ?? null,
            'line_spacing_rule' => $effectivePPr['line_spacing_rule'] ?? null,
            'space_before_pt' => $effectivePPr['space_before_pt'] ?? null,
            'space_after_pt' => $effectivePPr['space_after_pt'] ?? null,
            'indent_left_cm' => $effectivePPr['indent_left_cm'] ?? null,
            'indent_first_line_cm' => $effectivePPr['indent_first_line_cm'] ?? null,
            'indent_first_line_twips' => $effectivePPr['indent_first_line_twips'] ?? null,
            'indent_first_line_chars' => $effectivePPr['indent_first_line_chars'] ?? null,
            'indent_hanging_cm' => $effectivePPr['indent_hanging_cm'] ?? null,
            'is_all_caps' => $isAllCaps,
            'has_drawing' => $hasDrawing,
            'is_toc_field' => $isTocField,
            'runs_count' => $nonEmptyRunCount,
        ];
    }

    /**
     * @param  array<string, mixed>  $stylesData
     */
    private function resolveParagraphStyleId(DOMXPath $xpath, ?DOMNode $pPrNode, array $stylesData): ?string
    {
        if ($pPrNode instanceof DOMElement) {
            $pStyleNode = $xpath->query('w:pStyle', $pPrNode)?->item(0);

            if ($pStyleNode instanceof DOMElement) {
                $styleId = $pStyleNode->getAttributeNS(self::W_NS, 'val');

                if ($styleId !== '') {
                    return $styleId;
                }
            }
        }

        return $stylesData['default_paragraph_style_id'] ?? null;
    }

    /**
     * @param  array<string, array{id: string, type: string, name: string, based_on: ?string, pPr: array<string, mixed>, rPr: array<string, mixed>}>  $styles
     * @return array<string, mixed>
     */
    private function resolveStyleChain(array $styles, ?string $styleId, string $expectedType, string $bag): array
    {
        if ($styleId === null || ! isset($styles[$styleId])) {
            return [];
        }

        $chain = [];
        $visited = [];
        $currentId = $styleId;

        while (
            $currentId !== null
            && isset($styles[$currentId])
            && ! isset($visited[$currentId])
            && count($chain) < self::MAX_STYLE_DEPTH
        ) {
            $visited[$currentId] = true;
            $style = $styles[$currentId];

            if ($style['type'] === $expectedType || $style['type'] === '') {
                $chain[] = $style[$bag];
            }

            $currentId = $style['based_on'];
        }

        $resolved = [];

        foreach (array_reverse($chain) as $props) {
            $resolved = array_merge($resolved, $props);
        }

        return $resolved;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractPPrProperties(DOMXPath $xpath, DOMElement $pPr): array
    {
        $props = [];

        $jcNode = $xpath->query('w:jc', $pPr)?->item(0);

        if ($jcNode instanceof DOMElement) {
            $val = strtolower($jcNode->getAttributeNS(self::W_NS, 'val'));

            if ($val !== '') {
                $props['alignment'] = $val;
            }
        }

        $spacingNode = $xpath->query('w:spacing', $pPr)?->item(0);

        if ($spacingNode instanceof DOMElement) {
            $before = $this->intAttr($spacingNode, 'before');
            $after = $this->intAttr($spacingNode, 'after');
            $line = $this->intAttr($spacingNode, 'line');
            $lineRule = strtolower($spacingNode->getAttributeNS(self::W_NS, 'lineRule'));

            if ($before !== null) {
                $props['space_before_pt'] = round($before / 20, 2);
            }

            if ($after !== null) {
                $props['space_after_pt'] = round($after / 20, 2);
            }

            if ($line !== null) {
                $rule = $lineRule !== '' ? $lineRule : 'auto';
                $props['line_spacing'] = in_array($rule, ['exact', 'atleast'], true)
                    ? round($line / 20, 2)
                    : round($line / 240, 2);
                $props['line_spacing_rule'] = $rule;
            }
        }

        $indNode = $xpath->query('w:ind', $pPr)?->item(0);

        if ($indNode instanceof DOMElement) {
            $left = $this->intAttr($indNode, 'left') ?? $this->intAttr($indNode, 'start');
            $firstLine = $this->intAttr($indNode, 'firstLine');
            $firstLineChars = $this->intAttr($indNode, 'firstLineChars');
            $hanging = $this->intAttr($indNode, 'hanging');

            if ($left !== null) {
                $props['indent_left_cm'] = $this->twipsToCm($left);
            }

            if ($firstLine !== null) {
                $props['indent_first_line_twips'] = $firstLine;
                $props['indent_first_line_cm'] = $this->twipsToCm($firstLine);
            }

            if ($firstLineChars !== null) {
                $props['indent_first_line_chars'] = round($firstLineChars / 100, 2);
            }

            if ($hanging !== null) {
                $props['indent_hanging_cm'] = $this->twipsToCm($hanging);
            }
        }

        return $props;
    }

    /**
     * @param  array{major: ?string, minor: ?string}  $themeFonts
     * @return array<string, mixed>
     */
    private function extractRPrProperties(DOMXPath $xpath, DOMElement $rPr, array $themeFonts): array
    {
        $props = [];

        $rFonts = $xpath->query('w:rFonts', $rPr)?->item(0);

        if ($rFonts instanceof DOMElement) {
            $fontName = $rFonts->getAttributeNS(self::W_NS, 'ascii')
                ?: $rFonts->getAttributeNS(self::W_NS, 'hAnsi')
                ?: $rFonts->getAttributeNS(self::W_NS, 'cs');

            if ($fontName === '') {
                $themeAttr = $rFonts->getAttributeNS(self::W_NS, 'asciiTheme')
                    ?: $rFonts->getAttributeNS(self::W_NS, 'hAnsiTheme');

                if ($themeAttr !== '') {
                    $fontName = str_starts_with(strtolower($themeAttr), 'major')
                        ? (string) ($themeFonts['major'] ?? '')
                        : (string) ($themeFonts['minor'] ?? '');
                }
            }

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
            $val = strtolower($bold->getAttributeNS(self::W_NS, 'val'));
            $props['bold'] = ! in_array($val, ['0', 'false', 'none'], true);
        }

        $italic = $xpath->query('w:i', $rPr)?->item(0);

        if ($italic instanceof DOMElement) {
            $val = strtolower($italic->getAttributeNS(self::W_NS, 'val'));
            $props['italic'] = ! in_array($val, ['0', 'false', 'none'], true);
        }

        $underline = $xpath->query('w:u', $rPr)?->item(0);

        if ($underline instanceof DOMElement) {
            $val = strtolower($underline->getAttributeNS(self::W_NS, 'val'));
            $props['underline'] = $val !== 'none';
        }

        return $props;
    }

    /**
     * @return list<string>
     */
    private function collectFieldInstructions(DOMXPath $xpath, DOMElement $paragraph): array
    {
        $instructions = [];

        $simpleFields = $xpath->query('.//w:fldSimple', $paragraph);

        if ($simpleFields !== false) {
            foreach ($simpleFields as $field) {
                if ($field instanceof DOMElement) {
                    $instr = trim($field->getAttributeNS(self::W_NS, 'instr'));

                    if ($instr !== '') {
                        $instructions[] = $instr;
                    }
                }
            }
        }

        $nodes = $xpath->query('.//w:fldChar | .//w:instrText', $paragraph);

        if ($nodes === false) {
            return $instructions;
        }

        $depth = 0;
        $inInstruction = false;
        $buffer = '';

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            if ($node->localName === 'fldChar') {
                $type = strtolower($node->getAttributeNS(self::W_NS, 'fldCharType'));

                if ($type === 'begin') {
                    $depth++;
                    $inInstruction = true;
                    $buffer = '';
                } elseif ($type === 'separate' || $type === 'end') {
                    $trimmed = trim($buffer);

                    if ($trimmed !== '') {
                        $instructions[] = $trimmed;
                    }

                    $buffer = '';
                    $inInstruction = false;

                    if ($type === 'end' && $depth > 0) {
                        $depth--;
                    }
                }
            } elseif ($node->localName === 'instrText' && ($inInstruction || $depth === 0)) {
                $buffer .= $node->textContent;
            }
        }

        $trailing = trim($buffer);

        if ($trailing !== '') {
            $instructions[] = $trailing;
        }

        return $instructions;
    }

    private function collectDirectRunText(DOMXPath $xpath, DOMElement $run): string
    {
        $nodes = $xpath->query('w:t | w:tab | w:br[not(@w:type="page")]', $run);

        if ($nodes === false) {
            return '';
        }

        $buffer = '';

        foreach ($nodes as $item) {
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