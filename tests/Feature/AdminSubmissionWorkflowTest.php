<?php

namespace Tests\Feature;

use App\Domain\Inspection\ReportInspectionPipeline;
use App\Domain\Submissions\SubmissionService;
use App\Enums\AdminCommentType;
use App\Enums\AdminNotificationType;
use App\Enums\FindingCategory;
use App\Enums\FindingSourceType;
use App\Enums\InspectionRuleSeverity;
use App\Enums\InspectionRunStatus;
use App\Enums\JuknisVersionStatus;
use App\Enums\PdfReportStatus;
use App\Enums\PdfReportType;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Models\AdminComment;
use App\Models\AdminNotification;
use App\Models\Finding;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\PdfReport;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class AdminSubmissionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_submission_routes_require_authentication(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin);
        $submission = $this->createSubmission($juknis);
        $version = $this->createReportVersion($submission, 1, ReportProcessingStatus::Completed);
        $run = $this->createRun($version, $juknis, 1, InspectionRunStatus::Completed);
        $pdf = $this->createPdfReport($run, 1, PdfReportType::Automatic, PdfReportStatus::Completed, 'pdf-reports/guest.pdf');

        $this->post(route('admin.submissions.comments.store', [$submission, $version]), [])
            ->assertRedirect(route('admin.login'));

        $this->post(route('admin.submissions.runs.pdf.store', [$submission, $version, $run]), [])
            ->assertRedirect(route('admin.login'));

        $this->get(route('admin.submissions.runs.pdf.download', [$submission, $version, $run, $pdf]))
            ->assertRedirect(route('admin.login'));

        $this->delete(route('admin.submissions.destroy', $submission), [])
            ->assertRedirect(route('admin.login'));
    }

    public function test_detail_view_separates_findings_and_ai_indicators_with_safe_defaults_and_xss_escaping(): void
    {
        Storage::fake('private');

        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin);
        $submission = $this->createSubmission($juknis);
        $version = $this->createReportVersion($submission, 1, ReportProcessingStatus::Completed);
        $run = $this->createRun($version, $juknis, 1, InspectionRunStatus::Completed);

        $regularFinding = $this->createFinding(
            run: $run,
            code: 'FMT-001',
            category: FindingCategory::Format,
            severity: InspectionRuleSeverity::High,
            isAiIndicator: false,
            includeInPdfDefault: true,
            quoteText: '<script>alert("quote")</script>',
            explanation: '<b>Alasan uji format</b>',
            suggestion: '<img src=x onerror=alert(1)>',
        );

        $aiFinding = $this->createFinding(
            run: $run,
            code: 'AI-001',
            category: FindingCategory::AiIndicator,
            severity: InspectionRuleSeverity::Info,
            isAiIndicator: true,
            includeInPdfDefault: false,
            quoteText: 'Kalimat pola berulang untuk uji AI',
            explanation: 'Sinyal heuristik uji AI.',
            suggestion: 'Konfirmasi pemahaman siswa.',
        );

        AdminComment::query()->create([
            'report_version_id' => $version->id,
            'finding_id' => $regularFinding->id,
            'user_id' => $admin->id,
            'comment_type' => AdminCommentType::FindingNote,
            'comment_text' => '<script>alert("comment")</script>',
            'include_in_pdf' => true,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.submissions.show', $submission))
            ->assertOk()
            ->assertSee('Hasil Pemeriksaan')
            ->assertSee('Indikasi AI')
            ->assertSee('Komentar Pembimbing')
            ->assertSee('Dokumen')
            ->assertSee('FMT-001')
            ->assertSee('AI-001')
            ->assertSee('bukan bukti atau tuduhan', false)
            ->assertSee('ikut disertakan pada bagian terpisah di PDF otomatis awal', false)
            ->assertSee('khusus berisi komentar pembimbing', false)
            ->assertSee('Hapus Pengajuan Permanen')
            ->assertDontSee('akan tampil pada daftar versi ini')
            ->assertDontSee('<script>alert("quote")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;quote&quot;)&lt;/script&gt;', false)
            ->assertDontSee('<b>Alasan uji format</b>', false)
            ->assertSee('&lt;b&gt;Alasan uji format&lt;/b&gt;', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertDontSee('<script>alert("comment")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;comment&quot;)&lt;/script&gt;', false);

        $html = $response->getContent();
        $this->assertIsString($html);

        // PDF tambahan khusus komentar: tidak ada pilihan finding_ids[], komentar tercentang default
        $this->assertDoesNotMatchRegularExpression('/name="finding_ids\[\]"/', $html);
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="comment_ids\[\]"[^>]*checked[^>]*>/s',
            $html
        );
    }

    public function test_admin_comments_validation_scoping_and_creation(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin);

        $subA = $this->createSubmission($juknis);
        $versionA = $this->createReportVersion($subA, 1, ReportProcessingStatus::Completed);
        $runA = $this->createRun($versionA, $juknis, 1, InspectionRunStatus::Completed);
        $regularA = $this->createFinding($runA, 'FMT-001', FindingCategory::Format, InspectionRuleSeverity::High, false, true);
        $aiA = $this->createFinding($runA, 'AI-001', FindingCategory::AiIndicator, InspectionRuleSeverity::Info, true, false);

        $subB = $this->createSubmission($juknis);
        $versionB = $this->createReportVersion($subB, 1, ReportProcessingStatus::Completed);
        $runB = $this->createRun($versionB, $juknis, 1, InspectionRunStatus::Completed);
        $regularB = $this->createFinding($runB, 'LNG-001', FindingCategory::Language, InspectionRuleSeverity::Low, false, true);

        // Cross-submission route binding harus 404
        $this->actingAs($admin)
            ->post(route('admin.submissions.comments.store', [$subA, $versionB]), [
                'comment_type' => AdminCommentType::General->value,
                'comment_text' => 'Tidak boleh lintas pengajuan.',
            ])
            ->assertNotFound();

        // Komentar umum tidak boleh ditautkan ke temuan
        $this->actingAs($admin)
            ->post(route('admin.submissions.comments.store', [$subA, $versionA]), [
                'comment_type' => AdminCommentType::General->value,
                'finding_id' => $regularA->id,
                'comment_text' => 'Uji salah tautan.',
            ])
            ->assertSessionHasErrors('finding_id');

        // Catatan temuan wajib memilih temuan terkonfirmasi
        $this->actingAs($admin)
            ->post(route('admin.submissions.comments.store', [$subA, $versionA]), [
                'comment_type' => AdminCommentType::FindingNote->value,
                'comment_text' => 'Tanpa finding id.',
            ])
            ->assertSessionHasErrors('finding_id');

        // Catatan temuan tidak boleh menunjuk indikasi AI
        $this->actingAs($admin)
            ->post(route('admin.submissions.comments.store', [$subA, $versionA]), [
                'comment_type' => AdminCommentType::FindingNote->value,
                'finding_id' => $aiA->id,
                'comment_text' => 'Salah kategori temuan.',
            ])
            ->assertSessionHasErrors('finding_id');

        // Tinjauan AI tidak boleh menunjuk temuan reguler
        $this->actingAs($admin)
            ->post(route('admin.submissions.comments.store', [$subA, $versionA]), [
                'comment_type' => AdminCommentType::AiReview->value,
                'finding_id' => $regularA->id,
                'comment_text' => 'Salah kategori AI.',
            ])
            ->assertSessionHasErrors('finding_id');

        // Tidak boleh menautkan temuan milik pengajuan lain
        $this->actingAs($admin)
            ->post(route('admin.submissions.comments.store', [$subA, $versionA]), [
                'comment_type' => AdminCommentType::FindingNote->value,
                'finding_id' => $regularB->id,
                'comment_text' => 'Temuan lintas pengajuan.',
            ])
            ->assertSessionHasErrors('finding_id');

        // Valid: general, finding_note, dan ai_review (dengan maupun tanpa tautan)
        $this->actingAs($admin)
            ->post(route('admin.submissions.comments.store', [$subA, $versionA]), [
                'comment_type' => AdminCommentType::General->value,
                'comment_text' => 'Arahan umum perbaikan sistematika bab.',
                'include_in_pdf' => '1',
            ])
            ->assertRedirect(route('admin.submissions.show', $subA))
            ->assertSessionHas('status', 'Catatan pembimbing berhasil ditambahkan pada V1.');

        $this->actingAs($admin)
            ->post(route('admin.submissions.comments.store', [$subA, $versionA]), [
                'comment_type' => AdminCommentType::FindingNote->value,
                'finding_id' => $regularA->id,
                'comment_text' => 'Perbaiki margin kiri menjadi 4 cm.',
                'include_in_pdf' => '1',
            ])
            ->assertRedirect(route('admin.submissions.show', $subA));

        $this->actingAs($admin)
            ->post(route('admin.submissions.comments.store', [$subA, $versionA]), [
                'comment_type' => AdminCommentType::AiReview->value,
                'finding_id' => $aiA->id,
                'comment_text' => 'Diskusikan bagian ini saat bimbingan tatap muka.',
                'include_in_pdf' => '0',
            ])
            ->assertRedirect(route('admin.submissions.show', $subA));

        $this->actingAs($admin)
            ->post(route('admin.submissions.comments.store', [$subA, $versionA]), [
                'comment_type' => AdminCommentType::AiReview->value,
                'comment_text' => 'Tinjauan umum gaya bahasa laporan.',
            ])
            ->assertRedirect(route('admin.submissions.show', $subA));

        $this->assertDatabaseCount('admin_comments', 4);
        $this->assertDatabaseHas('admin_comments', [
            'report_version_id' => $versionA->id,
            'finding_id' => $aiA->id,
            'user_id' => $admin->id,
            'comment_type' => AdminCommentType::AiReview->value,
            'include_in_pdf' => false,
        ]);
    }

    public function test_admin_updated_pdf_generation_is_append_only_scoped_and_downloadable(): void
    {
        Storage::fake('private');

        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin);

        $subA = $this->createSubmission($juknis);
        $versionA = $this->createReportVersion($subA, 1, ReportProcessingStatus::Completed);
        $runA = $this->createRun($versionA, $juknis, 1, InspectionRunStatus::Completed);
        $queuedRun = $this->createRun($versionA, $juknis, 2, InspectionRunStatus::Queued);

        $regularA = $this->createFinding($runA, 'FMT-001', FindingCategory::Format, InspectionRuleSeverity::High, false, true);
        $aiA = $this->createFinding($runA, 'AI-001', FindingCategory::AiIndicator, InspectionRuleSeverity::Info, true, false);
        $commentA = AdminComment::query()->create([
            'report_version_id' => $versionA->id,
            'finding_id' => $regularA->id,
            'user_id' => $admin->id,
            'comment_type' => AdminCommentType::FindingNote,
            'comment_text' => 'Mohon sesuaikan ukuran huruf.',
            'include_in_pdf' => true,
        ]);

        // PDF otomatis awal #1 (tidak memuat indikasi AI)
        Storage::disk('private')->put("pdf-reports/run-{$runA->id}/auto.pdf", '%PDF-1.4 auto');
        $autoPdf = $this->createPdfReport(
            run: $runA,
            reportNumber: 1,
            type: PdfReportType::Automatic,
            status: PdfReportStatus::Completed,
            pdfPath: "pdf-reports/run-{$runA->id}/auto.pdf",
            includesAi: false,
        );

        // PDF gagal (tidak boleh bisa diunduh)
        $failedPdf = $this->createPdfReport(
            run: $runA,
            reportNumber: 2,
            type: PdfReportType::AdminUpdated,
            status: PdfReportStatus::Failed,
            pdfPath: null,
            includesAi: false,
        );

        $subB = $this->createSubmission($juknis);
        $versionB = $this->createReportVersion($subB, 1, ReportProcessingStatus::Completed);
        $runB = $this->createRun($versionB, $juknis, 1, InspectionRunStatus::Completed);
        $regularB = $this->createFinding($runB, 'LNG-009', FindingCategory::Language, InspectionRuleSeverity::Low, false, true);
        $commentB = AdminComment::query()->create([
            'report_version_id' => $versionB->id,
            'user_id' => $admin->id,
            'comment_type' => AdminCommentType::General,
            'comment_text' => 'Komentar milik pengajuan B.',
            'include_in_pdf' => true,
        ]);

        // Minimal satu temuan atau komentar
        // Wajib memilih minimal satu komentar pembimbing
        $this->actingAs($admin)
            ->post(route('admin.submissions.runs.pdf.store', [$subA, $versionA, $runA]), [
                'finding_ids' => [],
                'comment_ids' => [],
            ])
            ->assertSessionHasErrors('comment_ids');

        // Pengiriman finding_ids saja tanpa komentar harus ditolak
        $this->actingAs($admin)
            ->post(route('admin.submissions.runs.pdf.store', [$subA, $versionA, $runA]), [
                'finding_ids' => [$regularB->id],
            ])
            ->assertSessionHasErrors('comment_ids');

        // Tolak komentar lintas pengajuan
        $this->actingAs($admin)
            ->post(route('admin.submissions.runs.pdf.store', [$subA, $versionA, $runA]), [
                'comment_ids' => [$commentB->id],
            ])
            ->assertSessionHasErrors('comment_ids');

        // Pengiriman finding_ids saja ke run yang belum selesai juga ditolak karena tanpa komentar
        $this->actingAs($admin)
            ->post(route('admin.submissions.runs.pdf.store', [$subA, $versionA, $queuedRun]), [
                'finding_ids' => [$regularA->id],
            ])
            ->assertSessionHasErrors('comment_ids');

        // Run belum selesai ditolak oleh controller (pakai komentar milik versi yang sama agar lolos scoping)
        $this->actingAs($admin)
            ->post(route('admin.submissions.runs.pdf.store', [$subA, $versionA, $queuedRun]), [
                'comment_ids' => [$commentA->id],
            ])
            ->assertRedirect(route('admin.submissions.show', $subA))
            ->assertSessionHas('error', 'PDF tambahan hanya dapat dibuat dari hasil pemeriksaan yang sudah berstatus selesai.');

        // Buat PDF #3 dengan finding_ids + comment_ids: finding_ids wajib diabaikan (khusus komentar)
        $this->actingAs($admin)
            ->post(route('admin.submissions.runs.pdf.store', [$subA, $versionA, $runA]), [
                'finding_ids' => [$regularA->id, $aiA->id],
                'comment_ids' => [$commentA->id],
            ])
            ->assertRedirect(route('admin.submissions.show', $subA))
            ->assertSessionHas('status', 'PDF #3 (komentar pembimbing) untuk V1 berhasil dibuat.');

        // Buat PDF #4 hanya dengan komentar pembimbing
        $this->actingAs($admin)
            ->post(route('admin.submissions.runs.pdf.store', [$subA, $versionA, $runA]), [
                'comment_ids' => [$commentA->id],
            ])
            ->assertRedirect(route('admin.submissions.show', $subA))
            ->assertSessionHas('status', 'PDF #4 (komentar pembimbing) untuk V1 berhasil dibuat.');

        $commentPdf = PdfReport::query()
            ->where('inspection_run_id', $runA->id)
            ->where('report_number', 3)
            ->firstOrFail();
        $commentPdfTwo = PdfReport::query()
            ->where('inspection_run_id', $runA->id)
            ->where('report_number', 4)
            ->firstOrFail();

        // PDF #1 otomatis tidak tersentuh
        $autoPdf->refresh();
        $this->assertFalse($autoPdf->includes_ai_indicators);
        $this->assertSame(PdfReportType::Automatic, $autoPdf->report_type);

        // Metadata PDF tambahan akurat (khusus komentar, tanpa temuan / indikasi AI)
        $this->assertFalse($commentPdf->includes_ai_indicators);
        $this->assertSame(PdfReportStatus::Completed, $commentPdf->status);
        $this->assertSame($admin->id, $commentPdf->generated_by);
        $this->assertNotNull($commentPdf->pdf_path);
        Storage::disk('private')->assertExists($commentPdf->pdf_path);
        $this->assertCount(0, $commentPdf->findings);
        $this->assertCount(1, $commentPdf->comments);

        $this->assertFalse($commentPdfTwo->includes_ai_indicators);
        $this->assertSame(PdfReportStatus::Completed, $commentPdfTwo->status);
        Storage::disk('private')->assertExists($commentPdfTwo->pdf_path);
        $this->assertCount(0, $commentPdfTwo->findings);
        $this->assertCount(1, $commentPdfTwo->comments);

        // Unduh PDF valid
        $download = $this->actingAs($admin)
            ->get(route('admin.submissions.runs.pdf.download', [$subA, $versionA, $runA, $commentPdf]))
            ->assertOk();

        $this->assertStringContainsString('application/pdf', (string) $download->headers->get('Content-Type'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        $this->assertStringStartsWith('%PDF', $download->streamedContent());

        // Unduh lintas pengajuan & PDF gagal harus 404
        $this->actingAs($admin)
            ->get(route('admin.submissions.runs.pdf.download', [$subB, $versionB, $runB, $commentPdf]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('admin.submissions.runs.pdf.download', [$subA, $versionA, $runA, $failedPdf]))
            ->assertNotFound();
    }

    public function test_deleting_submission_guard_blocks_pipeline_and_allows_retryable_cleanup(): void
    {
        Storage::fake('private');

        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin);

        $submission = $this->createSubmission($juknis);
        $version = $this->createReportVersion($submission, 1, ReportProcessingStatus::Queued);
        $badPath = 'submissions/../blocked.docx';
        DB::table('report_versions')->where('id', $version->id)->update(['docx_path' => $badPath]);
        $run = $this->createRun($version, $juknis, 1, InspectionRunStatus::Queued);

        // Konfirmasi nomor referensi salah ditolak
        $this->actingAs($admin)
            ->delete(route('admin.submissions.destroy', $submission), [
                'confirm_reference' => 'SALAH-REF',
            ])
            ->assertSessionHasErrors('confirm_reference');

        $this->assertSame(SubmissionStatus::Active, $submission->fresh()?->status);

        // Penghapusan dengan path tidak valid menahan status di deleting agar dapat dicoba ulang
        $this->actingAs($admin)
            ->delete(route('admin.submissions.destroy', $submission), [
                'confirm_reference' => $submission->reference_number,
            ])
            ->assertRedirect(route('admin.submissions.show', $submission))
            ->assertSessionHas('error', 'Sebagian file privat gagal dihapus sehingga pengajuan tetap berstatus Sedang Dihapus. Periksa izin penyimpanan lalu coba hapus kembali.');

        $submission->refresh();
        $this->assertSame(SubmissionStatus::Deleting, $submission->status);

        // Pipeline, komentar, PDF, dan approve langsung diblokir saat status deleting
        $pipeline = app(ReportInspectionPipeline::class);
        $processResult = $pipeline->processRun($run->id, ignoreBackoff: true);
        $this->assertSame('skipped', $processResult->outcome);
        $this->assertSame(InspectionRunStatus::Queued, $run->fresh()?->status);

        $this->expectException(LogicException::class);
        try {
            $pipeline->enqueue($version->fresh(), forceNewRun: true);
        } finally {
            $this->actingAs($admin)
                ->post(route('admin.submissions.comments.store', [$submission, $version]), [
                    'comment_type' => AdminCommentType::General->value,
                    'comment_text' => 'Harus ditolak karena deleting.',
                ])
                ->assertRedirect(route('admin.submissions.show', $submission))
                ->assertSessionHas('error');

            

            $this->actingAs($admin)
                ->post(route('admin.submissions.runs.pdf.store', [$submission, $version, $run]), [
                    'comment_ids' => [999999],
                ])
                ->assertSessionHasErrors('comment_ids');

            // Retry hapus setelah path diperbaiki harus berhasil membersihkan record
            $fixedPath = 'submissions/fixed-retry.docx';
            Storage::disk('private')->put($fixedPath, 'dummy docx');
            DB::table('report_versions')->where('id', $version->id)->update(['docx_path' => $fixedPath]);

            $result = app(SubmissionService::class)->deleteSubmission($submission, $admin);
            $this->assertSame(1, $result['versions_deleted']);
            $this->assertSame(1, $result['files_deleted']);
            $this->assertDatabaseMissing('submissions', ['id' => $submission->id]);
            Storage::disk('private')->assertMissing($fixedPath);
        }
    }

    public function test_permanent_delete_cleans_private_files_and_child_rows_without_touching_others(): void
    {
        Storage::fake('private');

        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin);

        // Pengajuan target hapus (V1 + V2 + PDF + Finding + Comment + Notification)
        $subA = $this->createSubmission($juknis);
        $v1 = $this->createReportVersion($subA, 1, ReportProcessingStatus::Completed);
        $v2 = $this->createReportVersion($subA, 2, ReportProcessingStatus::Completed);
        Storage::disk('private')->put($v1->docx_path, 'docx v1');
        Storage::disk('private')->put($v2->docx_path, 'docx v2');

        $run1 = $this->createRun($v1, $juknis, 1, InspectionRunStatus::Completed);
        $finding1 = $this->createFinding($run1, 'FMT-001', FindingCategory::Format, InspectionRuleSeverity::High, false, true);
        $comment1 = AdminComment::query()->create([
            'report_version_id' => $v1->id,
            'finding_id' => $finding1->id,
            'user_id' => $admin->id,
            'comment_type' => AdminCommentType::FindingNote,
            'comment_text' => 'Catatan pada pengajuan A.',
            'include_in_pdf' => true,
        ]);

        $pdfPath = "pdf-reports/run-{$run1->id}/report-1.pdf";
        Storage::disk('private')->put($pdfPath, '%PDF-1.4 delete me');
        $pdf1 = $this->createPdfReport($run1, 1, PdfReportType::Automatic, PdfReportStatus::Completed, $pdfPath);
        $pdf1->findings()->attach($finding1->id, ['created_at' => now()]);
        $pdf1->comments()->attach($comment1->id, ['created_at' => now()]);

        $notifA = AdminNotification::query()->create([
            'user_id' => $admin->id,
            'submission_id' => $subA->id,
            'report_version_id' => $v1->id,
            'notification_type' => AdminNotificationType::NewSubmission,
            'title' => 'Notif A',
            'message' => 'Akan ikut terhapus.',
        ]);

        // Pengajuan lain (harus tetap utuh)
        $subB = $this->createSubmission($juknis);
        $vB = $this->createReportVersion($subB, 1, ReportProcessingStatus::Completed);
        Storage::disk('private')->put($vB->docx_path, 'docx b');
        $notifB = AdminNotification::query()->create([
            'user_id' => $admin->id,
            'submission_id' => $subB->id,
            'report_version_id' => $vB->id,
            'notification_type' => AdminNotificationType::NewSubmission,
            'title' => 'Notif B',
            'message' => 'Harus tetap ada.',
        ]);

        // Notifikasi umum tanpa pengajuan (harus tetap utuh)
        $notifSystem = AdminNotification::query()->create([
            'user_id' => $admin->id,
            'submission_id' => null,
            'report_version_id' => null,
            'notification_type' => AdminNotificationType::InspectionFailed,
            'title' => 'Notif Sistem',
            'message' => 'Tidak terikat pengajuan.',
        ]);

        // Hapus dengan huruf kecil untuk menguji normalisasi konfirmasi referensi
        $this->actingAs($admin)
            ->delete(route('admin.submissions.destroy', $subA), [
                'confirm_reference' => strtolower($subA->reference_number),
            ])
            ->assertRedirect(route('admin.submissions.index'))
            ->assertSessionHas(
                'status',
                "Pengajuan {$subA->reference_number} berhasil dihapus permanen (2 versi laporan, 3 file privat dibersihkan)."
            );

        // Semua data & file pengajuan A terhapus
        $this->assertDatabaseMissing('submissions', ['id' => $subA->id]);
        $this->assertDatabaseMissing('report_versions', ['id' => $v1->id]);
        $this->assertDatabaseMissing('report_versions', ['id' => $v2->id]);
        $this->assertDatabaseMissing('inspection_runs', ['id' => $run1->id]);
        $this->assertDatabaseMissing('findings', ['id' => $finding1->id]);
        $this->assertDatabaseMissing('admin_comments', ['id' => $comment1->id]);
        $this->assertDatabaseMissing('pdf_reports', ['id' => $pdf1->id]);
        $this->assertDatabaseMissing('pdf_report_findings', ['pdf_report_id' => $pdf1->id]);
        $this->assertDatabaseMissing('pdf_report_comments', ['pdf_report_id' => $pdf1->id]);
        $this->assertDatabaseMissing('admin_notifications', ['id' => $notifA->id]);

        Storage::disk('private')->assertMissing($v1->docx_path);
        Storage::disk('private')->assertMissing($v2->docx_path);
        Storage::disk('private')->assertMissing($pdfPath);

        // Data pengajuan B, notifikasi sistem, juknis, dan user tetap utuh
        $this->assertDatabaseHas('submissions', ['id' => $subB->id]);
        $this->assertDatabaseHas('report_versions', ['id' => $vB->id]);
        $this->assertDatabaseHas('admin_notifications', ['id' => $notifB->id]);
        $this->assertDatabaseHas('admin_notifications', ['id' => $notifSystem->id]);
        $this->assertDatabaseHas('juknis_versions', ['id' => $juknis->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        Storage::disk('private')->assertExists($vB->docx_path);
    }

    private function createJuknis(User $admin): JuknisVersion
    {
        return JuknisVersion::query()->create([
            'version_number' => 'JUKNIS-'.Str::upper(Str::random(5)),
            'title' => 'Pedoman Uji Alur Pengajuan',
            'source_filename' => 'pedoman.pdf',
            'storage_disk' => 'private',
            'document_path' => 'juknis/pedoman.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'sha256' => hash('sha256', Str::random(16)),
            'status' => JuknisVersionStatus::Active,
            'uploaded_by' => $admin->id,
            'published_at' => now(),
        ]);
    }

    private function createSubmission(JuknisVersion $juknis): Submission
    {
        return Submission::query()->create([
            'reference_number' => 'PKL-2026-'.Str::upper(Str::random(8)),
            'access_token_hash' => hash('sha256', Str::random(32)),
            'juknis_version_id' => $juknis->id,
            'student_name' => 'Siswa Uji Alur',
            'class_name' => 'XII TKJ 1',
            'nis' => (string) random_int(10000000, 99999999),
            'internship_place' => 'PT Uji Alur',
            'whatsapp' => '081234567890',
            'status' => SubmissionStatus::Active,
        ]);
    }

    private function createReportVersion(
        Submission $submission,
        int $versionNumber,
        ReportProcessingStatus $status,
    ): ReportVersion {
        return ReportVersion::query()->create([
            'submission_id' => $submission->id,
            'version_number' => $versionNumber,
            'source_filename' => "laporan-v{$versionNumber}.docx",
            'storage_disk' => 'private',
            'docx_path' => 'submissions/'.Str::uuid().'.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'file_size_bytes' => 1024,
            'sha256' => hash('sha256', Str::random(16)),
            'processing_status' => $status,
            'uploaded_at' => now(),
        ]);
    }

    private function createRun(
        ReportVersion $version,
        JuknisVersion $juknis,
        int $runNumber,
        InspectionRunStatus $status,
    ): InspectionRun {
        return InspectionRun::query()->create([
            'report_version_id' => $version->id,
            'juknis_version_id' => $juknis->id,
            'run_number' => $runNumber,
            'status' => $status,
            'engine_version' => 'phase10e-test-v1',
            'rule_set_hash' => hash('sha256', 'rules'),
            'started_at' => $status === InspectionRunStatus::Queued ? null : now(),
            'finished_at' => $status->isTerminal() ? now() : null,
        ]);
    }

    private function createFinding(
        InspectionRun $run,
        string $code,
        FindingCategory $category,
        InspectionRuleSeverity $severity,
        bool $isAiIndicator,
        bool $includeInPdfDefault,
        ?string $quoteText = null,
        ?string $explanation = null,
        ?string $suggestion = null,
    ): Finding {
        return Finding::query()->create([
            'inspection_run_id' => $run->id,
            'finding_code' => $code,
            'source_type' => $isAiIndicator ? FindingSourceType::AiHeuristic : FindingSourceType::RuleEngine,
            'category' => $category,
            'severity' => $severity,
            'is_ai_indicator' => $isAiIndicator,
            'include_in_pdf_default' => $includeInPdfDefault,
            'section_code' => 'BAB-I',
            'quote_text' => $quoteText ?? "Kutipan uji {$code}",
            'explanation' => $explanation ?? "Temuan uji {$code}",
            'suggestion' => $suggestion ?? "Saran uji {$code}",
        ]);
    }

    private function createPdfReport(
        InspectionRun $run,
        int $reportNumber,
        PdfReportType $type,
        PdfReportStatus $status,
        ?string $pdfPath,
        bool $includesAi = false,
    ): PdfReport {
        return PdfReport::query()->create([
            'inspection_run_id' => $run->id,
            'report_number' => $reportNumber,
            'report_type' => $type,
            'status' => $status,
            'storage_disk' => 'private',
            'pdf_path' => $pdfPath,
            'file_size_bytes' => $pdfPath !== null ? 128 : 0,
            'includes_ai_indicators' => $includesAi,
            'generated_at' => $status === PdfReportStatus::Completed ? now() : null,
            'generation_error' => $status === PdfReportStatus::Failed ? 'Simulasi gagal PDF.' : null,
        ]);
    }
}