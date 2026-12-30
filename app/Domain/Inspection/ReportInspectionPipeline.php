<?php

namespace App\Domain\Inspection;

use App\Domain\Documents\DocumentBlockPersister;
use App\Domain\Reporting\PdfReportGenerator;
use App\Enums\AdminNotificationType;
use App\Enums\InspectionRunStatus;
use App\Enums\PdfReportStatus;
use App\Enums\PdfReportType;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Jobs\ProcessReportInspectionJob;
use App\Models\AdminNotification;
use App\Models\InspectionRun;
use App\Models\PdfReport;
use App\Models\ReportVersion;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

class ReportInspectionPipeline
{
    /**
     * Kode kegagalan deterministik yang tidak akan membaik hanya dengan mengulang job.
     *
     * @var list<string>
     */
    public const PERMANENT_ERROR_CODES = [
        'DOCX_FILE_MISSING',
        'DOCX_METADATA_READ_FAILED',
        'DOCUMENT_BLOCKS_EMPTY',
    ];

    public function __construct(
        private readonly DocumentBlockPersister $blockPersister = new DocumentBlockPersister(),
        private readonly InspectionRuleEngine $ruleEngine = new InspectionRuleEngine(),
        private readonly PdfReportGenerator $pdfGenerator = new PdfReportGenerator(),
    ) {}

    /**
     * Menyiapkan satu baris InspectionRun berstatus queued secara idempoten.
     * Hanya membuat run_number baru bila belum ada run aktif atau saat forceNewRun = true.
     */
    public function enqueue(ReportVersion $reportVersion, bool $forceNewRun = false): InspectionRun
    {
        return DB::transaction(function () use ($reportVersion, $forceNewRun): InspectionRun {
            /** @var ReportVersion $version */
            $version = ReportVersion::query()
                ->with('submission.juknisVersion')
                ->whereKey($reportVersion->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $submission = $version->submission;
            $juknisVersion = $submission?->juknisVersion;

            if ($submission->isDeleting()) {
                throw new LogicException('Pengajuan sedang dalam proses penghapusan dan tidak dapat dijadwalkan pemeriksaan.');
            }

            if (! $forceNewRun) {
                /** @var InspectionRun|null $latestRun */
                $latestRun = InspectionRun::query()
                    ->where('report_version_id', $version->getKey())
                    ->orderByDesc('run_number')
                    ->lockForUpdate()
                    ->first();

                if ($latestRun !== null) {
                    return $latestRun;
                }
            }

            $nextRunNumber = ((int) (InspectionRun::query()
                ->where('report_version_id', $version->getKey())
                ->max('run_number') ?? 0)) + 1;

            $run = InspectionRun::query()->create([
                'report_version_id' => $version->getKey(),
                'juknis_version_id' => $juknisVersion->getKey(),
                'run_number' => $nextRunNumber,
                'status' => InspectionRunStatus::Queued,
                'attempt_count' => 0,
                'max_attempts' => max(1, (int) config('sirapi.queue.max_attempts', InspectionRuleEngine::DEFAULT_MAX_ATTEMPTS)),
                'next_retry_at' => null,
                'engine_version' => InspectionRuleEngine::ENGINE_VERSION,
                'rule_set_hash' => $juknisVersion->computeRuleSetHash(),
            ]);

            $version->update([
                'processing_status' => ReportProcessingStatus::Queued,
            ]);

            return $run;
        });
    }

    /**
     * Mengeksekusi pipeline pemeriksaan + pembuatan PDF otomatis secara idempoten,
     * terlindungi lock anti-overlap, dan dapat dilanjutkan per tahap saat retry.
     */
    public function processRun(int $inspectionRunId, bool $ignoreBackoff = false): PipelineResult
    {
        $lockSeconds = max(60, (int) config('sirapi.queue.lock_seconds', 180));
        $lock = Cache::lock($this->lockKey($inspectionRunId), $lockSeconds);

        if (! $lock->get()) {
            return PipelineResult::locked($inspectionRunId);
        }

        try {
            /** @var InspectionRun|null $run */
            $run = InspectionRun::query()
                ->with('reportVersion.submission.juknisVersion')
                ->find($inspectionRunId);

            if ($run->reportVersion->submission === null || $run->reportVersion->submission->isDeleting()) {
                return PipelineResult::skipped($inspectionRunId, 'SUBMISSION_DELETING');
            }

            /** @var ReportVersion $version */
            $version = $run->reportVersion;
            $completedAutoPdf = $this->findCompletedAutomaticPdf($run);

            if ($run->status === InspectionRunStatus::Completed && $completedAutoPdf !== null) {
                if ($version->processing_status !== ReportProcessingStatus::Completed) {
                    $version->update(['processing_status' => ReportProcessingStatus::Completed]);
                }

                return PipelineResult::alreadyCompleted($run->id);
            }

            if ($run->status === InspectionRunStatus::Failed) {
                if ($version->processing_status !== ReportProcessingStatus::Failed) {
                    $version->update(['processing_status' => ReportProcessingStatus::Failed]);
                }

                return PipelineResult::alreadyFailed($run->id, $run->last_error_code ?: 'RUN_FAILED');
            }

            if (! $ignoreBackoff
                && $run->status === InspectionRunStatus::Queued
                && $run->next_retry_at !== null
                && $run->next_retry_at->isFuture()
            ) {
                $remaining = max(1, $run->next_retry_at->getTimestamp() - now()->getTimestamp());

                return PipelineResult::deferred($run->id, $remaining);
            }

            if ($run->attempt_count >= $run->max_attempts && $completedAutoPdf === null) {
                return $this->handleFailure(
                    run: $run,
                    version: $version,
                    stage: $this->hasCompletedRules($run) ? 'pdf' : 'rules',
                    errorCode: 'MAX_ATTEMPTS_EXCEEDED',
                    errorSummary: 'Batas maksimum percobaan pemeriksaan otomatis telah tercapai.',
                    retryable: false,
                    incrementAttempt: false,
                );
            }

            $rulesCompleted = $this->hasCompletedRules($run);

            if (! $rulesCompleted) {
                $run->update([
                    'status' => InspectionRunStatus::Processing,
                    'next_retry_at' => null,
                    'last_error_code' => null,
                    'last_error_summary' => null,
                    'started_at' => $run->started_at ?? now(),
                    'finished_at' => null,
                ]);
                $version->update([
                    'processing_status' => ReportProcessingStatus::Processing,
                ]);

                $disk = Storage::disk($version->storage_disk);
                if (! $disk->exists($version->docx_path)) {
                    return $this->handleFailure(
                        run: $run,
                        version: $version,
                        stage: 'extract',
                        errorCode: 'DOCX_FILE_MISSING',
                        errorSummary: 'File DOCX pada penyimpanan privat tidak ditemukan sehingga pemeriksaan tidak dapat dilanjutkan.',
                        retryable: false,
                        incrementAttempt: true,
                    );
                }

                if (! $version->documentBlocks()->exists()) {
                    try {
                        $this->blockPersister->extractAndPersist($version);
                    } catch (Throwable $exception) {
                        return $this->handleFailure(
                            run: $run,
                            version: $version,
                            stage: 'extract',
                            errorCode: 'DOCX_EXTRACTION_FAILED',
                            errorSummary: 'Terjadi kendala saat mengekstrak isi dokumen DOCX.',
                            retryable: true,
                            incrementAttempt: true,
                            errorClass: class_basename($exception),
                        );
                    }
                }

                try {
                    $freshRun = $run->fresh() ?? $run;
                    $evaluatedRun = $this->ruleEngine->run($version, $freshRun);
                } catch (Throwable $exception) {
                    return $this->handleFailure(
                        run: $run->fresh() ?? $run,
                        version: $version,
                        stage: 'rules',
                        errorCode: 'ENGINE_UNEXPECTED_ERROR',
                        errorSummary: 'Terjadi kendala internal saat menjalankan mesin pemeriksaan dokumen.',
                        retryable: true,
                        incrementAttempt: true,
                        errorClass: class_basename($exception),
                    );
                }

                if ($evaluatedRun->status === InspectionRunStatus::Failed) {
                    $errorCode = $evaluatedRun->last_error_code ?: 'ENGINE_UNEXPECTED_ERROR';
                    $errorSummary = $evaluatedRun->last_error_summary
                        ?: 'Mesin pemeriksaan gagal menyelesaikan evaluasi dokumen.';
                    $retryable = ! in_array($errorCode, self::PERMANENT_ERROR_CODES, true);

                    return $this->handleFailure(
                        run: $evaluatedRun,
                        version: $version,
                        stage: 'rules',
                        errorCode: $errorCode,
                        errorSummary: $errorSummary,
                        retryable: $retryable,
                        incrementAttempt: false,
                    );
                }

                $run = $evaluatedRun;
                $completedAutoPdf = $this->findCompletedAutomaticPdf($run);
            } else {
                $run->update([
                    'attempt_count' => $run->attempt_count + 1,
                    'status' => InspectionRunStatus::GeneratingPdf,
                    'next_retry_at' => null,
                    'last_error_code' => null,
                    'last_error_summary' => null,
                    'finished_at' => null,
                ]);
                $run = $run->fresh() ?? $run;
            }

            if ($completedAutoPdf === null) {
                $run->update([
                    'status' => InspectionRunStatus::GeneratingPdf,
                    'finished_at' => null,
                ]);
                $version->update([
                    'processing_status' => ReportProcessingStatus::PdfGenerating,
                ]);

                try {
                    $pdfReport = $this->pdfGenerator->generateAutomatic($run);
                } catch (Throwable $exception) {
                    return $this->handleFailure(
                        run: $run->fresh() ?? $run,
                        version: $version,
                        stage: 'pdf',
                        errorCode: 'PDF_GENERATION_FAILED',
                        errorSummary: 'Terjadi kendala saat menyusun laporan PDF hasil pemeriksaan.',
                        retryable: true,
                        incrementAttempt: false,
                        errorClass: class_basename($exception),
                    );
                }

                if ($pdfReport->status !== PdfReportStatus::Completed) {
                    return $this->handleFailure(
                        run: $run->fresh() ?? $run,
                        version: $version,
                        stage: 'pdf',
                        errorCode: 'PDF_GENERATION_FAILED',
                        errorSummary: $pdfReport->generation_error
                            ?: 'Laporan PDF hasil pemeriksaan gagal dibuat.',
                        retryable: true,
                        incrementAttempt: false,
                    );
                }

                $completedAutoPdf = $pdfReport;
            }

            DB::transaction(function () use ($run, $version): void {
                $run->update([
                    'status' => InspectionRunStatus::Completed,
                    'next_retry_at' => null,
                    'last_error_code' => null,
                    'last_error_summary' => null,
                    'finished_at' => $run->finished_at ?? now(),
                ]);

                $version->update([
                    'processing_status' => ReportProcessingStatus::Completed,
                ]);

                $this->notifyAdminCompleted($version, $run);
            });

            return PipelineResult::completed($run->id, $completedAutoPdf->id);
        } finally {
            $lock->release();
        }
    }

    /**
     * Menandai kegagalan terminal sebagai pengaman terakhir (misalnya saat job timeout
     * dihentikan paksa oleh worker Laravel sebelum blok catch sempat berjalan).
     */
    public function markTerminalFailure(
        int $inspectionRunId,
        string $errorCode = 'QUEUE_JOB_FAILED',
        string $errorSummary = 'Proses pemeriksaan otomatis berhenti karena melebihi batas eksekusi server.',
        ?string $errorClass = null,
    ): ?PipelineResult {
        /** @var InspectionRun|null $run */
        $run = InspectionRun::query()
            ->with('reportVersion.submission')
            ->find($inspectionRunId);

        if ($run === null || $run->reportVersion === null || $run->status->isTerminal()) {
            return null;
        }

        $stage = $this->hasCompletedRules($run) ? 'pdf' : 'rules';

        return $this->handleFailure(
            run: $run,
            version: $run->reportVersion,
            stage: $stage,
            errorCode: $errorCode,
            errorSummary: $errorSummary,
            retryable: false,
            incrementAttempt: $run->attempt_count === 0,
            errorClass: $errorClass,
        );
    }

    /**
     * Memulihkan InspectionRun yang tertahan di status processing/generating_pdf melewati
     * batas waktu stale_after_seconds (misalnya proses PHP mati mendadak di shared hosting).
     *
     * @return list<int> Daftar ID InspectionRun yang dijadwalkan ulang ke antrean.
     */
    public function recoverStaleRuns(): array
    {
        $staleAfterSeconds = max(120, (int) config('sirapi.queue.stale_after_seconds', 300));
        $cutoff = now()->subSeconds($staleAfterSeconds);
        $requeuedIds = [];

        $staleRunIds = InspectionRun::query()
            ->whereIn('status', [
                InspectionRunStatus::Processing->value,
                InspectionRunStatus::GeneratingPdf->value,
            ])
            ->where('updated_at', '<=', $cutoff)
            ->orderBy('id')
            ->pluck('id');

        foreach ($staleRunIds as $staleRunId) {
            $lock = Cache::lock($this->lockKey((int) $staleRunId), 30);

            if (! $lock->get()) {
                continue;
            }

            try {
                $result = DB::transaction(function () use ($staleRunId, $cutoff): ?PipelineResult {
                    /** @var InspectionRun|null $lockedRun */
                    $lockedRun = InspectionRun::query()
                        ->with('reportVersion.submission')
                        ->whereKey($staleRunId)
                        ->lockForUpdate()
                        ->first();

                    if ($lockedRun === null || $lockedRun->reportVersion === null) {
                        return null;
                    }

                    if (! in_array($lockedRun->status, [InspectionRunStatus::Processing, InspectionRunStatus::GeneratingPdf], true)) {
                        return null;
                    }

                    if ($lockedRun->updated_at !== null && $lockedRun->updated_at->gt($cutoff)) {
                        return null;
                    }

                    $stage = $this->hasCompletedRules($lockedRun) ? 'pdf' : 'rules';

                    return $this->handleFailure(
                        run: $lockedRun,
                        version: $lockedRun->reportVersion,
                        stage: $stage,
                        errorCode: 'RUN_STALE_TIMEOUT',
                        errorSummary: 'Proses pemeriksaan sebelumnya berhenti sebelum selesai. Sistem menanganinya secara otomatis.',
                        retryable: true,
                        incrementAttempt: $lockedRun->attempt_count === 0,
                    );
                });

                if ($result !== null && $result->outcome === 'retry_scheduled') {
                    $requeuedIds[] = (int) $staleRunId;
                }
            } finally {
                $lock->release();
            }
        }

        return $requeuedIds;
    }

    /**
     * Mencari InspectionRun berstatus queued yang tertinggal melewati masa tenggang
     * tanpa memiliki baris job aktif di tabel antrean database.
     *
     * @return list<int>
     */
    public function findOrphanQueuedRunIds(int $limit = 20): array
    {
        $connection = (string) config('sirapi.queue.connection', config('queue.default', 'database'));
        $driver = (string) config("queue.connections.{$connection}.driver", $connection);

        if ($driver !== 'database') {
            return [];
        }

        $staleAfterSeconds = max(120, (int) config('sirapi.queue.stale_after_seconds', 300));
        $cutoff = now()->subSeconds($staleAfterSeconds);
        $now = now();
        $queueName = (string) config('sirapi.queue.name', config("queue.connections.{$connection}.queue", 'default'));
        $table = (string) config("queue.connections.{$connection}.table", 'jobs');
        $dbConnection = config("queue.connections.{$connection}.connection");

        $candidateIds = InspectionRun::query()
            ->where('status', InspectionRunStatus::Queued->value)
            ->whereColumn('attempt_count', '<', 'max_attempts')
            ->where('updated_at', '<=', $cutoff)
            ->where(function ($query) use ($now): void {
                $query->whereNull('next_retry_at')
                    ->orWhere('next_retry_at', '<=', $now);
            })
            ->whereHas('reportVersion.submission', function ($query): void {
                $query->where('status', '!=', SubmissionStatus::Deleting->value);
            })
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($candidateIds === []) {
            return [];
        }

        $queuedRunIds = [];
        $jobsQuery = $dbConnection !== null && $dbConnection !== ''
            ? DB::connection((string) $dbConnection)->table($table)
            : DB::table($table);

        foreach ($jobsQuery->where('queue', $queueName)->select(['id', 'payload'])->lazyById(200) as $jobRow) {
            $payload = json_decode((string) $jobRow->payload, true);

            if (! is_array($payload)) {
                continue;
            }

            $commandName = $payload['data']['commandName'] ?? ($payload['displayName'] ?? null);
            $command = $payload['data']['command'] ?? null;

            if ($commandName !== ProcessReportInspectionJob::class || ! is_string($command)) {
                continue;
            }

            if (preg_match('/s:15:"inspectionRunId";i:(\d+);/', $command, $matches) === 1) {
                $queuedRunIds[(int) $matches[1]] = true;
            }
        }

        return array_values(array_filter(
            $candidateIds,
            static fn (int $runId): bool => ! isset($queuedRunIds[$runId])
        ));
    }

    public function backoffSecondsForAttempt(int $attemptCount): int
    {
        $schedule = config('sirapi.queue.backoff_seconds', [60, 180, 600]);

        if (! is_array($schedule) || $schedule === []) {
            return 60;
        }

        $values = array_values(array_map('intval', $schedule));
        $index = max(0, $attemptCount - 1);
        $seconds = $values[$index] ?? $values[count($values) - 1];

        return max(1, $seconds);
    }

    public function hasCompletedRules(InspectionRun $run): bool
    {
        return is_array($run->summary)
            && array_key_exists('total_rules_evaluated', $run->summary);
    }

    private function findCompletedAutomaticPdf(InspectionRun $run): ?PdfReport
    {
        return $run->pdfReports()
            ->where('report_type', PdfReportType::Automatic)
            ->where('status', PdfReportStatus::Completed)
            ->whereNotNull('pdf_path')
            ->orderByDesc('report_number')
            ->first();
    }

    private function handleFailure(
        InspectionRun $run,
        ReportVersion $version,
        string $stage,
        string $errorCode,
        string $errorSummary,
        bool $retryable,
        bool $incrementAttempt,
        ?string $errorClass = null,
    ): PipelineResult {
        $safeCode = mb_substr(trim($errorCode) !== '' ? trim($errorCode) : 'PIPELINE_ERROR', 0, 80, 'UTF-8');
        $attempts = $incrementAttempt
            ? ($run->attempt_count + 1)
            : max(1, $run->attempt_count);
        $maxAttempts = max(1, (int) $run->max_attempts);

        if ($retryable && $attempts < $maxAttempts) {
            $delaySeconds = $this->backoffSecondsForAttempt($attempts);

            $run->update([
                'status' => InspectionRunStatus::Queued,
                'attempt_count' => $attempts,
                'next_retry_at' => now()->addSeconds($delaySeconds),
                'last_error_code' => $safeCode,
                'last_error_summary' => $errorSummary,
                'finished_at' => null,
            ]);

            $version->update([
                'processing_status' => ReportProcessingStatus::Queued,
            ]);

            Log::warning('Pemeriksaan laporan dijadwalkan ulang setelah kendala sementara.', [
                'report_version_id' => $version->id,
                'inspection_run_id' => $run->id,
                'stage' => $stage,
                'error_code' => $safeCode,
                'error_class' => $errorClass,
                'attempt_count' => $attempts,
                'max_attempts' => $maxAttempts,
                'retry_after_seconds' => $delaySeconds,
            ]);

            return PipelineResult::retryScheduled(
                inspectionRunId: $run->id,
                errorCode: $safeCode,
                retryAfterSeconds: $delaySeconds,
                attemptCount: $attempts,
                maxAttempts: $maxAttempts,
            );
        }

        DB::transaction(function () use ($run, $version, $stage, $safeCode, $errorSummary, $attempts): void {
            $run->update([
                'status' => InspectionRunStatus::Failed,
                'attempt_count' => $attempts,
                'next_retry_at' => null,
                'last_error_code' => $safeCode,
                'last_error_summary' => $errorSummary,
                'finished_at' => now(),
            ]);

            $version->update([
                'processing_status' => ReportProcessingStatus::Failed,
            ]);

            $notificationType = $stage === 'pdf'
                ? AdminNotificationType::PdfFailed
                : AdminNotificationType::InspectionFailed;

            $this->notifyAdminFailure($version, $run, $notificationType, $safeCode, $errorSummary);
        });

        Log::channel('security')->error('Pemeriksaan otomatis laporan gagal terminal.', [
            'report_version_id' => $version->id,
            'inspection_run_id' => $run->id,
            'stage' => $stage,
            'error_code' => $safeCode,
            'error_class' => $errorClass,
            'attempt_count' => $attempts,
            'max_attempts' => $maxAttempts,
            'retryable' => $retryable,
        ]);

        return PipelineResult::failed(
            inspectionRunId: $run->id,
            errorCode: $safeCode,
            attemptCount: $attempts,
            maxAttempts: $maxAttempts,
            retryable: $retryable,
        );
    }

    private function notifyAdminCompleted(ReportVersion $version, InspectionRun $run): void
    {
        $admin = User::query()->orderBy('id')->first();
        $submission = $version->submission;

        if ($admin === null || $submission === null) {
            return;
        }

        $title = Str::limit(
            "Pemeriksaan Selesai ({$submission->reference_number} {$version->versionLabel()} Run #{$run->run_number})",
            180,
            ''
        );

        $exists = AdminNotification::query()
            ->where('report_version_id', $version->id)
            ->where('notification_type', AdminNotificationType::InspectionCompleted)
            ->where('title', $title)
            ->exists();

        if ($exists) {
            return;
        }

        AdminNotification::query()->create([
            'user_id' => $admin->getKey(),
            'submission_id' => $submission->getKey(),
            'report_version_id' => $version->getKey(),
            'notification_type' => AdminNotificationType::InspectionCompleted,
            'title' => $title,
            'message' => "Pemeriksaan otomatis {$version->versionLabel()} kelas {$submission->class_name} selesai dan PDF awal siap ditinjau.",
        ]);
    }

    private function notifyAdminFailure(
        ReportVersion $version,
        InspectionRun $run,
        AdminNotificationType $type,
        string $errorCode,
        string $errorSummary,
    ): void {
        $admin = User::query()->orderBy('id')->first();
        $submission = $version->submission;

        if ($admin === null || $submission === null) {
            return;
        }

        $label = $type === AdminNotificationType::PdfFailed ? 'PDF Gagal Dibuat' : 'Pemeriksaan Gagal';
        $title = Str::limit(
            "{$label} ({$submission->reference_number} {$version->versionLabel()} Run #{$run->run_number})",
            180,
            ''
        );

        $exists = AdminNotification::query()
            ->where('report_version_id', $version->id)
            ->where('notification_type', $type)
            ->where('title', $title)
            ->exists();

        if ($exists) {
            return;
        }

        AdminNotification::query()->create([
            'user_id' => $admin->getKey(),
            'submission_id' => $submission->getKey(),
            'report_version_id' => $version->getKey(),
            'notification_type' => $type,
            'title' => $title,
            'message' => "Run #{$run->run_number} ({$errorCode}) gagal: {$errorSummary} Siswa tidak perlu mengunggah ulang dokumen.",
        ]);
    }

    private function lockKey(int $inspectionRunId): string
    {
        return "sirapi:inspection-run:{$inspectionRunId}";
    }
}