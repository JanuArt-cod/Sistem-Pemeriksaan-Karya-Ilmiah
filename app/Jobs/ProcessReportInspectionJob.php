<?php

namespace App\Jobs;

use App\Domain\Inspection\ReportInspectionPipeline;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessReportInspectionJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries;

    public int $timeout;

    public function __construct(
        public readonly int $inspectionRunId,
    ) {
        $this->onConnection((string) config('sirapi.queue.connection', config('queue.default', 'database')));
        $this->onQueue((string) config('sirapi.queue.name', config('queue.connections.database.queue', 'default')));
        $this->tries = max(1, (int) config('sirapi.queue.max_attempts', 3));
        $this->timeout = max(30, (int) config('sirapi.queue.timeout_seconds', 120));
    }

    public function uniqueId(): string
    {
        return "inspection-run-{$this->inspectionRunId}";
    }

    public function uniqueFor(): int
    {
        return max(60, (int) config('sirapi.queue.lock_seconds', 180));
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        $schedule = config('sirapi.queue.backoff_seconds', [60, 180, 600]);

        if (! is_array($schedule) || $schedule === []) {
            return [60, 180, 600];
        }

        return array_values(array_map(
            static fn (mixed $seconds): int => max(1, (int) $seconds),
            $schedule
        ));
    }

    public function handle(ReportInspectionPipeline $pipeline): void
    {
        $result = $pipeline->processRun($this->inspectionRunId);

        match ($result->outcome) {
            'retry_scheduled' => $this->releaseIfAttemptsRemain($result->retryAfterSeconds ?? 60),
            'deferred' => $this->releaseIfAttemptsRemain($result->retryAfterSeconds ?? 30),
            'locked' => $this->releaseIfAttemptsRemain(30),
            default => null,
        };
    }

    public function failed(?Throwable $exception): void
    {
        app(ReportInspectionPipeline::class)->markTerminalFailure(
            inspectionRunId: $this->inspectionRunId,
            errorCode: 'QUEUE_JOB_FAILED',
            errorSummary: 'Proses pemeriksaan otomatis berhenti karena melebihi batas eksekusi server.',
            errorClass: $exception !== null ? class_basename($exception) : null,
        );
    }

    private function releaseIfAttemptsRemain(int $delaySeconds): void
    {
        if ($this->attempts() < $this->tries) {
            $this->release(max(1, $delaySeconds));
        }
    }
}