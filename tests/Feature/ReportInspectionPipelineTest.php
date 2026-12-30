<?php

namespace Tests\Feature;

use App\Domain\Documents\DocumentBlockPersister;
use App\Domain\Inspection\InspectionRuleEngine;
use App\Domain\Inspection\ReportInspectionPipeline;
use App\Domain\Reporting\PdfReportGenerator;
use App\Enums\AdminNotificationType;
use App\Enums\DocumentBlockType;
use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleSeverity;
use App\Enums\InspectionRunStatus;
use App\Enums\JuknisVersionStatus;
use App\Enums\PdfReportStatus;
use App\Enums\PdfReportType;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Jobs\ProcessReportInspectionJob;
use App\Models\AdminNotification;
use App\Models\DocumentBlock;
use App\Models\InspectionRule;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\PdfReport;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Monolog\Handler\TestHandler;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ReportInspectionPipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        config([
            'logging.channels.security' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
            ],
            'sirapi.queue.max_attempts' => 3,
            'sirapi.queue.backoff_seconds' => [60, 180, 600],
            'sirapi.queue.lock_seconds' => 180,
            'sirapi.queue.stale_after_seconds' => 300,
        ]);
    }

    public function test_end_to_end_database_queue_tick_and_idempotency(): void
    {
        $this->assertTrue((bool) config('queue.connections.database.after_commit'));

        // Nonaktifkan after_commit khusus di test ini karena RefreshDatabase membungkus transaksi.
        config([
            'queue.default' => 'database',
            'sirapi.queue.connection' => 'database',
            'sirapi.queue.name' => 'default',
            'queue.connections.database.after_commit' => false,
        ]);
        $this->app->forgetInstance('queue');
        $this->app->forgetInstance('queue.connection');
        $this->app->forgetInstance('queue.worker');
        Queue::clearResolvedInstance('queue');

        $admin = User::factory()->create();
        $juknis = $this->createJuknisWithRule($admin);
        $version = $this->createReportVersion($juknis, withDocx: true);
        $pipeline = app(ReportInspectionPipeline::class);

        $run = $pipeline->enqueue($version);
        $sameRun = $pipeline->enqueue($version);

        $this->assertSame($run->id, $sameRun->id);
        $this->assertSame(1, InspectionRun::query()->count());
        $this->assertSame(1, $run->run_number);
        $this->assertSame(InspectionRunStatus::Queued, $run->status);
        $this->assertSame(0, $run->attempt_count);
        $this->assertSame(ReportProcessingStatus::Queued, $version->fresh()->processing_status);

        // ShouldBeUnique mencegah duplikat baris di tabel jobs untuk run yang sama.
        ProcessReportInspectionJob::dispatch($run->id);
        ProcessReportInspectionJob::dispatch($run->id);
        $this->assertSame(1, DB::table('jobs')->count());

        $this->artisan('sirapi:queue-tick')->assertSuccessful();

        $this->assertSame(0, DB::table('jobs')->count());

        $run->refresh();
        $version->refresh();

        $this->assertSame(InspectionRunStatus::Completed, $run->status);
        $this->assertSame(1, $run->attempt_count);
        $this->assertSame(1, $run->summary['total_rules_evaluated'] ?? null);
        $this->assertNull($run->last_error_code);
        $this->assertNull($run->next_retry_at);
        $this->assertNotNull($run->finished_at);
        $this->assertSame(ReportProcessingStatus::Completed, $version->processing_status);
        $this->assertGreaterThan(0, $version->documentBlocks()->count());

        $pdfReport = PdfReport::query()->where('inspection_run_id', $run->id)->firstOrFail();
        $this->assertSame(1, $pdfReport->report_number);
        $this->assertSame(PdfReportType::Automatic, $pdfReport->report_type);
        $this->assertSame(PdfReportStatus::Completed, $pdfReport->status);
        $this->assertFalse($pdfReport->includes_ai_indicators);
        Storage::disk('private')->assertExists($pdfReport->pdf_path);
        $this->assertStringStartsWith('%PDF-', (string) Storage::disk('private')->get($pdfReport->pdf_path));

        $this->assertSame(
            1,
            AdminNotification::query()
                ->where('report_version_id', $version->id)
                ->where('notification_type', AdminNotificationType::InspectionCompleted)
                ->count()
        );

        $replay = $pipeline->processRun($run->id);
        $this->assertSame('already_completed', $replay->outcome);
        $this->assertSame(1, PdfReport::query()->where('inspection_run_id', $run->id)->count());
        $this->assertSame(
            1,
            AdminNotification::query()
                ->where('report_version_id', $version->id)
                ->where('notification_type', AdminNotificationType::InspectionCompleted)
                ->count()
        );
    }

    public function test_process_run_respects_cache_lock_and_future_backoff(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknisWithRule($admin);
        $version = $this->createReportVersion($juknis, withDocx: true);
        $pipeline = app(ReportInspectionPipeline::class);
        $run = $pipeline->enqueue($version);

        $lock = Cache::lock("sirapi:inspection-run:{$run->id}", 60);
        $this->assertTrue($lock->get());

        try {
            $lockedResult = $pipeline->processRun($run->id);
            $this->assertSame('locked', $lockedResult->outcome);
            $this->assertSame(InspectionRunStatus::Queued, $run->fresh()->status);
        } finally {
            $lock->release();
        }

        $run->update(['next_retry_at' => now()->addSeconds(120)]);
        $deferredResult = $pipeline->processRun($run->id);

        $this->assertSame('deferred', $deferredResult->outcome);
        $this->assertGreaterThan(0, (int) $deferredResult->retryAfterSeconds);
        $this->assertSame(InspectionRunStatus::Queued, $run->fresh()->status);
    }

    public function test_transient_extraction_failure_retries_with_backoff_then_fails_terminally(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknisWithRule($admin);
        $version = $this->createReportVersion($juknis, withDocx: true);

        $persister = $this->createMock(DocumentBlockPersister::class);
        $persister->expects($this->exactly(3))
            ->method('extractAndPersist')
            ->willThrowException(new RuntimeException('simulasi error internal sensitif'));

        $pipeline = new ReportInspectionPipeline(
            blockPersister: $persister,
            ruleEngine: app(InspectionRuleEngine::class),
            pdfGenerator: app(PdfReportGenerator::class),
        );
        $run = $pipeline->enqueue($version);

        $attempt1 = $pipeline->processRun($run->id);
        $this->assertSame('retry_scheduled', $attempt1->outcome);
        $this->assertSame('DOCX_EXTRACTION_FAILED', $attempt1->errorCode);
        $this->assertSame(1, $attempt1->attemptCount);
        $this->assertSame(60, $attempt1->retryAfterSeconds);
        $this->assertSame(InspectionRunStatus::Queued, $run->fresh()->status);
        $this->assertSame(ReportProcessingStatus::Queued, $version->fresh()->processing_status);
        $this->assertNotNull($run->fresh()->next_retry_at);
        $this->assertSame(0, AdminNotification::query()->count());

        $attempt2 = $pipeline->processRun($run->id, ignoreBackoff: true);
        $this->assertSame('retry_scheduled', $attempt2->outcome);
        $this->assertSame(2, $attempt2->attemptCount);
        $this->assertSame(180, $attempt2->retryAfterSeconds);
        $this->assertSame(0, AdminNotification::query()->count());

        $attempt3 = $pipeline->processRun($run->id, ignoreBackoff: true);
        $this->assertSame('failed', $attempt3->outcome);
        $this->assertSame('DOCX_EXTRACTION_FAILED', $attempt3->errorCode);
        $this->assertSame(3, $attempt3->attemptCount);
        $this->assertTrue($attempt3->retryable);

        $run->refresh();
        $version->refresh();

        $this->assertSame(InspectionRunStatus::Failed, $run->status);
        $this->assertSame(ReportProcessingStatus::Failed, $version->processing_status);
        $this->assertNull($run->next_retry_at);
        $this->assertNotNull($run->finished_at);
        $this->assertStringNotContainsString('sensitif', (string) $run->last_error_summary);

        $this->assertSame(
            1,
            AdminNotification::query()
                ->where('report_version_id', $version->id)
                ->where('notification_type', AdminNotificationType::InspectionFailed)
                ->count()
        );

        $replay = $pipeline->processRun($run->id);
        $this->assertSame('already_failed', $replay->outcome);
        $this->assertSame('DOCX_EXTRACTION_FAILED', $replay->errorCode);
        $this->assertSame(1, AdminNotification::query()->count());
    }

    public function test_permanent_missing_docx_fails_immediately_without_retry(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknisWithRule($admin);
        $version = $this->createReportVersion($juknis, withDocx: false);
        $pipeline = app(ReportInspectionPipeline::class);
        $run = $pipeline->enqueue($version);

        $result = $pipeline->processRun($run->id);

        $this->assertSame('failed', $result->outcome);
        $this->assertSame('DOCX_FILE_MISSING', $result->errorCode);
        $this->assertSame(1, $result->attemptCount);
        $this->assertFalse($result->retryable);

        $run->refresh();
        $version->refresh();

        $this->assertSame(InspectionRunStatus::Failed, $run->status);
        $this->assertSame(ReportProcessingStatus::Failed, $version->processing_status);
        $this->assertNull($run->next_retry_at);
        $this->assertSame(
            1,
            AdminNotification::query()
                ->where('report_version_id', $version->id)
                ->where('notification_type', AdminNotificationType::InspectionFailed)
                ->count()
        );
    }

    public function test_pdf_failure_retries_only_pdf_stage_without_rerunning_rules(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknisWithRule($admin);
        $version = $this->createReportVersion($juknis, withDocx: true);

        DocumentBlock::query()->create([
            'report_version_id' => $version->id,
            'block_order' => 1,
            'block_type' => DocumentBlockType::Paragraph,
            'section_code' => 'BAB-I',
            'paragraph_code' => 'P001',
            'text_content' => 'Paragraf uji tahap PDF.',
        ]);

        $persister = $this->createMock(DocumentBlockPersister::class);
        $persister->expects($this->never())->method('extractAndPersist');

        $engine = $this->createMock(InspectionRuleEngine::class);
        $engine->expects($this->once())
            ->method('run')
            ->willReturnCallback(function (ReportVersion $v, InspectionRun $existingRun): InspectionRun {
                $existingRun->update([
                    'status' => InspectionRunStatus::Completed,
                    'attempt_count' => $existingRun->attempt_count + 1,
                    'summary' => ['total_rules_evaluated' => 1],
                    'started_at' => now(),
                    'finished_at' => now(),
                ]);

                return $existingRun->fresh() ?? $existingRun;
            });

        $pdfCall = 0;
        $pdfGenerator = $this->createMock(PdfReportGenerator::class);
        $pdfGenerator->expects($this->exactly(3))
            ->method('generateAutomatic')
            ->willReturnCallback(function (InspectionRun $currentRun) use (&$pdfCall): PdfReport {
                $pdfCall++;

                if ($pdfCall < 3) {
                    throw new RuntimeException('gagal render pdf sementara');
                }

                $path = "pdf-reports/run-{$currentRun->id}/recovered.pdf";
                Storage::disk('private')->put($path, '%PDF-1.4 recovered');

                return PdfReport::query()->create([
                    'inspection_run_id' => $currentRun->id,
                    'report_number' => 1,
                    'report_type' => PdfReportType::Automatic,
                    'status' => PdfReportStatus::Completed,
                    'storage_disk' => 'private',
                    'pdf_path' => $path,
                    'file_size_bytes' => 18,
                    'includes_ai_indicators' => false,
                    'generated_at' => now(),
                ]);
            });

        $pipeline = new ReportInspectionPipeline(
            blockPersister: $persister,
            ruleEngine: $engine,
            pdfGenerator: $pdfGenerator,
        );
        $run = $pipeline->enqueue($version);

        $attempt1 = $pipeline->processRun($run->id);
        $this->assertSame('retry_scheduled', $attempt1->outcome);
        $this->assertSame('PDF_GENERATION_FAILED', $attempt1->errorCode);
        $this->assertSame(1, $attempt1->attemptCount);
        $this->assertSame(60, $attempt1->retryAfterSeconds);

        $attempt2 = $pipeline->processRun($run->id, ignoreBackoff: true);
        $this->assertSame('retry_scheduled', $attempt2->outcome);
        $this->assertSame('PDF_GENERATION_FAILED', $attempt2->errorCode);
        $this->assertSame(2, $attempt2->attemptCount);
        $this->assertSame(180, $attempt2->retryAfterSeconds);

        $attempt3 = $pipeline->processRun($run->id, ignoreBackoff: true);
        $this->assertSame('completed', $attempt3->outcome);
        $this->assertNotNull($attempt3->pdfReportId);

        $run->refresh();
        $version->refresh();
        $this->assertSame(InspectionRunStatus::Completed, $run->status);
        $this->assertSame(3, $run->attempt_count);
        $this->assertSame(ReportProcessingStatus::Completed, $version->processing_status);
        $this->assertSame(
            1,
            AdminNotification::query()
                ->where('report_version_id', $version->id)
                ->where('notification_type', AdminNotificationType::InspectionCompleted)
                ->count()
        );
    }

    public function test_recover_stale_runs_and_command_lock(): void
    {
        Queue::fake();

        $admin = User::factory()->create();
        $juknis = $this->createJuknisWithRule($admin);
        $staleVersion = $this->createReportVersion($juknis, withDocx: true);
        $freshVersion = $this->createReportVersion($juknis, withDocx: true);

        $staleRun = InspectionRun::query()->create([
            'report_version_id' => $staleVersion->id,
            'juknis_version_id' => $juknis->id,
            'run_number' => 1,
            'status' => InspectionRunStatus::Processing,
            'attempt_count' => 1,
            'max_attempts' => 3,
            'engine_version' => InspectionRuleEngine::ENGINE_VERSION,
            'rule_set_hash' => $juknis->computeRuleSetHash(),
            'started_at' => now()->subMinutes(10),
        ]);
        DB::table('inspection_runs')
            ->where('id', $staleRun->id)
            ->update(['updated_at' => now()->subSeconds(305)]);

        $freshRun = InspectionRun::query()->create([
            'report_version_id' => $freshVersion->id,
            'juknis_version_id' => $juknis->id,
            'run_number' => 1,
            'status' => InspectionRunStatus::Processing,
            'attempt_count' => 1,
            'max_attempts' => 3,
            'engine_version' => InspectionRuleEngine::ENGINE_VERSION,
            'rule_set_hash' => $juknis->computeRuleSetHash(),
            'started_at' => now()->subSeconds(20),
        ]);

        $cmdLock = Cache::lock('sirapi:queue-tick', 60);
        $this->assertTrue($cmdLock->get());

        try {
            $this->artisan('sirapi:queue-tick --recover-only')
                ->expectsOutputToContain('dilewati')
                ->assertSuccessful();

            $this->assertSame(InspectionRunStatus::Processing, $staleRun->fresh()->status);
            Queue::assertNothingPushed();
        } finally {
            $cmdLock->release();
        }

        $this->artisan('sirapi:queue-tick --recover-only')
            ->expectsOutputToContain('Run macet dijadwalkan ulang: 1')
            ->assertSuccessful();

        $staleRun->refresh();
        $this->assertSame(InspectionRunStatus::Queued, $staleRun->status);
        $this->assertSame('RUN_STALE_TIMEOUT', $staleRun->last_error_code);
        $this->assertNotNull($staleRun->next_retry_at);
        $this->assertSame(InspectionRunStatus::Processing, $freshRun->fresh()->status);

        Queue::assertPushed(ProcessReportInspectionJob::class, 1);
        Queue::assertPushed(
            ProcessReportInspectionJob::class,
            static fn (ProcessReportInspectionJob $job): bool => $job->inspectionRunId === $staleRun->id
                && $job->delay !== null
        );
    }

    public function test_mark_terminal_failure_handles_pdf_stage_and_ignores_terminal_runs(): void
    {
        $admin = User::factory()->create();
        $juknis = $this->createJuknisWithRule($admin);
        $version = $this->createReportVersion($juknis, withDocx: true);

        $run = InspectionRun::query()->create([
            'report_version_id' => $version->id,
            'juknis_version_id' => $juknis->id,
            'run_number' => 1,
            'status' => InspectionRunStatus::GeneratingPdf,
            'attempt_count' => 1,
            'max_attempts' => 3,
            'engine_version' => InspectionRuleEngine::ENGINE_VERSION,
            'rule_set_hash' => $juknis->computeRuleSetHash(),
            'summary' => ['total_rules_evaluated' => 1],
            'started_at' => now(),
        ]);

        $pipeline = app(ReportInspectionPipeline::class);
        $result = $pipeline->markTerminalFailure(
            inspectionRunId: $run->id,
            errorCode: 'QUEUE_JOB_FAILED',
            errorSummary: 'Proses berhenti karena batas waktu server.',
            errorClass: 'MaxAttemptsExceededException',
        );

        $this->assertNotNull($result);
        $this->assertSame('failed', $result->outcome);
        $this->assertSame('QUEUE_JOB_FAILED', $result->errorCode);
        $this->assertFalse($result->retryable);
        $this->assertSame(InspectionRunStatus::Failed, $run->fresh()->status);
        $this->assertSame(ReportProcessingStatus::Failed, $version->fresh()->processing_status);
        $this->assertSame(
            1,
            AdminNotification::query()
                ->where('report_version_id', $version->id)
                ->where('notification_type', AdminNotificationType::PdfFailed)
                ->count()
        );

        $this->assertNull($pipeline->markTerminalFailure($run->id));
        $this->assertSame(1, AdminNotification::query()->count());
    }

    private function createJuknisWithRule(User $admin): JuknisVersion
    {
        $juknis = JuknisVersion::query()->create([
            'version_number' => 'JUKNIS-QUEUE-'.Str::upper(Str::random(4)),
            'title' => 'Pedoman Uji Pipeline Antrean',
            'source_filename' => 'pedoman.pdf',
            'storage_disk' => 'private',
            'document_path' => 'juknis/pedoman.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'sha256' => hash('sha256', 'pedoman-queue'),
            'status' => JuknisVersionStatus::Draft,
            'uploaded_by' => $admin->id,
        ]);

        InspectionRule::query()->create([
            'juknis_version_id' => $juknis->id,
            'rule_code' => 'FMT-001',
            'title' => 'Ukuran Kertas A4',
            'category' => InspectionRuleCategory::Format,
            'check_method' => InspectionRuleCheckMethod::DocxProperty,
            'rule_definition' => 'Gunakan ukuran kertas A4.',
            'severity' => InspectionRuleSeverity::High,
            'is_enabled' => true,
            'sort_order' => 1,
        ]);

        $juknis->update([
            'status' => JuknisVersionStatus::Active,
            'published_at' => now(),
        ]);

        return $juknis->fresh();
    }

    private function createReportVersion(JuknisVersion $juknis, bool $withDocx): ReportVersion
    {
        $submission = Submission::query()->create([
            'reference_number' => 'PKL-2026-'.Str::upper(Str::random(8)),
            'access_token_hash' => hash('sha256', Str::random(32)),
            'juknis_version_id' => $juknis->id,
            'student_name' => 'Siswa Uji Pipeline',
            'class_name' => 'XII RPL 1',
            'nis' => '2026'.random_int(1000, 9999),
            'internship_place' => 'PT Uji Antrean',
            'whatsapp' => '081234567890',
            'status' => SubmissionStatus::Active,
        ]);

        $path = 'submissions/'.Str::uuid()->toString().'.docx';
        $bytes = $withDocx ? $this->createMinimalDocxBytes() : 'missing-file';

        if ($withDocx) {
            Storage::disk('private')->put($path, $bytes);
        }

        return ReportVersion::query()->create([
            'submission_id' => $submission->id,
            'version_number' => 1,
            'source_filename' => 'laporan-pipeline-v1.docx',
            'storage_disk' => 'private',
            'docx_path' => $path,
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'file_size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'processing_status' => ReportProcessingStatus::Uploaded,
            'uploaded_at' => now(),
        ]);
    }

    private function createMinimalDocxBytes(): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'sirapi-docx-');

        if ($tempPath === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk fixture DOCX.');
        }

        $zip = new ZipArchive();

        if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tempPath);
            throw new RuntimeException('Gagal membuka arsip ZIP untuk fixture DOCX.');
        }

        $wNs = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $ctNs = 'http://schemas.openxmlformats.org/package/2006/content-types';
        $relNs = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $docRelType = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument';
        $docMainType = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';

        try {
            $zip->addFromString(
                '[Content_Types].xml',
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?><Types xmlns=\"{$ctNs}\">"
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                ."<Override PartName=\"/word/document.xml\" ContentType=\"{$docMainType}\"/></Types>"
            );

            $zip->addFromString(
                '_rels/.rels',
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?><Relationships xmlns=\"{$relNs}\">"
                ."<Relationship Id=\"rId1\" Type=\"{$docRelType}\" Target=\"word/document.xml\"/></Relationships>"
            );

            $zip->addFromString(
                'word/document.xml',
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?><w:document xmlns:w=\"{$wNs}\"><w:body>"
                .'<w:p><w:r><w:t>BAB I PENDAHULUAN</w:t></w:r></w:p>'
                .'<w:p><w:r><w:t>Ini paragraf contoh untuk pengujian pipeline antrean laporan PKL.</w:t></w:r></w:p>'
                .'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
                .'<w:pgMar w:top="1701" w:right="1701" w:bottom="1701" w:left="2268"/></w:sectPr>'
                .'</w:body></w:document>'
            );

            $zip->close();
            $bytes = file_get_contents($tempPath);

            if ($bytes === false) {
                throw new RuntimeException('Gagal membaca kembali fixture DOCX sementara.');
            }

            return $bytes;
        } finally {
            @unlink($tempPath);
        }
    }
}