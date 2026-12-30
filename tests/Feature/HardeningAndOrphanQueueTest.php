<?php

namespace Tests\Feature;

use App\Domain\Inspection\InspectionRuleEngine;
use App\Domain\Inspection\ReportInspectionPipeline;
use App\Enums\InspectionRunStatus;
use App\Enums\JuknisVersionStatus;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Jobs\ProcessReportInspectionJob;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class HardeningAndOrphanQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_and_robots_txt_are_configured(): void
    {
        $home = $this->get(route('home'));
        $home->assertOk();
        $home->assertHeader('X-Content-Type-Options', 'nosniff');
        $home->assertHeader('X-Frame-Options', 'DENY');
        $home->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $home->assertHeaderMissing('X-Robots-Tag');
        $home->assertHeaderMissing('Strict-Transport-Security');
        $this->assertStringContainsString(
            'camera=()',
            (string) $home->headers->get('Permissions-Policy')
        );
        $this->assertStringContainsString(
            "frame-ancestors 'none'",
            (string) $home->headers->get('Content-Security-Policy')
        );

        $adminLogin = $this->get(route('admin.login'));
        $adminLogin->assertOk();
        $adminLogin->assertHeader('X-Content-Type-Options', 'nosniff');
        $adminLogin->assertHeader('X-Frame-Options', 'DENY');
        $adminLogin->assertHeader('Referrer-Policy', 'no-referrer');
        $adminLogin->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

        $invalidPortal = $this->get('/laporan/token-tidak-valid-hardening');
        $invalidPortal->assertNotFound();
        $invalidPortal->assertSee('Halaman Tidak Ditemukan');
        $invalidPortal->assertHeader('X-Content-Type-Options', 'nosniff');
        $invalidPortal->assertHeader('X-Frame-Options', 'DENY');
        $invalidPortal->assertHeader('Referrer-Policy', 'no-referrer');
        $invalidPortal->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

        $robotsPath = public_path('robots.txt');
        $this->assertFileExists($robotsPath);
        $robots = (string) file_get_contents($robotsPath);
        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString('Disallow: /laporan', $robots);
        $this->assertStringContainsString('Disallow: /pengajuan/berhasil', $robots);
    }

    public function test_hsts_header_is_enabled_only_in_production_https(): void
    {
        $originalEnv = $this->app['env'];

        try {
            $this->app['env'] = 'production';

            $httpResponse = $this->get('http://localhost/');
            $httpResponse->assertOk();
            $httpResponse->assertHeaderMissing('Strict-Transport-Security');

            $httpsResponse = $this->get('https://localhost/');
            $httpsResponse->assertOk();
            $httpsResponse->assertHeader(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_custom_indonesian_error_pages_do_not_leak_internal_details(): void
    {
        config(['app.debug' => false]);

        Route::get('/_hardening/403', fn () => abort(403, 'DETAIL-RAHASIA-403'));
        Route::get('/_hardening/419', fn () => abort(419));
        Route::get('/_hardening/429', fn () => abort(429));
        Route::get('/_hardening/500', fn () => throw new RuntimeException('RAHASIA-DB-500'));
        Route::get('/_hardening/503', fn () => abort(503));
        Route::get('/admin/_hardening/413', fn () => throw new PostTooLargeException('Payload terlalu besar'));

        $this->get('/_hardening/403')
            ->assertStatus(403)
            ->assertSee('Anda Tidak Memiliki Akses')
            ->assertSee('noindex, nofollow', false)
            ->assertDontSee('DETAIL-RAHASIA-403');

        $this->get('/_hardening/419')
            ->assertStatus(419)
            ->assertSee('Halaman Terlalu Lama Terbuka')
            ->assertSee('noindex, nofollow', false);

        $this->get('/_hardening/429')
            ->assertStatus(429)
            ->assertSee('Mohon Tunggu Sebentar')
            ->assertSee('noindex, nofollow', false);

        $res500 = $this->get('/_hardening/500');
        $res500->assertStatus(500)
            ->assertSee('Terjadi Kendala pada Server')
            ->assertSee('noindex, nofollow', false)
            ->assertDontSee('RAHASIA-DB-500')
            ->assertDontSee('RuntimeException')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        $this->get('/_hardening/503')
            ->assertStatus(503)
            ->assertSee('SIRAPI Sedang Dalam Pemeliharaan')
            ->assertSee('noindex, nofollow', false);

        $res413 = $this->get('/admin/_hardening/413');
        $res413->assertStatus(413)
            ->assertSee('Ukuran File Terlalu Besar')
            ->assertSee('Kembali ke Panel Admin')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function test_orphan_queued_run_sweeper_requeues_only_true_orphans(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections.database.after_commit' => false,
            'sirapi.queue.connection' => 'database',
            'sirapi.queue.name' => 'default',
            'sirapi.queue.stale_after_seconds' => 300,
            'sirapi.queue.max_attempts' => 3,
            'sirapi.queue.lock_seconds' => 180,
        ]);

        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin);

        // 1. Run yatim valid (harus dipulihkan)
        $orphanRun = $this->createQueuedRun($juknis, SubmissionStatus::Active, 0, 3, null, 600);

        // 2. Run queued yang sudah punya job aktif di tabel jobs (jangan diduplikasi)
        $withJobRun = $this->createQueuedRun($juknis, SubmissionStatus::Active, 0, 3, null, 600);
        ProcessReportInspectionJob::dispatch($withJobRun->id);

        // 3. Run queued baru (belum melewati stale_after_seconds)
        $this->createQueuedRun($juknis, SubmissionStatus::Active, 0, 3, null, 30);

        // 4. Run queued masih dalam masa tunggu next_retry_at
        $this->createQueuedRun($juknis, SubmissionStatus::Active, 1, 3, now()->addMinutes(5), 600);

        // 5. Run queued pada pengajuan berstatus deleting
        $this->createQueuedRun($juknis, SubmissionStatus::Deleting, 0, 3, null, 600);

        // 6. Run queued yang sudah mencapai max_attempts
        $this->createQueuedRun($juknis, SubmissionStatus::Active, 3, 3, null, 600);

        $pipeline = app(ReportInspectionPipeline::class);

        $this->assertSame([$orphanRun->id], $pipeline->findOrphanQueuedRunIds());
        $this->assertSame(1, DB::table('jobs')->count());

        $this->artisan('sirapi:queue-tick', ['--recover-only' => true])
            ->expectsOutputToContain('Run macet dijadwalkan ulang: 0')
            ->expectsOutputToContain('Run queued yatim dijadwalkan ulang: 1')
            ->assertSuccessful();

        $this->assertSame(2, DB::table('jobs')->count());
        $this->assertSame([], $pipeline->findOrphanQueuedRunIds());
        $this->assertTrue($orphanRun->fresh()->updated_at->gt(now()->subMinute()));

        $dispatchedRunIds = DB::table('jobs')
            ->pluck('payload')
            ->map(function (string $raw): ?int {
                $payload = json_decode($raw, true);
                $command = is_array($payload) ? ($payload['data']['command'] ?? '') : '';

                if (is_string($command) && preg_match('/s:15:"inspectionRunId";i:(\d+);/', $command, $m) === 1) {
                    return (int) $m[1];
                }

                return null;
            })
            ->filter()
            ->sort()
            ->values()
            ->all();

        $expected = [$orphanRun->id, $withJobRun->id];
        sort($expected);
        $this->assertSame($expected, $dispatchedRunIds);
    }

    private function createJuknis(User $admin): JuknisVersion
    {
        return JuknisVersion::query()->create([
            'version_number' => 'JUKNIS-'.Str::upper(Str::random(4)),
            'title' => 'Pedoman Uji Hardening',
            'source_filename' => 'pedoman.pdf',
            'storage_disk' => 'private',
            'document_path' => 'juknis/pedoman.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'sha256' => hash('sha256', Str::random(12)),
            'status' => JuknisVersionStatus::Active,
            'published_at' => now(),
            'uploaded_by' => $admin->id,
        ]);
    }

    private function createQueuedRun(
        JuknisVersion $juknis,
        SubmissionStatus $submissionStatus,
        int $attemptCount,
        int $maxAttempts,
        mixed $nextRetryAt,
        int $updatedSecondsAgo,
    ): InspectionRun {
        $submission = Submission::query()->create([
            'reference_number' => 'PKL-2026-'.Str::upper(Str::random(8)),
            'access_token_hash' => Submission::hashAccessToken(Str::random(40)),
            'juknis_version_id' => $juknis->id,
            'student_name' => 'Siswa Hardening',
            'class_name' => 'XII TKJ 1',
            'nis' => (string) random_int(10000000, 99999999),
            'internship_place' => 'PT Uji Hardening',
            'whatsapp' => '081234567890',
            'status' => $submissionStatus,
        ]);

        $version = ReportVersion::query()->create([
            'submission_id' => $submission->id,
            'version_number' => 1,
            'source_filename' => 'laporan-v1.docx',
            'storage_disk' => 'private',
            'docx_path' => 'submissions/'.Str::uuid().'.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'file_size_bytes' => 2048,
            'sha256' => hash('sha256', Str::random(12)),
            'processing_status' => ReportProcessingStatus::Queued,
            'uploaded_at' => now(),
        ]);

        $run = InspectionRun::query()->create([
            'report_version_id' => $version->id,
            'juknis_version_id' => $juknis->id,
            'run_number' => 1,
            'status' => InspectionRunStatus::Queued,
            'attempt_count' => $attemptCount,
            'max_attempts' => $maxAttempts,
            'next_retry_at' => $nextRetryAt,
            'engine_version' => InspectionRuleEngine::ENGINE_VERSION,
            'rule_set_hash' => hash('sha256', 'rules'),
        ]);

        $timestamp = now()->subSeconds($updatedSecondsAgo);
        DB::table('inspection_runs')
            ->where('id', $run->id)
            ->update([
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

        return $run->fresh();
    }
}