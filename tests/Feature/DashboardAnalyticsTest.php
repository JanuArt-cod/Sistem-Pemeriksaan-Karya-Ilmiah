<?php

namespace Tests\Feature;

use App\Domain\Dashboard\DashboardAnalyticsService;
use App\Enums\AdminNotificationType;
use App\Enums\FindingCategory;
use App\Enums\FindingSourceType;
use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleSeverity;
use App\Enums\InspectionRunStatus;
use App\Enums\JuknisVersionStatus;
use App\Enums\PdfReportStatus;
use App\Enums\PdfReportType;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Models\AdminNotification;
use App\Models\Finding;
use App\Models\InspectionRule;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\PdfReport;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_authentication_and_renders_empty_state_cleanly(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Belum Ada Versi Juknis Aktif')
            ->assertSee('Belum ada versi laporan terbaru yang selesai diperiksa.')
            ->assertSee('Belum ada pengajuan laporan siswa yang masuk.')
            ->assertSee('Belum ada notifikasi aktivitas untuk akun pembimbing.');
    }

    public function test_summary_kpis_exclude_deleting_and_prevent_approved_double_counting(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin, JuknisVersionStatus::Draft);

        foreach (['FMT-001' => true, 'FMT-002' => true, 'FMT-003' => false] as $code => $enabled) {
            InspectionRule::query()->create([
                'juknis_version_id' => $juknis->id,
                'rule_code' => $code,
                'title' => "Aturan {$code}",
                'category' => InspectionRuleCategory::Format,
                'check_method' => InspectionRuleCheckMethod::DocxProperty,
                'rule_definition' => 'Definisi uji.',
                'severity' => InspectionRuleSeverity::Medium,
                'is_enabled' => $enabled,
                'sort_order' => 1,
            ]);
        }

        $juknis->update([
            'status' => JuknisVersionStatus::Active,
            'published_at' => now(),
        ]);

        // 1. Active + V1 uploaded => new_reports
        $subNew = $this->createSubmission($juknis, 'XII TKJ 1', SubmissionStatus::Active);
        $this->createReportVersion($subNew, 1, ReportProcessingStatus::Uploaded);

        // 2. Reopened + V1 completed => needs_revision
        $subNeedsRev = $this->createSubmission($juknis, 'XII TKJ 1', SubmissionStatus::Reopened);
        $this->createReportVersion($subNeedsRev, 1, ReportProcessingStatus::Completed);

        // 3. Active + V1 completed + V2 processing => memakai versi terbaru (processing)
        $subProcessing = $this->createSubmission($juknis, 'XII TKJ 1', SubmissionStatus::Active);
        $this->createReportVersion($subProcessing, 1, ReportProcessingStatus::Completed);
        $this->createReportVersion($subProcessing, 2, ReportProcessingStatus::Processing);

        // 4. Active + V1 failed => failed
        $subFailed = $this->createSubmission($juknis, 'XII OTKP 1', SubmissionStatus::Active);
        $this->createReportVersion($subFailed, 1, ReportProcessingStatus::Failed);

        // 5. Approved + V1 failed => hanya approved (tidak boleh dobel ke failed)
        $subApprovedFailed = $this->createSubmission($juknis, 'XII OTKP 1', SubmissionStatus::Approved);
        $this->createReportVersion($subApprovedFailed, 1, ReportProcessingStatus::Failed);

        // 6. Approved + V1 processing => hanya approved (tidak boleh dobel ke processing)
        $subApprovedProc = $this->createSubmission($juknis, 'XII OTKP 1', SubmissionStatus::Approved);
        $this->createReportVersion($subApprovedProc, 1, ReportProcessingStatus::Processing);

        // 7. Deleting + V1 queued => dikecualikan dari total, dihitung di deleting
        $subDeleting = $this->createSubmission($juknis, 'XII DKV 1', SubmissionStatus::Deleting);
        $this->createReportVersion($subDeleting, 1, ReportProcessingStatus::Queued);

        $service = app(DashboardAnalyticsService::class);
        $kpis = $service->summaryKpis();
        $activeJuknis = $service->activeJuknisSummary();

        $this->assertSame([
            'total' => 6,
            'new_reports' => 1,
            'processing' => 1,
            'needs_revision' => 1,
            'failed' => 1,
            'approved' => 2,
            'deleting' => 1,
        ], $kpis);

        $this->assertNotNull($activeJuknis['juknis']);
        $this->assertSame($juknis->id, $activeJuknis['juknis']->id);
        $this->assertSame(2, $activeJuknis['enabled_rules_count']);
    }

    public function test_current_snapshot_and_historical_progress_deduplicate_reruns_and_isolate_ai(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin, JuknisVersionStatus::Active);
        $appTimezone = (string) config('app.timezone', 'UTC');

        // Submission A — XII TKJ 1 (20 Des 2026 WIB)
        $subA = $this->createSubmission($juknis, 'XII TKJ 1', SubmissionStatus::Active);
        DB::table('submissions')->where('id', $subA->id)->update([
            'created_at' => Carbon::create(2026, 12, 20, 10, 0, 0, 'Asia/Jakarta')->timezone($appTimezone)->toDateTimeString(),
        ]);

        $subAV1 = $this->createReportVersion($subA, 1, ReportProcessingStatus::Completed);
        // Run #1 (completed) harus tertimpa Run #2 (completed)
        $aV1Run1 = $this->createRun($subAV1, $juknis, 1, InspectionRunStatus::Completed);
        $this->createFinding($aV1Run1, 'R01', FindingCategory::Format, InspectionRuleSeverity::High, false, 'COVER');
        $this->createFinding($aV1Run1, 'R02', FindingCategory::Format, InspectionRuleSeverity::High, false, 'COVER');

        $aV1Run2 = $this->createRun($subAV1, $juknis, 2, InspectionRunStatus::Completed);
        $this->createFinding($aV1Run2, 'R01', FindingCategory::Language, InspectionRuleSeverity::Low, false, 'BAB-I');
        $this->createFinding($aV1Run2, 'R02', FindingCategory::Format, InspectionRuleSeverity::High, false, 'COVER');
        $this->createFinding($aV1Run2, 'AI01', FindingCategory::AiIndicator, InspectionRuleSeverity::Info, true, 'BAB-I');

        $subAV2 = $this->createReportVersion($subA, 2, ReportProcessingStatus::Completed);
        $aV2Run1 = $this->createRun($subAV2, $juknis, 1, InspectionRunStatus::Completed);
        $this->createFinding($aV2Run1, 'R01', FindingCategory::Structure, InspectionRuleSeverity::Critical, false, 'BAB-I');
        $this->createFinding($aV2Run1, 'AI01', FindingCategory::AiIndicator, InspectionRuleSeverity::Info, true, 'BAB-I');
        // Run #2 failed harus diabaikan saat memilih run completed terakhir
        $aV2Run2 = $this->createRun($subAV2, $juknis, 2, InspectionRunStatus::Failed);
        $this->createFinding($aV2Run2, 'R01', FindingCategory::Format, InspectionRuleSeverity::Critical, false, 'COVER');

        // Submission B — XII OTKP 1 (25 Des 2026 WIB)
        $subB = $this->createSubmission($juknis, 'XII OTKP 1', SubmissionStatus::Active);
        DB::table('submissions')->where('id', $subB->id)->update([
            'created_at' => Carbon::create(2026, 12, 25, 14, 0, 0, 'Asia/Jakarta')->timezone($appTimezone)->toDateTimeString(),
        ]);

        $subBV1 = $this->createReportVersion($subB, 1, ReportProcessingStatus::Completed);
        $bV1Run1 = $this->createRun($subBV1, $juknis, 1, InspectionRunStatus::Completed);
        $this->createFinding($bV1Run1, 'R01', FindingCategory::Content, InspectionRuleSeverity::Medium, false, 'BAB-II');
        $this->createFinding($bV1Run1, 'R02', FindingCategory::Reference, InspectionRuleSeverity::High, false, 'DAFTAR-PUSTAKA');
        $this->createFinding($bV1Run1, 'R03', FindingCategory::ManualNote, InspectionRuleSeverity::Info, false, null);
        $this->createFinding($bV1Run1, 'AI01', FindingCategory::AiIndicator, InspectionRuleSeverity::Info, true, 'BAB-II');
        $this->createFinding($bV1Run1, 'AI02', FindingCategory::AiIndicator, InspectionRuleSeverity::Info, true, 'BAB-II');

        // Submission C — Deleting (harus dikecualikan dari snapshot, historis, & filter options)
        $subC = $this->createSubmission($juknis, 'XII DKV 1', SubmissionStatus::Deleting);
        $subCV1 = $this->createReportVersion($subC, 1, ReportProcessingStatus::Completed);
        $cV1Run1 = $this->createRun($subCV1, $juknis, 1, InspectionRunStatus::Completed);
        $this->createFinding($cV1Run1, 'R01', FindingCategory::Format, InspectionRuleSeverity::Critical, false, 'COVER');

        // Submission D — belum memiliki run completed
        $subD = $this->createSubmission($juknis, 'XII TKJ 1', SubmissionStatus::Active);
        $subDV1 = $this->createReportVersion($subD, 1, ReportProcessingStatus::Queued);
        $this->createRun($subDV1, $juknis, 1, InspectionRunStatus::Queued);

        $service = app(DashboardAnalyticsService::class);

        $snapshot = $service->currentSnapshot();
        $this->assertSame([
            'submissions_in_scope' => 3,
            'versions_with_completed_run' => 2,
            'versions_without_completed_run' => 1,
        ], $snapshot['sample']);
        $this->assertSame(4, $snapshot['confirmed_total']);
        $this->assertSame(3, $snapshot['ai_total']);
        $this->assertSame(['red' => 2, 'yellow' => 1, 'neutral' => 1], $snapshot['severity_tones']);
        $this->assertSame(0, $snapshot['by_category'][FindingCategory::Language->value]['total']);
        $this->assertSame(0, $snapshot['by_category'][FindingCategory::Format->value]['total']);
        $this->assertSame(1, $snapshot['by_category'][FindingCategory::Structure->value]['total']);
        $this->assertSame(1, $snapshot['by_category'][FindingCategory::Content->value]['total']);
        $this->assertSame(1, $snapshot['by_category'][FindingCategory::Reference->value]['total']);
        $this->assertSame(1, $snapshot['by_category'][FindingCategory::ManualNote->value]['total']);
        $this->assertSame(
            ['BAB-I', 'BAB-II', 'DAFTAR-PUSTAKA', 'TIDAK-TERDETEKSI'],
            array_column($snapshot['by_section'], 'code')
        );

        // Filter kelas
        $tkjSnapshot = $service->currentSnapshot(['class_name' => 'XII TKJ 1']);
        $this->assertSame(2, $tkjSnapshot['sample']['submissions_in_scope']);
        $this->assertSame(1, $tkjSnapshot['sample']['versions_with_completed_run']);
        $this->assertSame(1, $tkjSnapshot['confirmed_total']);
        $this->assertSame(1, $tkjSnapshot['ai_total']);

        // Filter tanggal terbalik (harus otomatis di-swap)
        $dateSnapshot = $service->currentSnapshot([
            'date_from' => '2026-12-26',
            'date_to' => '2026-12-24',
        ]);
        $this->assertSame(1, $dateSnapshot['sample']['submissions_in_scope']);
        $this->assertSame(3, $dateSnapshot['confirmed_total']);
        $this->assertSame(2, $dateSnapshot['ai_total']);

        // Historical progress V1 -> V2
        $history = $service->historicalProgress();
        $this->assertSame(3, $history['submissions_in_scope']);
        $this->assertSame(3, $history['versions_counted']);
        $this->assertCount(2, $history['series']);

        $v1 = $history['series'][0];
        $this->assertSame('V1', $v1['version_label']);
        $this->assertSame(2, $v1['report_count']);
        $this->assertSame(5, $v1['confirmed_total']);
        $this->assertSame(1, $v1['language_total']);
        $this->assertSame(1, $v1['format_total']);
        $this->assertSame(3, $v1['structure_content_total']);
        $this->assertSame(3, $v1['ai_total']);
        $this->assertSame(2.5, $v1['avg_confirmed']);
        $this->assertSame(1.5, $v1['avg_ai']);

        $v2 = $history['series'][1];
        $this->assertSame('V2', $v2['version_label']);
        $this->assertSame(1, $v2['report_count']);
        $this->assertSame(1, $v2['confirmed_total']);
        $this->assertSame(1, $v2['structure_content_total']);
        $this->assertSame(1, $v2['ai_total']);
        $this->assertSame(1.0, $v2['avg_confirmed']);
        $this->assertSame(1.0, $v2['avg_ai']);

        // Filter options mengecualikan kelas dari pengajuan berstatus deleting
        $options = $service->filterOptions();
        $this->assertSame(['XII OTKP 1', 'XII TKJ 1'], $options['classes']);
    }

    public function test_queue_attention_storage_summary_and_dashboard_view_escape_xss(): void
    {
        config(['sirapi.queue.stale_after_seconds' => 300]);

        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin, JuknisVersionStatus::Active);

        $subXss = $this->createSubmission(
            $juknis,
            'XII TKJ 1',
            SubmissionStatus::Active,
            '<script>alert("siswa")</script>'
        );
        $v1 = $this->createReportVersion($subXss, 1, ReportProcessingStatus::Queued, 1024);
        $v2 = $this->createReportVersion($subXss, 2, ReportProcessingStatus::Processing, 512);

        $freshQueued = $this->createRun($v1, $juknis, 1, InspectionRunStatus::Queued);
        DB::table('inspection_runs')->where('id', $freshQueued->id)->update([
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);

        $orphanedQueued = $this->createRun($v1, $juknis, 2, InspectionRunStatus::Queued);
        DB::table('inspection_runs')->where('id', $orphanedQueued->id)->update([
            'created_at' => now()->subMinutes(15),
            'updated_at' => now()->subMinutes(15),
            'next_retry_at' => null,
        ]);

        $staleRun = $this->createRun($v2, $juknis, 1, InspectionRunStatus::GeneratingPdf);
        DB::table('inspection_runs')->where('id', $staleRun->id)->update([
            'created_at' => now()->subMinutes(12),
            'updated_at' => now()->subMinutes(10),
        ]);

        $failedRun = $this->createRun($v2, $juknis, 2, InspectionRunStatus::Failed);

        // 1 PDF completed (dihitung) + 1 PDF failed (diabaikan)
        PdfReport::query()->create([
            'inspection_run_id' => $failedRun->id,
            'report_number' => 1,
            'report_type' => PdfReportType::Automatic,
            'status' => PdfReportStatus::Completed,
            'storage_disk' => 'private',
            'pdf_path' => 'pdf-reports/ok.pdf',
            'file_size_bytes' => 2048,
            'includes_ai_indicators' => false,
            'generated_at' => now(),
        ]);
        PdfReport::query()->create([
            'inspection_run_id' => $failedRun->id,
            'report_number' => 2,
            'report_type' => PdfReportType::AdminUpdated,
            'status' => PdfReportStatus::Failed,
            'storage_disk' => 'private',
            'pdf_path' => null,
            'file_size_bytes' => 9999,
            'includes_ai_indicators' => false,
            'generated_by' => $admin->id,
        ]);

        $this->createSubmission($juknis, 'XII OTKP 1', SubmissionStatus::Deleting);

        AdminNotification::query()->create([
            'user_id' => $admin->id,
            'submission_id' => $subXss->id,
            'report_version_id' => $v2->id,
            'notification_type' => AdminNotificationType::InspectionFailed,
            'title' => '<img src=x onerror=alert(1)>',
            'message' => '<b>Pesan berbahaya</b>',
        ]);

        $service = app(DashboardAnalyticsService::class);
        $this->assertSame([
            'active_runs' => 3,
            'failed_runs' => 1,
            'orphaned_queued' => 1,
            'stale_processing' => 1,
            'deleting_submissions' => 1,
            'needs_attention' => true,
        ], $service->queueAttention());

        $this->assertSame([
            'docx_count' => 2,
            'docx_bytes' => 1536,
            'pdf_count' => 1,
            'pdf_bytes' => 2048,
            'total_bytes' => 3584,
            'formatted_docx' => '1,5 KB',
            'formatted_pdf' => '2,0 KB',
            'formatted_total' => '3,5 KB',
        ], $service->storageSummary());

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Perlu Perhatian Operasional')
            ->assertSee('3,5 KB')
            ->assertDontSee('<script>alert("siswa")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;siswa&quot;)&lt;/script&gt;', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
            ->assertDontSee('<b>Pesan berbahaya</b>', false);
    }

    private function createJuknis(User $admin, JuknisVersionStatus $status): JuknisVersion
    {
        return JuknisVersion::query()->create([
            'version_number' => 'JUKNIS-'.Str::upper(Str::random(5)),
            'title' => 'Pedoman Uji Dashboard',
            'source_filename' => 'pedoman.pdf',
            'storage_disk' => 'private',
            'document_path' => 'juknis/pedoman.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'sha256' => hash('sha256', Str::random(16)),
            'status' => $status,
            'uploaded_by' => $admin->id,
            'published_at' => $status === JuknisVersionStatus::Active ? now() : null,
        ]);
    }

    private function createSubmission(
        JuknisVersion $juknis,
        string $className,
        SubmissionStatus $status,
        string $studentName = 'Siswa Uji',
    ): Submission {
        return Submission::query()->create([
            'reference_number' => 'PKL-2026-'.Str::upper(Str::random(8)),
            'access_token_hash' => hash('sha256', Str::random(32)),
            'juknis_version_id' => $juknis->id,
            'student_name' => $studentName,
            'class_name' => $className,
            'nis' => (string) random_int(10000000, 99999999),
            'internship_place' => 'PT Uji Sistem',
            'whatsapp' => '081234567890',
            'status' => $status,
        ]);
    }

    private function createReportVersion(
        Submission $submission,
        int $versionNumber,
        ReportProcessingStatus $status,
        int $fileSizeBytes = 1024,
    ): ReportVersion {
        return ReportVersion::query()->create([
            'submission_id' => $submission->id,
            'version_number' => $versionNumber,
            'source_filename' => "laporan-v{$versionNumber}.docx",
            'storage_disk' => 'private',
            'docx_path' => "submissions/".Str::uuid().".docx",
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'file_size_bytes' => $fileSizeBytes,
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
            'engine_version' => 'phase10-test-v1',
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
        ?string $sectionCode,
    ): Finding {
        return Finding::query()->create([
            'inspection_run_id' => $run->id,
            'finding_code' => $code,
            'source_type' => $isAiIndicator ? FindingSourceType::AiHeuristic : FindingSourceType::RuleEngine,
            'category' => $category,
            'severity' => $severity,
            'is_ai_indicator' => $isAiIndicator,
            'include_in_pdf_default' => ! $isAiIndicator,
            'section_code' => $sectionCode,
            'explanation' => "Temuan uji {$code}",
        ]);
    }
}