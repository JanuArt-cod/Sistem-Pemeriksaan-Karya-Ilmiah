<?php

namespace Tests\Unit;

use App\Domain\Inspection\FormatRuleEvaluator;
use App\Domain\Inspection\InspectionRuleEvaluatorContext;
use App\Domain\Inspection\StructureAndAdminRuleEvaluator;
use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleResultStatus;
use App\Enums\InspectionRuleSeverity;
use App\Models\InspectionRule;
use Tests\TestCase;

class InspectionRuleEvaluatorsTest extends TestCase
{
    public function test_fmt_page_size_and_margins_passed_and_finding(): void
    {
        $evaluator = new FormatRuleEvaluator();
        $blocks = [
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN', 'format_metadata' => []],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Paragraf uji ukuran kertas dan margin.', 'format_metadata' => []],
        ];

        $compliantContext = InspectionRuleEvaluatorContext::fromBlocks($blocks, $this->standardDocxMetadata());
        $nonCompliantContext = InspectionRuleEvaluatorContext::fromBlocks($blocks, $this->standardDocxMetadata([
            'page_width_cm' => 21.59,
            'page_height_cm' => 27.94,
            'margin_top_cm' => 2.5,
            'margin_left_cm' => 2.5,
            'margin_bottom_cm' => 2.0,
            'margin_right_cm' => 2.0,
        ]));

        foreach (['FMT-001', 'FMT-004', 'FMT-005', 'FMT-006', 'FMT-007'] as $code) {
            $rule = $this->makeRule($code);

            $passResult = $evaluator->evaluate($rule, $compliantContext);
            $this->assertSame(
                InspectionRuleResultStatus::Passed,
                $passResult->status,
                "Aturan {$code} seharusnya passed, aktual {$passResult->status->value}: {$passResult->summary}"
            );

            $findingResult = $evaluator->evaluate($rule, $nonCompliantContext);
            $this->assertSame(
                InspectionRuleResultStatus::Finding,
                $findingResult->status,
                "Aturan {$code} seharusnya finding, aktual {$findingResult->status->value}: {$findingResult->summary}"
            );
        }
    }

    public function test_fmt_font_family_enforces_times_new_roman_and_body_size(): void
    {
        $evaluator = new FormatRuleEvaluator();

        $compliantContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN', 'format_metadata' => ['font_name' => 'Times New Roman', 'font_names_seen' => ['Times New Roman'], 'font_size_pt' => 12.0, 'font_sizes_seen' => [12.0]]],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Paragraf uji memakai font standar Times New Roman.', 'format_metadata' => ['font_name' => 'Times New Roman', 'font_names_seen' => ['Times New Roman'], 'font_size_pt' => 12.0, 'font_sizes_seen' => [12.0]]],
        ], $this->standardDocxMetadata());

        $wrongFontAndSizeContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN', 'format_metadata' => ['font_name' => 'Arial', 'font_names_seen' => ['Arial'], 'font_size_pt' => 12.0, 'font_sizes_seen' => [12.0]]],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Paragraf uji memakai Arial 11 pt.', 'format_metadata' => ['font_name' => 'Arial', 'font_names_seen' => ['Arial'], 'font_size_pt' => 11.0, 'font_sizes_seen' => [11.0]]],
        ], $this->standardDocxMetadata());

        $fontRule = $this->makeRule('FMT-002');
        $sizeRule = $this->makeRule('FMT-003');

        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($fontRule, $compliantContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Finding, $evaluator->evaluate($fontRule, $wrongFontAndSizeContext)->status);

        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($sizeRule, $compliantContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Finding, $evaluator->evaluate($sizeRule, $wrongFontAndSizeContext)->status);
    }

    public function test_fmt_line_spacing_and_caption_exception(): void
    {
        $evaluator = new FormatRuleEvaluator();
        $rule = $this->makeRule('FMT-008', severity: InspectionRuleSeverity::Medium);

        $passContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN', 'format_metadata' => []],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Paragraf isi laporan menggunakan spasi satu setengah secara konsisten.', 'format_metadata' => ['line_spacing' => 1.5, 'line_spacing_rule' => 'auto']],
            ['block_order' => 3, 'block_type' => 'paragraph', 'text_content' => 'Gambar 1.1 Diagram alur topologi jaringan lokal pada ruang laboratorium praktik komputer di lokasi PKL.', 'format_metadata' => ['line_spacing' => 1.0, 'line_spacing_rule' => 'auto']],
        ], $this->standardDocxMetadata());

        $findingContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN', 'format_metadata' => []],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Paragraf isi laporan menggunakan spasi tunggal sehingga tidak sesuai pedoman.', 'format_metadata' => ['line_spacing' => 1.0, 'line_spacing_rule' => 'auto']],
        ], $this->standardDocxMetadata());

        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($rule, $passContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Finding, $evaluator->evaluate($rule, $findingContext)->status);
    }

    public function test_fmt_first_line_indent_passed_finding_and_chars_review(): void
    {
        $evaluator = new FormatRuleEvaluator();
        $rule = $this->makeRule('FMT-009', severity: InspectionRuleSeverity::Medium);
        $narrative = 'Praktik Kerja Lapangan merupakan kegiatan pembelajaran langsung di dunia kerja untuk meningkatkan keterampilan kejuruan siswa secara nyata.';

        $passContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN', 'format_metadata' => []],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => $narrative, 'format_metadata' => ['indent_first_line_cm' => 1.25]],
        ], $this->standardDocxMetadata());

        $findingContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN', 'format_metadata' => []],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => $narrative, 'format_metadata' => ['indent_first_line_cm' => 0.0]],
        ], $this->standardDocxMetadata());

        $charsContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN', 'format_metadata' => []],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => $narrative, 'format_metadata' => ['indent_first_line_chars' => 200]],
        ], $this->standardDocxMetadata());

        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($rule, $passContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Finding, $evaluator->evaluate($rule, $findingContext)->status);
        $this->assertSame(InspectionRuleResultStatus::NeedsHumanReview, $evaluator->evaluate($rule, $charsContext)->status);
    }

    public function test_fmt_bab_subsection_headings_and_manual_rules(): void
    {
        $evaluator = new FormatRuleEvaluator();

        $passContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN', 'format_metadata' => ['all_runs_bold' => true, 'bold' => true, 'alignment' => 'center']],
            ['block_order' => 2, 'block_type' => 'heading', 'text_content' => 'A. Latar Belakang', 'format_metadata' => ['all_runs_bold' => true, 'bold' => true, 'alignment' => 'left']],
            ['block_order' => 3, 'block_type' => 'paragraph', 'text_content' => 'Isi pendahuluan laporan.', 'format_metadata' => []],
        ], $this->standardDocxMetadata());

        $findingContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I Pendahuluan', 'format_metadata' => ['all_runs_bold' => false, 'bold' => false, 'alignment' => 'left']],
            ['block_order' => 2, 'block_type' => 'heading', 'text_content' => 'A. latar belakang', 'format_metadata' => ['all_runs_bold' => false, 'bold' => false, 'alignment' => 'center']],
            ['block_order' => 3, 'block_type' => 'paragraph', 'text_content' => 'Isi pendahuluan laporan.', 'format_metadata' => []],
        ], $this->standardDocxMetadata());

        $babRule = $this->makeRule('FMT-010');
        $subRule = $this->makeRule('FMT-011');

        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($babRule, $passContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Finding, $evaluator->evaluate($babRule, $findingContext)->status);

        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($subRule, $passContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Finding, $evaluator->evaluate($subRule, $findingContext)->status);

        $this->assertSame(
            InspectionRuleResultStatus::NeedsHumanReview,
            $evaluator->evaluate($this->makeRule('FMT-012', method: InspectionRuleCheckMethod::Manual, target: 'COVER', severity: InspectionRuleSeverity::Info), $passContext)->status
        );
        $this->assertSame(
            InspectionRuleResultStatus::NeedsHumanReview,
            $evaluator->evaluate($this->makeRule('FMT-013', method: InspectionRuleCheckMethod::Manual, target: 'ALL', severity: InspectionRuleSeverity::Info), $passContext)->status
        );
    }

    public function test_str_rules_ignore_toc_and_detect_missing_or_present_sections(): void
    {
        $evaluator = new StructureAndAdminRuleEvaluator();

        $tocOnlyContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'DAFTAR ISI', 'style_name' => 'heading 1'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'LEMBAR PERSETUJUAN .... i', 'style_name' => 'TOC 1'],
            ['block_order' => 3, 'block_type' => 'paragraph', 'text_content' => 'LEMBAR PENGESAHAN .... ii', 'style_name' => 'TOC 1'],
            ['block_order' => 4, 'block_type' => 'paragraph', 'text_content' => 'BAB I PENDAHULUAN .... 1', 'style_name' => 'TOC 1'],
            ['block_order' => 5, 'block_type' => 'paragraph', 'text_content' => 'BAB II GAMBARAN UMUM INSTANSI .... 5', 'style_name' => 'TOC 1'],
            ['block_order' => 6, 'block_type' => 'paragraph', 'text_content' => 'BAB III PEMBAHASAN .... 10', 'style_name' => 'TOC 1'],
            ['block_order' => 7, 'block_type' => 'paragraph', 'text_content' => 'BAB IV PENUTUP .... 20', 'style_name' => 'TOC 1'],
            ['block_order' => 8, 'block_type' => 'paragraph', 'text_content' => 'DAFTAR PUSTAKA .... 22', 'style_name' => 'TOC 1'],
            ['block_order' => 9, 'block_type' => 'paragraph', 'text_content' => 'LAMPIRAN .... 23', 'style_name' => 'TOC 1'],
        ]);

        $this->assertSame(
            InspectionRuleResultStatus::Passed,
            $evaluator->evaluate($this->makeRule('STR-011', InspectionRuleCategory::Structure, InspectionRuleCheckMethod::TextPattern), $tocOnlyContext)->status
        );

        foreach (['STR-003', 'STR-004', 'STR-005', 'STR-006', 'STR-007', 'STR-008', 'STR-012', 'STR-013', 'STR-014', 'STR-015', 'STR-016', 'STR-017'] as $code) {
            $result = $evaluator->evaluate($this->makeRule($code, InspectionRuleCategory::Structure, InspectionRuleCheckMethod::TextPattern), $tocOnlyContext);
            $this->assertSame(
                InspectionRuleResultStatus::Finding,
                $result->status,
                "Aturan {$code} seharusnya finding bila hanya tercantum di Daftar Isi, aktual {$result->status->value}: {$result->summary}"
            );
        }

        // Tanpa page_break / heading style, BAB I tetap terdeteksi keluar dari zona Daftar Isi
        // jika langsung diikuti paragraf prosa >= 60 karakter dan >= 8 kata.
        $proseExitContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'DAFTAR ISI'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'BAB I PENDAHULUAN .... 1'],
            ['block_order' => 3, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN'],
            ['block_order' => 4, 'block_type' => 'paragraph', 'text_content' => 'Praktik Kerja Lapangan dilaksanakan sebagai bagian dari pembelajaran kejuruan untuk mengasah kompetensi siswa.'],
        ]);
        $this->assertSame(
            InspectionRuleResultStatus::Passed,
            $evaluator->evaluate($this->makeRule('STR-012', InspectionRuleCategory::Structure, InspectionRuleCheckMethod::TextPattern), $proseExitContext)->status
        );

        $completeBlocks = [
            ['block_order' => 1, 'block_type' => 'paragraph', 'text_content' => 'LAPORAN PKL'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'INSTALASI JARINGAN LOKAL DI PT CONTOH'],
            ['block_order' => 3, 'block_type' => 'paragraph', 'text_content' => 'SMK BINA INSAN MANDIRI'],
            ['block_order' => 4, 'block_type' => 'page_break', 'text_content' => ''],
            ['block_order' => 5, 'block_type' => 'heading', 'text_content' => 'HALAMAN JUDUL'],
            ['block_order' => 6, 'block_type' => 'paragraph', 'text_content' => 'Salinan sampul dalam bernomor Romawi kecil.'],
            ['block_order' => 7, 'block_type' => 'heading', 'text_content' => 'LEMBAR PERSETUJUAN'],
            ['block_order' => 8, 'block_type' => 'paragraph', 'text_content' => 'Disetujui oleh pembimbing sekolah dan instansi.'],
            ['block_order' => 9, 'block_type' => 'heading', 'text_content' => 'LEMBAR PENGESAHAN'],
            ['block_order' => 10, 'block_type' => 'paragraph', 'text_content' => 'Disahkan oleh kepala sekolah dan penguji.'],
            ['block_order' => 11, 'block_type' => 'heading', 'text_content' => 'RIWAYAT HIDUP'],
            ['block_order' => 12, 'block_type' => 'paragraph', 'text_content' => 'Riwayat pendidikan penulis laporan PKL.'],
            ['block_order' => 13, 'block_type' => 'heading', 'text_content' => 'IDENTITAS SEKOLAH'],
            ['block_order' => 14, 'block_type' => 'paragraph', 'text_content' => 'Identitas SMK Bina Insan Mandiri.'],
            ['block_order' => 15, 'block_type' => 'heading', 'text_content' => 'IDENTITAS TEMPAT PKL'],
            ['block_order' => 16, 'block_type' => 'paragraph', 'text_content' => 'Identitas PT Contoh Nusantara.'],
            ['block_order' => 17, 'block_type' => 'heading', 'text_content' => 'KATA PENGANTAR'],
            ['block_order' => 18, 'block_type' => 'paragraph', 'text_content' => 'Puji syukur atas selesainya laporan PKL ini.'],
            ['block_order' => 19, 'block_type' => 'heading', 'text_content' => 'DAFTAR GAMBAR'],
            ['block_order' => 20, 'block_type' => 'paragraph', 'text_content' => 'Gambar 1.1 Topologi Jaringan .... 3'],
            ['block_order' => 21, 'block_type' => 'heading', 'text_content' => 'DAFTAR TABEL'],
            ['block_order' => 22, 'block_type' => 'paragraph', 'text_content' => 'Tabel 1.1 Jadwal Kegiatan .... 4'],
            ['block_order' => 23, 'block_type' => 'heading', 'text_content' => 'DAFTAR ISI'],
            ['block_order' => 24, 'block_type' => 'paragraph', 'text_content' => 'BAB I PENDAHULUAN .... 1'],
            ['block_order' => 25, 'block_type' => 'page_break', 'text_content' => ''],
            ['block_order' => 26, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN'],
            ['block_order' => 27, 'block_type' => 'paragraph', 'text_content' => 'Latar belakang dan tujuan pelaksanaan PKL.'],
            ['block_order' => 28, 'block_type' => 'heading', 'text_content' => 'BAB II GAMBARAN UMUM INSTANSI'],
            ['block_order' => 29, 'block_type' => 'paragraph', 'text_content' => 'Sejarah singkat dan visi misi instansi.'],
            ['block_order' => 30, 'block_type' => 'heading', 'text_content' => 'BAB III PEMBAHASAN'],
            ['block_order' => 31, 'block_type' => 'paragraph', 'text_content' => 'Uraian pekerjaan teknis selama PKL.'],
            ['block_order' => 32, 'block_type' => 'image', 'text_content' => 'Gambar 1.1 Topologi Jaringan'],
            ['block_order' => 33, 'block_type' => 'table', 'text_content' => 'Kegiatan | Hasil'],
            ['block_order' => 34, 'block_type' => 'heading', 'text_content' => 'BAB IV PENUTUP'],
            ['block_order' => 35, 'block_type' => 'paragraph', 'text_content' => 'Kesimpulan dan saran perbaikan.'],
            ['block_order' => 36, 'block_type' => 'heading', 'text_content' => 'DAFTAR PUSTAKA'],
            ['block_order' => 37, 'block_type' => 'paragraph', 'text_content' => 'SMK Bina Insan Mandiri. 2023. Pedoman Laporan Prakerin.'],
            ['block_order' => 38, 'block_type' => 'heading', 'text_content' => 'LAMPIRAN'],
            ['block_order' => 39, 'block_type' => 'paragraph', 'text_content' => 'Jurnal kegiatan harian dan dokumentasi.'],
        ];

        $completeContext = InspectionRuleEvaluatorContext::fromBlocks($completeBlocks);

        foreach (['STR-001', 'STR-002', 'STR-003', 'STR-004', 'STR-005', 'STR-006', 'STR-007', 'STR-008', 'STR-009', 'STR-010', 'STR-011', 'STR-012', 'STR-013', 'STR-014', 'STR-015', 'STR-016', 'STR-017'] as $code) {
            $result = $evaluator->evaluate($this->makeRule($code, InspectionRuleCategory::Structure, InspectionRuleCheckMethod::TextPattern), $completeContext);
            $this->assertSame(
                InspectionRuleResultStatus::Passed,
                $result->status,
                "Aturan {$code} seharusnya passed pada dokumen lengkap, aktual {$result->status->value}: {$result->summary}"
            );
        }
    }

    public function test_cov_manual_and_adm_privacy_safe_rules(): void
    {
        $evaluator = new StructureAndAdminRuleEvaluator();

        $emptyContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Dokumen tanpa lembar persetujuan, pengesahan, dan riwayat hidup.'],
        ]);

        $this->assertSame(
            InspectionRuleResultStatus::NeedsHumanReview,
            $evaluator->evaluate($this->makeRule('COV-009', InspectionRuleCategory::ManualReview, InspectionRuleCheckMethod::Manual, 'COVER', InspectionRuleSeverity::Info), $emptyContext)->status
        );
        $this->assertSame(
            InspectionRuleResultStatus::NotApplicable,
            $evaluator->evaluate($this->makeRule('ADM-001', InspectionRuleCategory::ManualReview, InspectionRuleCheckMethod::TextPattern, 'LEMBAR-PERSETUJUAN'), $emptyContext)->status
        );
        $this->assertSame(
            InspectionRuleResultStatus::NotApplicable,
            $evaluator->evaluate($this->makeRule('ADM-002', InspectionRuleCategory::ManualReview, InspectionRuleCheckMethod::TextPattern, 'LEMBAR-PENGESAHAN'), $emptyContext)->status
        );

        $cvContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'RIWAYAT HIDUP'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Nama: Budi. Tempat/Tanggal Lahir: Bogor, 2 Mei 2008. Alamat: Jl. Rahasia Merdeka No. 99. Telepon: 081234567890. Riwayat Pendidikan: SMK Bina Insan Mandiri.'],
            ['block_order' => 3, 'block_type' => 'image', 'text_content' => 'Pas foto 3x4'],
        ]);

        $cvResult = $evaluator->evaluate(
            $this->makeRule('ADM-003', InspectionRuleCategory::ManualReview, InspectionRuleCheckMethod::TextPattern, 'RIWAYAT-HIDUP', InspectionRuleSeverity::Medium),
            $cvContext
        );
        $serialized = (string) json_encode($cvResult->toArray());

        $this->assertSame(InspectionRuleResultStatus::NeedsHumanReview, $cvResult->status);
        $this->assertStringNotContainsString('Rahasia Merdeka', $serialized);
        $this->assertStringNotContainsString('081234567890', $serialized);
    }

    private function makeRule(
        string $code,
        InspectionRuleCategory $category = InspectionRuleCategory::Format,
        InspectionRuleCheckMethod $method = InspectionRuleCheckMethod::DocxProperty,
        string $target = 'ALL',
        InspectionRuleSeverity $severity = InspectionRuleSeverity::High,
    ): InspectionRule {
        return new InspectionRule([
            'rule_code' => $code,
            'title' => "Aturan uji {$code}",
            'category' => $category,
            'check_method' => $method,
            'target_section' => $target,
            'severity' => $severity,
            'failure_message' => "Temuan uji {$code}.",
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function standardDocxMetadata(array $overrides = []): array
    {
        return [
            'sections' => [
                array_merge([
                    'section_index' => 1,
                    'page_width_cm' => 21.0,
                    'page_height_cm' => 29.7,
                    'margin_top_cm' => 4.0,
                    'margin_left_cm' => 4.0,
                    'margin_bottom_cm' => 3.0,
                    'margin_right_cm' => 3.0,
                    'orientation' => 'portrait',
                ], $overrides),
            ],
        ];
    }
}