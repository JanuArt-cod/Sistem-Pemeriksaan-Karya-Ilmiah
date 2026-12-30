<?php

namespace Tests\Feature;

use App\Domain\Documents\DocumentBlockPersister;
use App\Domain\Documents\DocxExtractor;
use App\Enums\DocumentBlockType;
use App\Enums\JuknisVersionStatus;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Models\DocumentBlock;
use App\Models\JuknisVersion;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class DocxExtractionTest extends TestCase
{
    use RefreshDatabase;

    public function test_extractor_reads_structure_text_and_format_metadata(): void
    {
        $tempPath = $this->createSampleDocxFile();

        try {
            $extractor = new DocxExtractor();
            $result = $extractor->extract($tempPath);

            $this->assertNotEmpty($result->documentMetadata['sections']);
            $firstSection = $result->documentMetadata['sections'][0];
            $this->assertEqualsWithDelta(4.0, $firstSection['margin_left_cm'], 0.15);
            $this->assertEqualsWithDelta(3.0, $firstSection['margin_right_cm'], 0.15);

            $this->assertGreaterThanOrEqual(1, $result->stats['header'] ?? 0);
            $this->assertGreaterThanOrEqual(1, $result->stats['footer'] ?? 0);
            $this->assertGreaterThanOrEqual(2, $result->stats['heading'] ?? 0);
            $this->assertGreaterThanOrEqual(2, $result->stats['paragraph'] ?? 0);
            $this->assertGreaterThanOrEqual(1, $result->stats['table'] ?? 0);
            $this->assertGreaterThanOrEqual(1, $result->stats['page_break'] ?? 0);

            $babHeading = collect($result->blocks)->first(
                fn (array $b): bool => $b['block_type'] === DocumentBlockType::Heading->value
                    && $b['section_code'] === 'BAB-I'
                    && $b['subsection_code'] === null
            );
            $this->assertNotNull($babHeading);
            $this->assertStringContainsString('PENDAHULUAN', $babHeading['text_content']);

            $subHeading = collect($result->blocks)->first(
                fn (array $b): bool => $b['block_type'] === DocumentBlockType::Heading->value
                    && $b['subsection_code'] === 'BAB1-A'
            );
            $this->assertNotNull($subHeading);

            $firstParagraph = collect($result->blocks)->first(
                fn (array $b): bool => $b['block_type'] === DocumentBlockType::Paragraph->value
                    && $b['subsection_code'] === 'BAB1-A'
                    && $b['paragraph_code'] === 'P001'
            );
            $this->assertNotNull($firstParagraph);
            $this->assertSame('Times New Roman', $firstParagraph['format_metadata']['font_name'] ?? null);
            $this->assertSame(12.0, (float) ($firstParagraph['format_metadata']['font_size_pt'] ?? 0));
            $this->assertTrue((bool) ($firstParagraph['format_metadata']['bold'] ?? false));
            $this->assertNull($firstParagraph['page_number']);

            $tableBlock = collect($result->blocks)->first(
                fn (array $b): bool => $b['block_type'] === DocumentBlockType::Table->value
            );
            $this->assertNotNull($tableBlock);
            $this->assertSame(2, $tableBlock['format_metadata']['row_count'] ?? null);
            $this->assertSame(2, $tableBlock['format_metadata']['column_count'] ?? null);
            $this->assertStringContainsString('Kegiatan', $tableBlock['text_content']);
        } finally {
            @unlink($tempPath);
        }
    }

    public function test_persister_stores_blocks_idempotently_without_modifying_source_docx(): void
    {
        Storage::fake('private');

        $user = User::factory()->create();

        $juknis = JuknisVersion::query()->create([
            'version_number' => '2026.1',
            'title' => 'Pedoman PKL Uji',
            'source_filename' => 'pedoman.pdf',
            'storage_disk' => 'private',
            'document_path' => 'juknis/pedoman.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'sha256' => str_repeat('a', 64),
            'status' => JuknisVersionStatus::Active,
            'uploaded_by' => $user->id,
            'activated_at' => now(),
        ]);

        $submission = Submission::query()->create([
            'reference_number' => 'PKL-2026-EXTRACTT',
            'access_token_hash' => hash('sha256', 'sample-private-token-for-extraction-test'),
            'juknis_version_id' => $juknis->id,
            'student_name' => 'Budi Santoso',
            'class_name' => 'XII TKJ 1',
            'nis' => '123456',
            'internship_place' => 'PT Contoh Nusantara',
            'whatsapp' => '081234567890',
            'status' => SubmissionStatus::Active,
        ]);

        $tempPath = $this->createSampleDocxFile();

        try {
            $rawBytes = file_get_contents($tempPath);
            $originalSha = hash('sha256', $rawBytes);
            $storagePath = 'submissions/1/v1-sample.docx';
            Storage::disk('private')->put($storagePath, $rawBytes);

            $reportVersion = ReportVersion::query()->create([
                'submission_id' => $submission->id,
                'version_number' => 1,
                'source_filename' => 'laporan-pkl.docx',
                'storage_disk' => 'private',
                'docx_path' => $storagePath,
                'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'file_size_bytes' => strlen($rawBytes),
                'sha256' => $originalSha,
                'processing_status' => ReportProcessingStatus::Uploaded,
                'uploaded_at' => now(),
            ]);

            $persister = new DocumentBlockPersister();
            $firstRun = $persister->extractAndPersist($reportVersion);
            $firstCount = DocumentBlock::query()->where('report_version_id', $reportVersion->id)->count();

            $this->assertSame($firstRun->stats['total'], $firstCount);
            $this->assertGreaterThan(0, $firstCount);

            // Ekstraksi ulang harus idempoten (tidak menggandakan baris).
            $persister->extractAndPersist($reportVersion);
            $secondCount = DocumentBlock::query()->where('report_version_id', $reportVersion->id)->count();
            $this->assertSame($firstCount, $secondCount);

            // File DOCX asli tidak boleh berubah.
            $afterSha = hash('sha256', Storage::disk('private')->get($storagePath));
            $this->assertSame($originalSha, $afterSha);
        } finally {
            @unlink($tempPath);
        }
    }

    public function test_extractor_handles_drawing_alt_text_spacing_indent_and_heading_style(): void
    {
        $stylesXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:style w:type="paragraph" w:styleId="Heading1">
    <w:name w:val="heading 1"/>
    <w:pPr>
      <w:outlineLvl w:val="0"/>
    </w:pPr>
  </w:style>
</w:styles>
XML;

        $documentXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document
  xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
  xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"
  xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing">
  <w:body>
    <w:p>
      <w:pPr>
        <w:pStyle w:val="Heading1"/>
      </w:pPr>
      <w:r>
        <w:t>Ringkasan Eksekutif</w:t>
      </w:r>
    </w:p>
    <w:p>
      <w:pPr>
        <w:jc w:val="both"/>
        <w:spacing w:before="120" w:after="160" w:line="360" w:lineRule="auto"/>
        <w:ind w:left="567" w:firstLine="709"/>
      </w:pPr>
      <w:r>
        <w:t>Paragraf ini menguji jarak spasi dan indentasi awal baris.</w:t>
      </w:r>
    </w:p>
    <w:p>
      <w:r>
        <w:drawing>
          <wp:inline>
            <wp:docPr id="1" name="Gambar 1" descr="Diagram alur kerja PKL"/>
          </wp:inline>
        </w:drawing>
      </w:r>
    </w:p>
  </w:body>
</w:document>
XML;

        $docxPath = $this->createSyntheticDocx([
            'word/styles.xml' => $stylesXml,
            'word/document.xml' => $documentXml,
        ]);

        try {
            $result = (new DocxExtractor())->extract($docxPath);

            $heading = collect($result->blocks)->firstWhere('block_type', DocumentBlockType::Heading->value);
            $this->assertNotNull($heading);
            $this->assertSame('Ringkasan Eksekutif', $heading['text_content']);
            $this->assertSame('heading 1', $heading['style_name']);
            $this->assertSame(1, $heading['format_metadata']['heading_level'] ?? null);

            $paragraph = collect($result->blocks)->firstWhere('block_type', DocumentBlockType::Paragraph->value);
            $this->assertNotNull($paragraph);
            $this->assertSame('both', $paragraph['format_metadata']['alignment'] ?? null);
            $this->assertSame(6.0, (float) ($paragraph['format_metadata']['space_before_pt'] ?? 0));
            $this->assertSame(8.0, (float) ($paragraph['format_metadata']['space_after_pt'] ?? 0));
            $this->assertSame(1.5, (float) ($paragraph['format_metadata']['line_spacing'] ?? 0));
            $this->assertSame('auto', $paragraph['format_metadata']['line_spacing_rule'] ?? null);
            $this->assertEqualsWithDelta(1.0, (float) ($paragraph['format_metadata']['indent_left_cm'] ?? 0), 0.05);
            $this->assertEqualsWithDelta(1.25, (float) ($paragraph['format_metadata']['indent_first_line_cm'] ?? 0), 0.05);

            $image = collect($result->blocks)->firstWhere('block_type', DocumentBlockType::Image->value);
            $this->assertNotNull($image);
            $this->assertSame('Diagram alur kerja PKL', $image['text_content']);
            $this->assertTrue((bool) ($image['format_metadata']['has_alt_text'] ?? false));
        } finally {
            @unlink($docxPath);
        }
    }

    public function test_extractor_extracts_phpword_image_block(): void
    {
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=',
            true
        );
        $imagePath = tempnam(sys_get_temp_dir(), 'pkl_img_').'.png';
        file_put_contents($imagePath, $pngBytes);

        $docxPath = null;

        try {
            $phpWord = new PhpWord();
            $section = $phpWord->addSection();
            $section->addText('Gambar Dokumentasi');
            $section->addImage($imagePath, ['width' => 60, 'height' => 60]);

            $base = tempnam(sys_get_temp_dir(), 'pkl_docx_img_');
            $docxPath = $base.'.docx';
            @unlink($base);

            IOFactory::createWriter($phpWord, 'Word2007')->save($docxPath);

            $result = (new DocxExtractor())->extract($docxPath);
            $this->assertGreaterThanOrEqual(1, $result->stats['image'] ?? 0);
        } finally {
            @unlink($imagePath);
            if ($docxPath !== null) {
                @unlink($docxPath);
            }
        }
    }

    public function test_extractor_rejects_malformed_and_missing_docx_safely(): void
    {
        $extractor = new DocxExtractor();
        $tempFiles = [];

        try {
            // 1. File tidak ada
            $this->assertThrowsRuntimeException(
                fn () => $extractor->extract(sys_get_temp_dir().DIRECTORY_SEPARATOR.'tidak-ada-'.uniqid().'.docx')
            );

            // 2. File teks biasa ber-ekstensi .docx
            $plainText = tempnam(sys_get_temp_dir(), 'pkl_bad_').'.docx';
            file_put_contents($plainText, 'bukan arsip zip');
            $tempFiles[] = $plainText;
            $this->assertThrowsRuntimeException(fn () => $extractor->extract($plainText));

            // 3. Arsip ZIP tanpa word/document.xml
            $noMainXml = $this->createSyntheticDocx(['word/empty.txt' => 'kosong']);
            $tempFiles[] = $noMainXml;
            $this->assertThrowsRuntimeException(fn () => $extractor->extract($noMainXml));

            // 4. Arsip ZIP dengan word/document.xml rusak
            $brokenXml = $this->createSyntheticDocx(['word/document.xml' => '<w:document><w:body>']);
            $tempFiles[] = $brokenXml;
            $this->assertThrowsRuntimeException(fn () => $extractor->extract($brokenXml));
        } finally {
            foreach ($tempFiles as $file) {
                @unlink($file);
            }
        }
    }
    public function test_extractor_does_not_expand_external_xml_entities(): void
    {
        $secretMarker = 'RAHASIA_XXE_TOKEN_98765';
        $secretPath = tempnam(sys_get_temp_dir(), 'pkl_xxe_');
        file_put_contents($secretPath, $secretMarker);
        $secretUri = 'file:///'.ltrim(str_replace('\\', '/', $secretPath), '/');

        $xxeXml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE doc [
  <!ENTITY xxe SYSTEM "{$secretUri}">
]>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:body>
    <w:p>
      <w:r>
        <w:t>Uji keamanan &xxe;</w:t>
      </w:r>
    </w:p>
  </w:body>
</w:document>
XML;

        $docxPath = $this->createSyntheticDocx(['word/document.xml' => $xxeXml]);

        try {
            try {
                $result = (new DocxExtractor())->extract($docxPath);
                $combinedText = collect($result->blocks)->pluck('text_content')->filter()->implode("\n");
                $this->assertStringNotContainsString($secretMarker, $combinedText);
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        } finally {
            @unlink($secretPath);
            @unlink($docxPath);
        }
    }

public function test_extractor_ignores_prose_chapter_references_and_preserves_heading_title_case(): void
    {
        $documentXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:body>
    <w:p>
      <w:r><w:t>BAB I PENDAHULUAN</w:t></w:r>
    </w:p>
    <w:p>
      <w:r><w:t>BAB II: Menguraikan profil instansi, sejarah singkat perusahaan, struktur organisasi, visi misi, serta pembagian tugas teknis di lapangan secara menyeluruh.</w:t></w:r>
    </w:p>
    <w:p>
      <w:r><w:t>BAB III: Membahas pelaksanaan kegiatan harian, konfigurasi jaringan lokal, pemeliharaan perangkat komputer, pengujian koneksi server, kendala yang dihadapi selama praktik, serta solusi teknis yang diterapkan oleh peserta PKL bersama pembimbing industri.</w:t></w:r>
    </w:p>
    <w:p>
      <w:r><w:t>BAB IV: membahas kesimpulan akhir dan saran pengembangan laporan.</w:t></w:r>
    </w:p>
    <w:p>
      <w:r><w:t>DAFTAR PUSTAKA memuat daftar buku, modul, dan referensi teknis yang digunakan dalam penyusunan laporan.</w:t></w:r>
    </w:p>
    <w:p>
      <w:r><w:t>BAB II Landasan Teori</w:t></w:r>
    </w:p>
    <w:p>
      <w:r><w:t>BAB III</w:t></w:r>
    </w:p>
  </w:body>
</w:document>
XML;

        $docxPath = $this->createSyntheticDocx(['word/document.xml' => $documentXml]);

        try {
            $result = (new DocxExtractor())->extract($docxPath);
            $blocks = array_values($result->blocks);

            $this->assertCount(7, $blocks);

            $this->assertSame(DocumentBlockType::Heading->value, $blocks[0]['block_type']);
            $this->assertSame('BAB-I', $blocks[0]['section_code']);
            $this->assertSame('PENDAHULUAN', $blocks[0]['section_title']);

            foreach ([1 => 'P001', 2 => 'P002', 3 => 'P003', 4 => 'P004'] as $index => $expectedParagraphCode) {
                $this->assertSame(DocumentBlockType::Paragraph->value, $blocks[$index]['block_type']);
                $this->assertSame('BAB-I', $blocks[$index]['section_code']);
                $this->assertSame('PENDAHULUAN', $blocks[$index]['section_title']);
                $this->assertSame($expectedParagraphCode, $blocks[$index]['paragraph_code']);
            }

            $this->assertSame(DocumentBlockType::Heading->value, $blocks[5]['block_type']);
            $this->assertSame('BAB-II', $blocks[5]['section_code']);
            $this->assertSame('Landasan Teori', $blocks[5]['section_title']);

            $this->assertSame(DocumentBlockType::Heading->value, $blocks[6]['block_type']);
            $this->assertSame('BAB-III', $blocks[6]['section_code']);
            $this->assertSame('BAB III', $blocks[6]['section_title']);
        } finally {
            @unlink($docxPath);
        }
    }

    public function test_persister_truncates_oversized_style_name_to_column_limit(): void
    {
        Storage::fake('private');

        $longStyleId = 'Gaya_'.str_repeat('X', 150);
        $documentXml = <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:body>
    <w:p>
      <w:pPr>
        <w:pStyle w:val="{$longStyleId}"/>
      </w:pPr>
      <w:r><w:t>Paragraf uji pemotongan nama style panjang.</w:t></w:r>
    </w:p>
  </w:body>
</w:document>
XML;

        $docxPath = $this->createSyntheticDocx(['word/document.xml' => $documentXml]);

        try {
            $user = User::factory()->create();

            $juknis = JuknisVersion::query()->create([
                'version_number' => '2026.2',
                'title' => 'Pedoman PKL Uji Truncation',
                'source_filename' => 'pedoman-trunc.pdf',
                'storage_disk' => 'private',
                'document_path' => 'juknis/pedoman-trunc.pdf',
                'mime_type' => 'application/pdf',
                'file_size_bytes' => 1024,
                'sha256' => str_repeat('b', 64),
                'status' => JuknisVersionStatus::Active,
                'uploaded_by' => $user->id,
                'activated_at' => now(),
            ]);

            $submission = Submission::query()->create([
                'reference_number' => 'PKL-2026-TRUNCTST',
                'access_token_hash' => hash('sha256', 'sample-private-token-for-truncation-test'),
                'juknis_version_id' => $juknis->id,
                'student_name' => 'Siti Aminah',
                'class_name' => 'XII TKJ 2',
                'nis' => '654321',
                'internship_place' => 'PT Uji Nusantara',
                'whatsapp' => '081234567891',
                'status' => SubmissionStatus::Active,
            ]);

            $rawBytes = file_get_contents($docxPath);
            $storagePath = 'submissions/2/v1-trunc.docx';
            Storage::disk('private')->put($storagePath, $rawBytes);

            $reportVersion = ReportVersion::query()->create([
                'submission_id' => $submission->id,
                'version_number' => 1,
                'source_filename' => 'laporan-trunc.docx',
                'storage_disk' => 'private',
                'docx_path' => $storagePath,
                'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'file_size_bytes' => strlen($rawBytes),
                'sha256' => hash('sha256', $rawBytes),
                'processing_status' => ReportProcessingStatus::Uploaded,
                'uploaded_at' => now(),
            ]);

            (new DocumentBlockPersister())->extractAndPersist($reportVersion);

            $savedBlock = DocumentBlock::query()
                ->where('report_version_id', $reportVersion->id)
                ->where('block_type', DocumentBlockType::Paragraph)
                ->first();

            $this->assertNotNull($savedBlock);
            $this->assertSame(120, mb_strlen((string) $savedBlock->style_name, 'UTF-8'));
            $this->assertStringEndsWith('…', (string) $savedBlock->style_name);
        } finally {
            @unlink($docxPath);
        }
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function createSyntheticDocx(array $entries): string
    {
        $base = tempnam(sys_get_temp_dir(), 'pkl_syn_');
        $docxPath = $base.'.docx';
        @unlink($base);

        $zip = new ZipArchive();
        $zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $zip->addFromString(
            '[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>'
        );

        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();

        return $docxPath;
    }

    private function assertThrowsRuntimeException(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Seharusnya melempar RuntimeException untuk DOCX tidak valid.');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
    }

    private function createSampleDocxFile(): string
    {
        $phpWord = new PhpWord();

        $section = $phpWord->addSection([
            'marginTop' => Converter::cmToTwip(3),
            'marginRight' => Converter::cmToTwip(3),
            'marginBottom' => Converter::cmToTwip(3),
            'marginLeft' => Converter::cmToTwip(4),
        ]);

        $header = $section->addHeader();
        $header->addText('Laporan PKL SMK Bina Insan Mandiri');

        $footer = $section->addFooter();
        $footer->addText('Dokumen Uji Internal');

        $section->addText(
            'BAB I PENDAHULUAN',
            ['name' => 'Times New Roman', 'size' => 14, 'bold' => true],
            ['alignment' => Jc::CENTER]
        );

        $section->addText(
            'A. Latar Belakang',
            ['name' => 'Times New Roman', 'size' => 12, 'bold' => true]
        );

        $section->addText(
            'Praktik Kerja Lapangan merupakan bagian penting dari pembelajaran kejuruan.',
            ['name' => 'Times New Roman', 'size' => 12, 'bold' => true],
            ['alignment' => Jc::BOTH, 'lineHeight' => 1.5]
        );

        $section->addText(
            'Laporan ini disusun berdasarkan kegiatan harian di lokasi PKL.',
            ['name' => 'Times New Roman', 'size' => 12]
        );

        $table = $section->addTable();
        $table->addRow();
        $table->addCell(3000)->addText('Kegiatan');
        $table->addCell(3000)->addText('Hasil');
        $table->addRow();
        $table->addCell(3000)->addText('Instalasi jaringan');
        $table->addCell(3000)->addText('Selesai');

        $section->addPageBreak();

        $section->addText(
            'BAB II PEMBAHASAN',
            ['name' => 'Times New Roman', 'size' => 14, 'bold' => true]
        );

        $tempPath = tempnam(sys_get_temp_dir(), 'pkl_docx_');
        $docxPath = $tempPath.'.docx';
        @unlink($tempPath);

        $writer = IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($docxPath);

        return $docxPath;
    }
}