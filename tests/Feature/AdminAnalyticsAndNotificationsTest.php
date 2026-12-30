<?php

namespace Tests\Feature;

use App\Enums\AdminNotificationType;
use App\Enums\FindingCategory;
use App\Enums\FindingSourceType;
use App\Enums\InspectionRuleSeverity;
use App\Enums\InspectionRunStatus;
use App\Enums\JuknisVersionStatus;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Models\AdminNotification;
use App\Models\Finding;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminAnalyticsAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_analytics_and_notifications_require_authentication_and_render_empty_states(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin, JuknisVersionStatus::Active);
        $submission = $this->createSubmission($juknis, 'XII TKJ 1', SubmissionStatus::Active);
        $notification = AdminNotification::query()->create([
            'user_id' => $admin->id,
            'submission_id' => $submission->id,
            'notification_type' => AdminNotificationType::NewSubmission,
            'title' => 'Pengajuan masuk',
            'message' => 'Ada laporan baru.',
        ]);

        // Guest diarahkan ke login
        $this->get(route('admin.analytics.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.analytics.index', ['mode' => 'historical']))->assertRedirect(route('admin.login'));
        $this->get(route('admin.notifications.index'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.notifications.read-all'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.notifications.read', $notification))->assertRedirect(route('admin.login'));

        // Empty state halaman statistik (snapshot & historical) dan notifikasi
        $notification->delete();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.analytics.index'), false)
            ->assertSee(route('admin.notifications.index'), false);

        $this->actingAs($admin)
            ->get(route('admin.analytics.index'))
            ->assertOk()
            ->assertSee('Belum Ada Data Pemeriksaan Selesai')
            ->assertSee('Kesehatan Antrean Pemeriksaan (Global)')
            ->assertSee('Penyimpanan Privat (Metadata DB)');

        $this->actingAs($admin)
            ->get(route('admin.analytics.index', ['mode' => 'historical']))
            ->assertOk()
            ->assertSee('Belum Ada Riwayat Pemeriksaan Lintas Versi');

        $this->actingAs($admin)
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('Belum ada notifikasi aktivitas');
    }

    public function test_analytics_snapshot_historical_mode_filters_ai_isolation_and_xss_escaping(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin, JuknisVersionStatus::Active, 'Juknis <script>alert("jv")</script>');
        $appTimezone = (string) config('app.timezone', 'UTC');

        // Submission A — XII TKJ 1 (20 Des 2026 WIB)
        $subA = $this->createSubmission($juknis, 'XII TKJ 1', SubmissionStatus::Active);
        DB::table('submissions')->where('id', $subA->id)->update([
            'created_at' => Carbon::create(2026, 12, 20, 10, 0, 0, 'Asia/Jakarta')->timezone($appTimezone)->toDateTimeString(),
        ]);

        $subAV1 = $this->createReportVersion($subA, 1, ReportProcessingStatus::Completed);
        $aV1Run1 = $this->createRun($subAV1, $juknis, 1, InspectionRunStatus::Completed);
        $this->createFinding($aV1Run1, 'R01', FindingCategory::Format, InspectionRuleSeverity::High, false, 'COVER');
        $this->createFinding($aV1Run1, 'R02', FindingCategory::Format, InspectionRuleSeverity::High, false, 'COVER');

        // Run #2 completed menimpa Run #1 completed
        $aV1Run2 = $this->createRun($subAV1, $juknis, 2, InspectionRunStatus::Completed);
        $this->createFinding($aV1Run2, 'R01', FindingCategory::Language, InspectionRuleSeverity::Low, false, 'BAB-I');
        $this->createFinding($aV1Run2, 'R02', FindingCategory::Format, InspectionRuleSeverity::High, false, 'COVER');
        $this->createFinding($aV1Run2, 'AI01', FindingCategory::AiIndicator, InspectionRuleSeverity::Info, true, 'BAB-I');

        $subAV2 = $this->createReportVersion($subA, 2, ReportProcessingStatus::Completed);
        $aV2Run1 = $this->createRun($subAV2, $juknis, 1, InspectionRunStatus::Completed);
        $this->createFinding($aV2Run1, 'R01', FindingCategory::Structure, InspectionRuleSeverity::Critical, false, 'BAB-I');
        $this->createFinding($aV2Run1, 'AI01', FindingCategory::AiIndicator, InspectionRuleSeverity::Info, true, 'BAB-I');

        // Run #2 failed harus diabaikan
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

        // Submission C — Deleting (harus dikecualikan)
        $subC = $this->createSubmission($juknis, 'XII DKV 1', SubmissionStatus::Deleting);
        $subCV1 = $this->createReportVersion($subC, 1, ReportProcessingStatus::Completed);
        $cV1Run1 = $this->createRun($subCV1, $juknis, 1, InspectionRunStatus::Completed);
        $this->createFinding($cV1Run1, 'R01', FindingCategory::Format, InspectionRuleSeverity::Critical, false, 'COVER');

        // Submission D — belum selesai diperiksa
        $subD = $this->createSubmission($juknis, 'XII TKJ 1', SubmissionStatus::Active);
        $subDV1 = $this->createReportVersion($subD, 1, ReportProcessingStatus::Queued);
        $this->createRun($subDV1, $juknis, 1, InspectionRunStatus::Queued);

        // Mode snapshot (termasuk fallback mode tidak valid)
        $this->actingAs($admin)
            ->get(route('admin.analytics.index', ['mode' => 'unknown']))
            ->assertOk()
            ->assertViewHas('mode', 'snapshot')
            ->assertViewHas('kpis', static fn (array $kpis): bool => $kpis['total'] === 3)
            ->assertViewHas('snapshot', static fn (array $snapshot): bool => $snapshot['confirmed_total'] === 4
                && $snapshot['ai_total'] === 3
                && $snapshot['sample']['versions_with_completed_run'] === 2
                && $snapshot['sample']['versions_without_completed_run'] === 1)
            ->assertSee('Temuan Terkonfirmasi (Versi Terbaru)')
            ->assertSee('Indikasi AI (Heuristik)')
            ->assertSee('bukan bukti, tuduhan, atau persentase kepastian', false)
            ->assertSee('BAB-I')
            ->assertSee('BAB-II')
            ->assertSee('DAFTAR-PUSTAKA')
            ->assertSee('TIDAK-TERDETEKSI')
            ->assertDontSee('XII DKV 1')
            ->assertDontSee('<script>alert("jv")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;jv&quot;)&lt;/script&gt;', false);

        // Filter kelas
        $this->actingAs($admin)
            ->get(route('admin.analytics.index', ['class_name' => 'XII TKJ 1']))
            ->assertOk()
            ->assertViewHas('snapshot', static fn (array $snapshot): bool => $snapshot['sample']['submissions_in_scope'] === 2
                && $snapshot['confirmed_total'] === 1
                && $snapshot['ai_total'] === 1);

        // Filter tanggal terbalik (harus otomatis di-swap)
        $this->actingAs($admin)
            ->get(route('admin.analytics.index', [
                'date_from' => '2026-12-26',
                'date_to' => '2026-12-24',
            ]))
            ->assertOk()
            ->assertViewHas('filters', static fn (array $filters): bool => $filters['date_from'] === '2026-12-24'
                && $filters['date_to'] === '2026-12-26')
            ->assertViewHas('snapshot', static fn (array $snapshot): bool => $snapshot['sample']['submissions_in_scope'] === 1
                && $snapshot['confirmed_total'] === 3
                && $snapshot['ai_total'] === 2)
            ->assertSee('24')
            ->assertSee('26')
            ->assertSee('WIB');

        // Mode historical V1 -> V2
        $this->actingAs($admin)
            ->get(route('admin.analytics.index', ['mode' => 'historical']))
            ->assertOk()
            ->assertViewHas('mode', 'historical')
            ->assertViewHas('history', static fn (array $history): bool => $history['versions_counted'] === 3
                && $history['series'][0]['confirmed_total'] === 5
                && $history['series'][1]['confirmed_total'] === 1)
            ->assertSee('Rata-rata Temuan Terkonfirmasi per Versi')
            ->assertSee('Catatan Indikasi AI per Versi')
            ->assertSee('Tabel Perbandingan V1 → Revisi Berikutnya')
            ->assertSee('2,5')
            ->assertSee('1,0')
            ->assertSee('-1,5');
    }

    public function test_notifications_filtering_isolation_mark_read_and_xss(): void
    {
        $admin = User::factory()->create();
        $otherAdmin = User::factory()->create();
        $juknis = $this->createJuknis($admin, JuknisVersionStatus::Active);
        $submission = $this->createSubmission($juknis, 'XII TKJ 1', SubmissionStatus::Active);
        $version = $this->createReportVersion($submission, 1, ReportProcessingStatus::Completed);

        $unreadXss = AdminNotification::query()->create([
            'user_id' => $admin->id,
            'submission_id' => $submission->id,
            'report_version_id' => $version->id,
            'notification_type' => AdminNotificationType::InspectionCompleted,
            'title' => '<script>alert("notif")</script>',
            'message' => '<img src=x onerror=alert(2)>',
        ]);

        AdminNotification::query()->create([
            'user_id' => $admin->id,
            'submission_id' => $submission->id,
            'report_version_id' => $version->id,
            'notification_type' => AdminNotificationType::SubmissionApproved,
            'title' => 'Notifikasi Sudah Dibaca',
            'message' => 'Laporan sudah disetujui.',
            'read_at' => now(),
        ]);

        $otherUnread = AdminNotification::query()->create([
            'user_id' => $otherAdmin->id,
            'submission_id' => $submission->id,
            'notification_type' => AdminNotificationType::NewSubmission,
            'title' => 'Rahasia Admin Lain',
            'message' => 'Tidak boleh terlihat oleh admin utama.',
        ]);

        // Daftar semua + isolasi + escaping XSS
        $this->actingAs($admin)
            ->get(route('admin.notifications.index', ['filter' => 'bogus']))
            ->assertOk()
            ->assertViewHas('filter', '')
            ->assertSee('1 notifikasi baru')
            ->assertSee('Notifikasi Sudah Dibaca')
            ->assertDontSee('Rahasia Admin Lain')
            ->assertDontSee('<script>alert("notif")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;notif&quot;)&lt;/script&gt;', false)
            ->assertDontSee('<img src=x onerror=alert(2)>', false)
            ->assertSee('&lt;img src=x onerror=alert(2)&gt;', false);

        // Filter belum dibaca
        $this->actingAs($admin)
            ->get(route('admin.notifications.index', ['filter' => 'unread']))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(&quot;notif&quot;)&lt;/script&gt;', false)
            ->assertDontSee('Notifikasi Sudah Dibaca');

        // Filter sudah dibaca
        $this->actingAs($admin)
            ->get(route('admin.notifications.index', ['filter' => 'read']))
            ->assertOk()
            ->assertSee('Notifikasi Sudah Dibaca')
            ->assertDontSee('&lt;script&gt;alert(&quot;notif&quot;)&lt;/script&gt;', false);

        // Tidak boleh menandai notifikasi milik akun lain
        $this->actingAs($admin)
            ->post(route('admin.notifications.read', $otherUnread))
            ->assertNotFound();

        $this->assertNull($otherUnread->fresh()?->read_at);

        // Tandai satu notifikasi milik sendiri dan pertahankan filter
        $this->actingAs($admin)
            ->post(route('admin.notifications.read', $unreadXss), ['filter' => 'unread'])
            ->assertRedirect(route('admin.notifications.index', ['filter' => 'unread']))
            ->assertSessionHas('status', 'Notifikasi ditandai sudah dibaca.');

        $this->assertNotNull($unreadXss->fresh()?->read_at);

        // Tandai semua dibaca hanya mempengaruhi akun sendiri
        $extra1 = AdminNotification::query()->create([
            'user_id' => $admin->id,
            'submission_id' => $submission->id,
            'notification_type' => AdminNotificationType::InspectionFailed,
            'title' => 'Gagal Uji 1',
            'message' => 'Detail gagal 1.',
        ]);
        $extra2 = AdminNotification::query()->create([
            'user_id' => $admin->id,
            'submission_id' => $submission->id,
            'notification_type' => AdminNotificationType::PdfFailed,
            'title' => 'Gagal Uji 2',
            'message' => 'Detail gagal 2.',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.notifications.read-all'))
            ->assertRedirect(route('admin.notifications.index'))
            ->assertSessionHas('status', '2 notifikasi berhasil ditandai sudah dibaca.');

        $this->assertNotNull($extra1->fresh()?->read_at);
        $this->assertNotNull($extra2->fresh()?->read_at);
        $this->assertNull($otherUnread->fresh()?->read_at);

        // Pemanggilan ulang saat sudah tidak ada notifikasi baru
        $this->actingAs($admin)
            ->post(route('admin.notifications.read-all'))
            ->assertRedirect(route('admin.notifications.index'))
            ->assertSessionHas('status', 'Tidak ada notifikasi baru yang perlu ditandai.');
    }

    public function test_notifications_pagination_keeps_filter_query_string(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin, JuknisVersionStatus::Active);
        $submission = $this->createSubmission($juknis, 'XII TKJ 1', SubmissionStatus::Active);

        for ($i = 1; $i <= 23; $i++) {
            AdminNotification::query()->create([
                'user_id' => $admin->id,
                'submission_id' => $submission->id,
                'notification_type' => AdminNotificationType::NewSubmission,
                'title' => "Notifikasi ke-{$i}",
                'message' => "Pesan ke-{$i}",
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.notifications.index', ['filter' => 'unread']))
            ->assertOk()
            ->assertSee('23 notifikasi baru')
            ->assertViewHas('notifications', static fn ($paginator): bool => $paginator->total() === 23
                && $paginator->count() === 20
                && $paginator->hasMorePages())
            ->assertSee('filter=unread', false)
            ->assertSee('page=2', false);

        $this->actingAs($admin)
            ->get(route('admin.notifications.index', ['filter' => 'unread', 'page' => 2]))
            ->assertOk()
            ->assertViewHas('notifications', static fn ($paginator): bool => $paginator->count() === 3);
    }

    private function createJuknis(
        User $admin,
        JuknisVersionStatus $status,
        string $title = 'Pedoman Uji Analitik',
    ): JuknisVersion {
        return JuknisVersion::query()->create([
            'version_number' => 'JUKNIS-'.Str::upper(Str::random(5)),
            'title' => $title,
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
    ): Submission {
        return Submission::query()->create([
            'reference_number' => 'PKL-2026-'.Str::upper(Str::random(8)),
            'access_token_hash' => hash('sha256', Str::random(32)),
            'juknis_version_id' => $juknis->id,
            'student_name' => 'Siswa Uji',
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