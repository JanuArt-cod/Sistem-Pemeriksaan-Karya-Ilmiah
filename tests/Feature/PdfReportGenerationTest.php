<?php

namespace Tests\Feature;

use App\Domain\Reporting\FindingBuilder;
use App\Domain\Reporting\PdfReportGenerator;
use App\Enums\AdminCommentType;
use App\Enums\DocumentBlockType;
use App\Enums\FindingCategory;
use App\Enums\FindingSourceType;
use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleResultStatus;
use App\Enums\InspectionRuleSeverity;
use App\Enums\InspectionRunStatus;
use App\Enums\JuknisVersionStatus;
use App\Enums\PdfReportStatus;
use App\Enums\PdfReportType;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Models\AdminComment;
use App\Models\DocumentBlock;
use App\Models\Finding;
use App\Models\InspectionRule;
use App\Models\InspectionRuleResult;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\PdfReport;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class PdfReportGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_finding_builder_creates_idempotent_codes_and_isolates_ai_indicators(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createDraftJuknis($admin);

        // Buat aturan saat versi juknis masih berstatus draft dan belum dipakai pengajuan siswa.
        $fmtRule = InspectionRule::query()->create([
            'juknis_version_id' => $juknis->id,
            'rule_code' => 'FMT-001',
            'title' => 'Font Dokumen',
            'category' => InspectionRuleCategory::Format,
            'check_method' => InspectionRuleCheckMethod::DocxProperty,
            'rule_definition' => 'Gunakan font sesuai pedoman.',
            'severity' => InspectionRuleSeverity::High,
            'is_enabled' => true,
            'sort_order' => 1,
        ]);

        $manualRule = InspectionRule::query()->create([
            'juknis_version_id' => $juknis->id,
            'rule_code' => 'ADM-001',
            'title' => 'Pemeriksaan Manual',
            'category' => InspectionRuleCategory::ManualReview,
            'check_method' => InspectionRuleCheckMethod::Manual,
            'rule_definition' => 'Cek kesesuaian cover.',
            'severity' => InspectionRuleSeverity::Low,
            'is_enabled' => true,
            'sort_order' => 2,
        ]);

        $aiRule = InspectionRule::query()->create([
            'juknis_version_id' => $juknis->id,
            'rule_code' => 'AI-001',
            'title' => 'Indikasi Heuristik AI',
            'category' => InspectionRuleCategory::AiIndicator,
            'check_method' => InspectionRuleCheckMethod::Heuristic,
            'rule_definition' => 'Heuristik pola teks terbatas.',
            'severity' => InspectionRuleSeverity::Info,
            'is_enabled' => true,
            'sort_order' => 3,
        ]);

        [$version, $run, $block] = $this->createSubmissionRunAndBlock($juknis);

        InspectionRuleResult::query()->create([
            'inspection_run_id' => $run->id,
            'inspection_rule_id' => $fmtRule->id,
            'result_status' => InspectionRuleResultStatus::Finding,
            'result_summary' => 'Font tidak sesuai.',
            'result_data' => [
                'findings' => [
                    [
                        'rule_code' => 'FMT-001',
                        'severity' => 'high',
                        'block_order' => $block->block_order,
                        'excerpt' => 'Paragraf uji dengan font berbeda.',
                        'message' => 'Font belum sesuai pedoman.',
                        'suggestion' => 'Ubah font sesuai ketentuan.',
                        'evidence' => ['source_type' => 'heuristic'],
                    ],
                ],
            ],
            'evaluated_at' => now(),
        ]);

        InspectionRuleResult::query()->create([
            'inspection_run_id' => $run->id,
            'inspection_rule_id' => $manualRule->id,
            'result_status' => InspectionRuleResultStatus::Finding,
            'result_summary' => 'Perlu catatan manual.',
            'result_data' => [
                'findings' => [
                    [
                        'rule_code' => 'ADM-001',
                        'severity' => 'low',
                        'message' => 'Periksa warna sampul.',
                    ],
                ],
            ],
            'evaluated_at' => now(),
        ]);

        InspectionRuleResult::query()->create([
            'inspection_run_id' => $run->id,
            'inspection_rule_id' => $aiRule->id,
            'result_status' => InspectionRuleResultStatus::NeedsHumanReview,
            'result_summary' => 'Ada catatan heuristik.',
            'result_data' => [
                'is_ai_indicator' => true,
                'indicators' => [
                    [
                        'rule_code' => 'AI-001',
                        'block_order' => $block->block_order,
                        'excerpt' => 'Kalimat dengan pola repetitif.',
                        'message' => 'Pola kalimat seragam perlu ditinjau.',
                        'suggestion' => 'Diskusikan bersama siswa.',
                    ],
                ],
            ],
            'evaluated_at' => now(),
        ]);

        $builder = new FindingBuilder();
        $first = $builder->buildForRun($run);
        $second = $builder->buildForRun($run);

        $this->assertCount(3, $first);
        $this->assertCount(3, $second);
        $this->assertSame($first->pluck('id')->all(), $second->pluck('id')->all());

        /** @var Finding $r01 */
        $r01 = $first->firstWhere('finding_code', 'R01');
        $this->assertNotNull($r01);
        $this->assertSame($block->id, $r01->document_block_id);
        $this->assertSame(FindingSourceType::RuleEngine, $r01->source_type);
        $this->assertSame(FindingCategory::Format, $r01->category);
        $this->assertFalse($r01->is_ai_indicator);
        $this->assertTrue($r01->include_in_pdf_default);
        $this->assertSame('BAB-I / BAB1-A / P001', $r01->locationLabel());

        /** @var Finding $r02 */
        $r02 = $first->firstWhere('finding_code', 'R02');
        $this->assertNotNull($r02);
        $this->assertSame(FindingCategory::ManualNote, $r02->category);
        $this->assertSame('Lokasi belum dapat dipastikan', $r02->locationLabel());

        /** @var Finding $ai01 */
        $ai01 = $first->firstWhere('finding_code', 'AI01');
        $this->assertNotNull($ai01);
        $this->assertSame(FindingSourceType::AiHeuristic, $ai01->source_type);
        $this->assertSame(FindingCategory::AiIndicator, $ai01->category);
        $this->assertSame(InspectionRuleSeverity::Info, $ai01->severity);
        $this->assertTrue($ai01->is_ai_indicator);
        $this->assertTrue($ai01->include_in_pdf_default);

        $this->expectException(LogicException::class);
        $r01->update(['finding_code' => 'R99']);
    }

    public function test_pdf_generator_creates_append_only_automatic_and_admin_updated_reports(): void
    {
        Storage::fake('private');

        $admin = User::factory()->create();
        $juknis = $this->createDraftJuknis($admin);
        [$version, $run, $block] = $this->createSubmissionRunAndBlock($juknis);

        $r01 = Finding::query()->create([
            'inspection_run_id' => $run->id,
            'document_block_id' => $block->id,
            'finding_code' => 'R01',
            'source_type' => FindingSourceType::RuleEngine,
            'category' => FindingCategory::Format,
            'severity' => InspectionRuleSeverity::Critical,
            'is_ai_indicator' => false,
            'include_in_pdf_default' => true,
            'section_code' => 'BAB-I',
            'subsection_code' => 'BAB1-A',
            'paragraph_code' => 'P001',
            'quote_text' => '<script>alert("xss")</script> Kutipan uji.',
            'original_text' => '<script>alert("xss")</script> Kutipan uji.',
            'explanation' => 'Format tidak sesuai <img src=x onerror=alert(1)>.',
            'suggestion' => 'Perbaiki format sesuai juknis.',
        ]);

        $ai01 = Finding::query()->create([
            'inspection_run_id' => $run->id,
            'document_block_id' => $block->id,
            'finding_code' => 'AI01',
            'source_type' => FindingSourceType::AiHeuristic,
            'category' => FindingCategory::AiIndicator,
            'severity' => InspectionRuleSeverity::Info,
            'is_ai_indicator' => true,
            'include_in_pdf_default' => false, // Simulasi data run lama sebelum revisi D-018
            'section_code' => 'BAB-I',
            'quote_text' => 'Kalimat pola berulang.',
            'explanation' => 'Perlu verifikasi manual bersama siswa.',
        ]);

        $comment = AdminComment::query()->create([
            'report_version_id' => $version->id,
            'finding_id' => $ai01->id,
            'user_id' => $admin->id,
            'comment_type' => AdminCommentType::AiReview,
            'comment_text' => 'Mohon jelaskan sumber referensi paragraf ini.',
            'include_in_pdf' => true,
        ]);

        $generator = new PdfReportGenerator();

        $autoPdf = $generator->generateAutomatic($run);
        $this->assertSame(1, $autoPdf->report_number);
        $this->assertSame(PdfReportType::Automatic, $autoPdf->report_type);
        $this->assertSame(PdfReportStatus::Completed, $autoPdf->status);
        $this->assertTrue($autoPdf->includes_ai_indicators);
        $this->assertSame([$r01->id, $ai01->id], $autoPdf->findings->pluck('id')->all());
        $this->assertCount(0, $autoPdf->comments);
        Storage::disk('private')->assertExists($autoPdf->pdf_path);
        $autoBytes = Storage::disk('private')->get($autoPdf->pdf_path);
        $this->assertStringStartsWith('%PDF-', $autoBytes);

        // Pastikan nomor referensi tampil, indikasi AI berlabel netral muncul, dan karakter HTML berbahaya ter-escape
        $renderedHtml = view('pdf.inspection-report', [
            'report' => $autoPdf,
            'run' => $run,
            'version' => $version,
            'submission' => $run->reportVersion->submission,
            'juknis' => $juknis,
            'ruleResults' => collect(),
            'ruleTitlesByCode' => [],
            'regularFindings' => collect([$r01]),
            'aiFindings' => collect([$ai01]),
            'comments' => collect(),
            'counts' => [
                'red' => 1,
                'yellow' => 0,
                'neutral' => 0,
                'ai' => 1,
                'comments' => 0,
                'rules_total' => 0,
                'rules_passed' => 0,
                'rules_finding' => 0,
                'rules_review' => 0,
                'rules_other' => 0,
            ],
        ])->render();
        $this->assertStringContainsString($run->reportVersion->submission->reference_number, $renderedHtml);
        $this->assertStringContainsString('bukan bukti pasti', $renderedHtml);
        $this->assertStringContainsString('Kalimat pola berulang.', $renderedHtml);
        $this->assertStringNotContainsString('<script>alert("xss")</script>', $renderedHtml);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $renderedHtml);

        $adminPdf = $generator->generateAdminUpdated(
            run: $run,
            selectedFindingIds: [$r01->id, $ai01->id], // Wajib diabaikan karena PDF tambahan khusus komentar
            selectedCommentIds: [$comment->id],
            generatedBy: $admin,
        );
        $this->assertSame(2, $adminPdf->report_number);
        $this->assertSame(PdfReportType::AdminUpdated, $adminPdf->report_type);
        $this->assertSame(PdfReportStatus::Completed, $adminPdf->status);
        $this->assertFalse($adminPdf->includes_ai_indicators);
        $this->assertCount(0, $adminPdf->findings);
        $this->assertSame([$comment->id], $adminPdf->comments->pluck('id')->all());
        Storage::disk('private')->assertExists($adminPdf->pdf_path);
        $this->assertNotSame($autoPdf->pdf_path, $adminPdf->pdf_path);

        $adminRenderedHtml = view('pdf.inspection-report', [
            'report' => $adminPdf,
            'run' => $run,
            'version' => $version,
            'submission' => $run->reportVersion->submission,
            'juknis' => $juknis,
            'ruleResults' => collect(),
            'ruleTitlesByCode' => [],
            'regularFindings' => collect(),
            'aiFindings' => collect(),
            'comments' => collect([$comment->load('finding')]),
            'counts' => [
                'red' => 0,
                'yellow' => 0,
                'neutral' => 0,
                'ai' => 0,
                'comments' => 1,
                'rules_total' => 0,
                'rules_passed' => 0,
                'rules_finding' => 0,
                'rules_review' => 0,
                'rules_other' => 0,
            ],
        ])->render();
        $this->assertStringContainsString('Mohon jelaskan sumber referensi paragraf ini.', $adminRenderedHtml);
        $this->assertStringNotContainsString('Daftar Temuan Pemeriksaan Terkonfirmasi', $adminRenderedHtml);

        // Pastikan PDF #1 dan snapshot-nya tidak berubah
        $autoFresh = $autoPdf->fresh(['findings', 'comments']);
        $this->assertTrue($autoFresh->includes_ai_indicators);
        $this->assertSame([$r01->id, $ai01->id], $autoFresh->findings->pluck('id')->all());
        $this->assertCount(0, $autoFresh->comments);

        $this->expectException(LogicException::class);
        $autoPdf->update(['pdf_path' => 'pdf-reports/overwrite.pdf']);
    }

    private function createDraftJuknis(User $admin): JuknisVersion
    {
        return JuknisVersion::query()->create([
            'version_number' => 'JUKNIS-TEST-'.Str::upper(Str::random(4)),
            'title' => 'Pedoman Uji PKL',
            'source_filename' => 'pedoman.pdf',
            'storage_disk' => 'private',
            'document_path' => 'juknis/pedoman.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'sha256' => hash('sha256', 'pedoman'),
            'status' => JuknisVersionStatus::Draft,
            'uploaded_by' => $admin->id,
        ]);
    }

    /**
     * @return array{0: ReportVersion, 1: InspectionRun, 2: DocumentBlock}
     */
    private function createSubmissionRunAndBlock(JuknisVersion $juknis): array
    {
        $submission = Submission::query()->create([
            'reference_number' => 'PKL-2026-'.Str::upper(Str::random(8)),
            'access_token_hash' => hash('sha256', Str::random(32)),
            'juknis_version_id' => $juknis->id,
            'student_name' => 'Siswa Uji',
            'class_name' => 'XII RPL 1',
            'nis' => '20260001',
            'internship_place' => 'PT Uji Sistem',
            'whatsapp' => '081234567890',
            'status' => SubmissionStatus::Active,
        ]);

        $version = ReportVersion::query()->create([
            'submission_id' => $submission->id,
            'version_number' => 1,
            'source_filename' => 'laporan-v1.docx',
            'storage_disk' => 'private',
            'docx_path' => 'submissions/laporan-v1.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'file_size_bytes' => 2048,
            'sha256' => hash('sha256', 'laporan-v1'),
            'processing_status' => ReportProcessingStatus::Completed,
            'uploaded_at' => now(),
        ]);

        $run = InspectionRun::query()->create([
            'report_version_id' => $version->id,
            'juknis_version_id' => $juknis->id,
            'run_number' => 1,
            'status' => InspectionRunStatus::Completed,
            'engine_version' => 'phase7-language-content-v1',
            'rule_set_hash' => hash('sha256', 'rules'),
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        $block = DocumentBlock::query()->create([
            'report_version_id' => $version->id,
            'block_order' => 1,
            'block_type' => DocumentBlockType::Paragraph,
            'section_code' => 'BAB-I',
            'section_title' => 'PENDAHULUAN',
            'subsection_code' => 'BAB1-A',
            'subsection_title' => 'Latar Belakang',
            'paragraph_code' => 'P001',
            'text_content' => 'Paragraf uji dengan font berbeda.',
        ]);

        return [$version, $run, $block];
    }
}