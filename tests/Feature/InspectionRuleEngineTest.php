<?php

namespace Tests\Feature;

use App\Domain\Documents\DocumentBlockPersister;
use App\Domain\Inspection\DocumentStructureAnalyzer;
use App\Domain\Inspection\FormatRuleEvaluator;
use App\Domain\Inspection\InspectionRuleEngine;
use App\Domain\Inspection\InspectionRuleEvaluatorContext;
use App\Domain\Inspection\RuleEvaluationResult;
use App\Enums\DocumentBlockType;
use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleResultStatus;
use App\Enums\InspectionRuleSeverity;
use App\Enums\InspectionRunStatus;
use App\Enums\JuknisVersionStatus;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Models\DocumentBlock;
use App\Models\InspectionRule;
use App\Models\InspectionRuleResult;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use LogicException;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;
use RuntimeException;
use Tests\TestCase;

class InspectionRuleEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_structure_analyzer_ignores_toc_entries_and_prose_chapter_references(): void
    {
        $blocks = [
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'KATA PENGANTAR', 'style_name' => 'heading 1'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Pada BAB I dijelaskan latar belakang dan pada BAB III dibahas hasil kegiatan PKL.'],
            ['block_order' => 3, 'block_type' => 'heading', 'text_content' => 'DAFTAR ISI', 'style_name' => 'heading 1'],
            ['block_order' => 4, 'block_type' => 'paragraph', 'text_content' => 'BAB I PENDAHULUAN .... 1', 'style_name' => 'TOC 1'],
            ['block_order' => 5, 'block_type' => 'paragraph', 'text_content' => 'BAB II TINJAUAN PUSTAKA . . . 5'],
            ['block_order' => 6, 'block_type' => 'paragraph', 'text_content' => 'BAB III PEMBAHASAN .... 10'],
            ['block_order' => 7, 'block_type' => 'heading', 'text_content' => 'BAB I', 'style_name' => 'heading 1'],
            ['block_order' => 8, 'block_type' => 'heading', 'text_content' => 'PENDAHULUAN', 'style_name' => 'heading 1'],
            ['block_order' => 9, 'block_type' => 'heading', 'text_content' => 'A. Latar Belakang', 'style_name' => 'heading 2'],
            ['block_order' => 10, 'block_type' => 'paragraph', 'text_content' => 'Isi pendahuluan laporan PKL.'],
        ];

        $structure = (new DocumentStructureAnalyzer())->analyze($blocks);

        $this->assertTrue($structure->hasSection('KATA-PENGANTAR'));
        $this->assertTrue($structure->hasSection('DAFTAR-ISI'));
        $this->assertTrue($structure->hasSection('BAB-I'));
        $this->assertFalse($structure->hasSection('BAB-II'));
        $this->assertFalse($structure->hasSection('BAB-III'));
        $this->assertNotEmpty($structure->tocBlocks);
    }

    public function test_evaluate_context_handles_supported_unsupported_and_manual_rules(): void
    {
        $engine = new InspectionRuleEngine();

        $blocks = [
            ['block_order' => 1, 'block_type' => 'paragraph', 'text_content' => 'LAPORAN PKL', 'format_metadata' => ['font_name' => 'Times New Roman', 'font_size_pt' => 12]],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'SMK BINA INSAN MANDIRI', 'format_metadata' => ['font_name' => 'Times New Roman', 'font_size_pt' => 12]],
            ['block_order' => 3, 'block_type' => 'heading', 'text_content' => 'BAB I', 'format_metadata' => []],
            ['block_order' => 4, 'block_type' => 'heading', 'text_content' => 'PENDAHULUAN', 'format_metadata' => []],
            ['block_order' => 5, 'block_type' => 'paragraph', 'text_content' => 'Paragraf uji dengan font Times New Roman.', 'format_metadata' => ['font_name' => 'Times New Roman', 'font_size_pt' => 12, 'line_spacing' => 1.5]],
            ['block_order' => 6, 'block_type' => 'heading', 'text_content' => 'RIWAYAT HIDUP', 'format_metadata' => []],
            ['block_order' => 7, 'block_type' => 'paragraph', 'text_content' => 'Nama: Ani. Tempat/Tanggal Lahir: Bogor, 1 Januari 2008. Alamat: Jl. Rahasia Merdeka No. 99. Riwayat Pendidikan: SMK.', 'format_metadata' => ['font_name' => 'Times New Roman', 'font_size_pt' => 12]],
            ['block_order' => 8, 'block_type' => 'image', 'text_content' => 'Foto 3x4', 'format_metadata' => []],
        ];

        $context = InspectionRuleEvaluatorContext::fromBlocks($blocks);

        $rules = [
            new InspectionRule(['rule_code' => 'FMT-002', 'category' => 'format', 'severity' => 'high']),
            new InspectionRule(['rule_code' => 'FMT-012', 'category' => 'format', 'severity' => 'info']),
            new InspectionRule(['rule_code' => 'STR-004', 'category' => 'structure', 'severity' => 'high']),
            new InspectionRule(['rule_code' => 'ADM-003', 'category' => 'manual_review', 'severity' => 'medium']),
            new InspectionRule(['rule_code' => 'LNG-001', 'category' => 'language', 'severity' => 'low']),
            new InspectionRule(['rule_code' => 'ZZZ-999', 'category' => 'manual_review', 'severity' => 'info']),
        ];

        $out = $engine->evaluateContext($context, $rules);
        $byCode = collect($out['results'])->keyBy(fn (array $row): string => $row['rule']->rule_code);

        $this->assertSame(6, $out['summary']['total_rules_evaluated']);
        $this->assertSame(104, count(InspectionRuleEngine::supportedRuleCodes()));
        $this->assertSame(104, $out['summary']['supported_rule_codes_count']);
        $this->assertSame(InspectionRuleEngine::ENGINE_VERSION, $out['summary']['engine_version']);
        $this->assertSame(InspectionRuleResultStatus::NeedsHumanReview, $byCode['FMT-012']['result']->status);
        $this->assertNotSame('not_supported_in_engine_version', $byCode['LNG-001']['result']->data['reason'] ?? null);
        $this->assertSame(InspectionRuleResultStatus::Passed, $byCode['LNG-001']['result']->status);
        $this->assertSame(InspectionRuleResultStatus::NotApplicable, $byCode['ZZZ-999']['result']->status);
        $this->assertSame('not_supported_in_engine_version', $byCode['ZZZ-999']['result']->data['reason'] ?? null);
        $this->assertSame(InspectionRuleResultStatus::NeedsHumanReview, $byCode['ADM-003']['result']->status);
        $this->assertStringNotContainsString('Rahasia Merdeka', json_encode($byCode['ADM-003']['result']->toArray()));
        $this->assertSame(['ZZZ-999'], $out['summary']['unsupported_rule_codes']);
        $this->assertFalse($out['summary']['ai_indicator_summary']['include_in_pdf_default']);
    }

    public function test_error_in_single_rule_does_not_abort_remaining_rules(): void
    {
        $failingEvaluator = new class extends FormatRuleEvaluator
        {
            public function evaluate(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
            {
                if ($rule->rule_code === 'FMT-002') {
                    throw new RuntimeException('Simulasi error evaluator');
                }

                return parent::evaluate($rule, $context);
            }
        };

        $engine = new InspectionRuleEngine(formatEvaluator: $failingEvaluator);
        $context = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I', 'format_metadata' => []],
            ['block_order' => 2, 'block_type' => 'heading', 'text_content' => 'PENDAHULUAN', 'format_metadata' => []],
        ]);

        $rules = [
            new InspectionRule(['rule_code' => 'FMT-002', 'category' => 'format', 'severity' => 'high']),
            new InspectionRule(['rule_code' => 'LNG-001', 'category' => 'language', 'severity' => 'low']),
        ];

        $out = $engine->evaluateContext($context, $rules);

        $this->assertSame(2, $out['summary']['total_rules_evaluated']);
        $this->assertSame(1, $out['summary']['status_counts']['error']);
        $this->assertSame(['FMT-002'], $out['summary']['error_rule_codes']);
        $this->assertSame(1, $out['summary']['status_counts']['not_applicable']);
    }

    public function test_run_persists_inspection_run_and_results_and_increments_run_number(): void
    {
        [, $reportVersion] = $this->createSubmissionFixture();

        DocumentBlock::query()->create([
            'report_version_id' => $reportVersion->id,
            'block_order' => 1,
            'block_type' => DocumentBlockType::Heading,
            'text_content' => 'BAB I',
            'format_metadata' => [],
        ]);

        DocumentBlock::query()->create([
            'report_version_id' => $reportVersion->id,
            'block_order' => 2,
            'block_type' => DocumentBlockType::Heading,
            'text_content' => 'PENDAHULUAN',
            'format_metadata' => [],
        ]);

        DocumentBlock::query()->create([
            'report_version_id' => $reportVersion->id,
            'block_order' => 3,
            'block_type' => DocumentBlockType::Paragraph,
            'text_content' => 'Paragraf singkat pengujian mesin aturan.',
            'format_metadata' => ['font_name' => 'Times New Roman', 'font_size_pt' => 12, 'line_spacing' => 1.5],
        ]);

        $engine = new InspectionRuleEngine();

        $firstRun = $engine->run($reportVersion, null, []);
        $this->assertSame(InspectionRunStatus::Completed, $firstRun->status);
        $this->assertSame(1, $firstRun->run_number);
        $this->assertSame(InspectionRuleEngine::ENGINE_VERSION, $firstRun->engine_version);
        $this->assertSame(64, strlen((string) $firstRun->rule_set_hash));
        $this->assertSame(2, $firstRun->ruleResults()->count());

        $secondRun = $engine->run($reportVersion, null, []);
        $this->assertSame(InspectionRunStatus::Completed, $secondRun->status);
        $this->assertSame(2, $secondRun->run_number);
        $this->assertSame(2, InspectionRun::query()->where('report_version_id', $reportVersion->id)->count());
        $this->assertSame(4, InspectionRuleResult::query()->count());
    }

    public function test_run_fails_safely_when_document_blocks_are_empty(): void
    {
        [, $reportVersion] = $this->createSubmissionFixture();

        $run = (new InspectionRuleEngine())->run($reportVersion, null, []);

        $this->assertSame(InspectionRunStatus::Failed, $run->status);
        $this->assertSame('DOCUMENT_BLOCKS_EMPTY', $run->last_error_code);
        $this->assertNotNull($run->finished_at);
    }

    public function test_run_retries_existing_non_terminal_run_and_rejects_terminal_or_mismatched_run(): void
    {
        [$juknis, $reportVersion] = $this->createSubmissionFixture();

        DocumentBlock::query()->create([
            'report_version_id' => $reportVersion->id,
            'block_order' => 1,
            'block_type' => DocumentBlockType::Heading,
            'text_content' => 'BAB I PENDAHULUAN',
            'format_metadata' => [],
        ]);

        $queuedRun = InspectionRun::query()->create([
            'report_version_id' => $reportVersion->id,
            'juknis_version_id' => $juknis->id,
            'run_number' => 1,
            'status' => InspectionRunStatus::Queued,
            'attempt_count' => 0,
            'max_attempts' => 3,
            'engine_version' => InspectionRuleEngine::ENGINE_VERSION,
            'rule_set_hash' => $juknis->computeRuleSetHash(),
        ]);

        $engine = new InspectionRuleEngine();
        $completedRun = $engine->run($reportVersion, $queuedRun, []);

        $this->assertSame($queuedRun->id, $completedRun->id);
        $this->assertSame(1, $completedRun->run_number);
        $this->assertSame(1, $completedRun->attempt_count);
        $this->assertSame(InspectionRunStatus::Completed, $completedRun->status);
        $this->assertNull($completedRun->next_retry_at);
        $this->assertNull($completedRun->last_error_code);
        $this->assertNotNull($completedRun->finished_at);
        $this->assertSame(2, $completedRun->ruleResults()->count());

        // Menolak eksekusi ulang pada run terminal berstatus completed.
        $this->assertThrowsLogicException(fn () => $engine->run($reportVersion, $completedRun, []));

        // Menolak eksekusi ulang pada run terminal berstatus failed.
        $failedRun = InspectionRun::query()->create([
            'report_version_id' => $reportVersion->id,
            'juknis_version_id' => $juknis->id,
            'run_number' => 2,
            'status' => InspectionRunStatus::Failed,
            'attempt_count' => 1,
            'max_attempts' => 3,
            'engine_version' => InspectionRuleEngine::ENGINE_VERSION,
            'rule_set_hash' => $juknis->computeRuleSetHash(),
            'last_error_code' => 'DOCX_FILE_MISSING',
            'finished_at' => now(),
        ]);
        $this->assertThrowsLogicException(fn () => $engine->run($reportVersion, $failedRun, []));

        // Menolak existingRun milik ReportVersion yang berbeda.
        $otherVersion = ReportVersion::query()->create([
            'submission_id' => $reportVersion->submission_id,
            'version_number' => 2,
            'source_filename' => 'laporan-v2.docx',
            'storage_disk' => 'private',
            'docx_path' => 'submissions/test-p6-v2.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'file_size_bytes' => 2048,
            'sha256' => str_repeat('d', 64),
            'processing_status' => ReportProcessingStatus::Uploaded,
            'uploaded_at' => now(),
        ]);
        $otherRun = InspectionRun::query()->create([
            'report_version_id' => $otherVersion->id,
            'juknis_version_id' => $juknis->id,
            'run_number' => 1,
            'status' => InspectionRunStatus::Queued,
            'attempt_count' => 0,
            'max_attempts' => 3,
            'engine_version' => InspectionRuleEngine::ENGINE_VERSION,
            'rule_set_hash' => $juknis->computeRuleSetHash(),
        ]);
        $this->assertThrowsLogicException(fn () => $engine->run($reportVersion, $otherRun, []));
    }

    public function test_run_fails_safely_when_docx_file_is_missing_or_corrupt(): void
    {
        Storage::fake('private');

        [, $reportVersion] = $this->createSubmissionFixture();

        DocumentBlock::query()->create([
            'report_version_id' => $reportVersion->id,
            'block_order' => 1,
            'block_type' => DocumentBlockType::Heading,
            'text_content' => 'BAB I PENDAHULUAN',
            'format_metadata' => [],
        ]);

        $engine = new InspectionRuleEngine();

        $missingRun = $engine->run($reportVersion);
        $this->assertSame(InspectionRunStatus::Failed, $missingRun->status);
        $this->assertSame('DOCX_FILE_MISSING', $missingRun->last_error_code);
        $this->assertNotNull($missingRun->finished_at);

        Storage::disk('private')->put($reportVersion->docx_path, 'bukan arsip docx valid');

        $corruptRun = $engine->run($reportVersion);
        $this->assertSame(InspectionRunStatus::Failed, $corruptRun->status);
        $this->assertSame('DOCX_METADATA_READ_FAILED', $corruptRun->last_error_code);
        $this->assertNotNull($corruptRun->finished_at);
    }

    public function test_run_integrates_with_real_docx_metadata_reader_without_override(): void
    {
        Storage::fake('private');

        $customRules = [
            
            ['FMT-001', 'Ukuran Kertas A4', InspectionRuleCategory::Format, InspectionRuleCheckMethod::DocxProperty, 'ALL', InspectionRuleSeverity::High],
            ['FMT-002', 'Jenis Font Times New Roman', InspectionRuleCategory::Format, InspectionRuleCheckMethod::DocxProperty, 'ALL', InspectionRuleSeverity::High],
            ['FMT-003', 'Ukuran Font Isi 12 pt', InspectionRuleCategory::Format, InspectionRuleCheckMethod::DocxProperty, 'ALL', InspectionRuleSeverity::High],
            ['FMT-004', 'Margin Atas 4 cm', InspectionRuleCategory::Format, InspectionRuleCheckMethod::DocxProperty, 'ALL', InspectionRuleSeverity::High],
            ['FMT-005', 'Margin Kiri 4 cm', InspectionRuleCategory::Format, InspectionRuleCheckMethod::DocxProperty, 'ALL', InspectionRuleSeverity::High],
            ['FMT-006', 'Margin Bawah 3 cm', InspectionRuleCategory::Format, InspectionRuleCheckMethod::DocxProperty, 'ALL', InspectionRuleSeverity::High],
            ['FMT-007', 'Margin Kanan 3 cm', InspectionRuleCategory::Format, InspectionRuleCheckMethod::DocxProperty, 'ALL', InspectionRuleSeverity::High],
            ['FMT-008', 'Spasi Isi 1,5', InspectionRuleCategory::Format, InspectionRuleCheckMethod::DocxProperty, 'ALL', InspectionRuleSeverity::Medium],
            ['STR-012', 'Keberadaan BAB I Pendahuluan', InspectionRuleCategory::Structure, InspectionRuleCheckMethod::TextPattern, 'BAB-I', InspectionRuleSeverity::High],
        ];

        [, $reportVersion] = $this->createSubmissionFixture($customRules);
        $docxTempPath = $this->createCompliantRealDocxFile();

        try {
            $rawBytes = file_get_contents($docxTempPath);
            $originalSha = hash('sha256', $rawBytes);
            Storage::disk('private')->put($reportVersion->docx_path, $rawBytes);

            (new DocumentBlockPersister())->extractAndPersist($reportVersion);

            $run = (new InspectionRuleEngine())->run($reportVersion);

            $this->assertSame(InspectionRunStatus::Completed, $run->status);
            $this->assertTrue(
                (bool) ($run->summary['format_alignment_verified'] ?? false),
                'format_alignment_verified harus true pada DOCX asli bersih.'
            );
            $this->assertSame([], $run->summary['error_rule_codes'] ?? []);

            $byCode = $run->ruleResults()
                ->with('inspectionRule')
                ->get()
                ->keyBy(fn (InspectionRuleResult $row): string => $row->inspectionRule->rule_code);

            $this->assertCount(count($customRules), $byCode);

            foreach (['FMT-001', 'FMT-002', 'FMT-003', 'FMT-004', 'FMT-005', 'FMT-006', 'FMT-007', 'FMT-008', 'STR-012'] as $code) {
                $row = $byCode->get($code);
                $this->assertNotNull($row, "Hasil aturan {$code} harus tersimpan.");
                $this->assertSame(
                    InspectionRuleResultStatus::Passed,
                    $row->result_status,
                    "Aturan {$code} seharusnya passed, aktual {$row->result_status->value}: {$row->result_summary}"
                );
            }

            // Pastikan file DOCX asli tidak dimodifikasi oleh proses ekstraksi maupun pemeriksaan.
            $afterSha = hash('sha256', Storage::disk('private')->get($reportVersion->docx_path));
            $this->assertSame($originalSha, $afterSha);
        } finally {
            @unlink($docxTempPath);
        }
    }

    private function assertThrowsLogicException(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Seharusnya melempar LogicException.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
    }

    private function createCompliantRealDocxFile(): string
    {
        $phpWord = new PhpWord();

        $section = $phpWord->addSection([
            'paperSize' => 'A4',
            'marginTop' => Converter::cmToTwip(4.0),
            'marginLeft' => Converter::cmToTwip(4.0),
            'marginBottom' => Converter::cmToTwip(3.0),
            'marginRight' => Converter::cmToTwip(3.0),
        ]);

        $section->addText(
            'BAB I PENDAHULUAN',
            ['name' => 'Times New Roman', 'size' => 12, 'bold' => true],
            ['alignment' => Jc::CENTER, 'lineHeight' => 1.5]
        );

        $section->addText(
            'A. Latar Belakang',
            ['name' => 'Times New Roman', 'size' => 12, 'bold' => true],
            ['alignment' => Jc::LEFT, 'lineHeight' => 1.5]
        );

        $section->addText(
            'Praktik Kerja Lapangan merupakan bagian penting dari pembelajaran kejuruan untuk mempersiapkan kompetensi kerja siswa secara terarah dan terukur.',
            ['name' => 'Times New Roman', 'size' => 12],
            [
                'alignment' => Jc::BOTH,
                'lineHeight' => 1.5,
                'indentation' => ['firstLine' => Converter::cmToTwip(1.25)],
            ]
        );

        $base = tempnam(sys_get_temp_dir(), 'pkl_p6_');
        $docxPath = $base.'.docx';
        @unlink($base);

        IOFactory::createWriter($phpWord, 'Word2007')->save($docxPath);

        return $docxPath;
    }

    /**
     * @param  list<array{0: string, 1: string, 2: InspectionRuleCategory, 3: InspectionRuleCheckMethod, 4: string, 5: InspectionRuleSeverity}>|null  $customRules
     * @return array{0: JuknisVersion, 1: ReportVersion}
     */
    private function createSubmissionFixture(?array $customRules = null): array
    {
        $user = User::factory()->create();

        $juknis = JuknisVersion::query()->create([
            'version_number' => '2026.9',
            'title' => 'Pedoman Uji Phase 6',
            'source_filename' => 'pedoman-p6.pdf',
            'storage_disk' => 'private',
            'document_path' => 'juknis/pedoman-p6.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'sha256' => str_repeat('b', 64),
            'status' => JuknisVersionStatus::Draft,
            'uploaded_by' => $user->id,
        ]);

        if ($customRules === null) {
            InspectionRule::query()->create([
                'juknis_version_id' => $juknis->id,
                'rule_code' => 'FMT-012',
                'title' => 'Warna Cover Fisik',
                'category' => InspectionRuleCategory::Format,
                'check_method' => InspectionRuleCheckMethod::Manual,
                'target_section' => 'COVER',
                'rule_definition' => 'Verifikasi warna hard cover secara manual.',
                'failure_message' => 'Warna cover perlu diperiksa pembimbing.',
                'severity' => InspectionRuleSeverity::Info,
                'is_enabled' => true,
                'sort_order' => 1,
            ]);

            InspectionRule::query()->create([
                'juknis_version_id' => $juknis->id,
                'rule_code' => 'LNG-001',
                'title' => 'Aturan Bahasa Belum Didukung',
                'category' => InspectionRuleCategory::Language,
                'check_method' => InspectionRuleCheckMethod::Dictionary,
                'target_section' => 'ALL',
                'rule_definition' => 'Uji status not_applicable.',
                'failure_message' => 'Belum didukung.',
                'severity' => InspectionRuleSeverity::Low,
                'is_enabled' => true,
                'sort_order' => 2,
            ]);
        } else {
            foreach ($customRules as $idx => [$code, $title, $category, $method, $target, $severity]) {
                InspectionRule::query()->create([
                    'juknis_version_id' => $juknis->id,
                    'rule_code' => $code,
                    'title' => $title,
                    'category' => $category,
                    'check_method' => $method,
                    'target_section' => $target,
                    'rule_definition' => "Definisi uji {$code}.",
                    'failure_message' => "Temuan uji {$code}.",
                    'severity' => $severity,
                    'is_enabled' => true,
                    'sort_order' => $idx + 1,
                ]);
            }
        }

        $juknis->update([
            'status' => JuknisVersionStatus::Active,
            'published_at' => now(),
        ]);

        $submission = Submission::query()->create([
            'reference_number' => 'PKL-2026-RULETEST',
            'access_token_hash' => Submission::hashAccessToken('token-uji-phase6-rule-engine'),
            'juknis_version_id' => $juknis->id,
            'student_name' => 'Siti Aminah',
            'class_name' => 'XII OTKP 1',
            'nis' => '654321',
            'internship_place' => 'PT Uji Sistem',
            'whatsapp' => '081298765432',
            'status' => SubmissionStatus::Active,
        ]);

        $reportVersion = ReportVersion::query()->create([
            'submission_id' => $submission->id,
            'version_number' => 1,
            'source_filename' => 'laporan-p6.docx',
            'storage_disk' => 'private',
            'docx_path' => 'submissions/test-p6.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'file_size_bytes' => 2048,
            'sha256' => str_repeat('c', 64),
            'processing_status' => ReportProcessingStatus::Uploaded,
            'uploaded_at' => now(),
        ]);

        return [$juknis, $reportVersion];
    }
}