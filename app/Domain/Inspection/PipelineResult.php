<?php

namespace App\Domain\Inspection;

readonly class PipelineResult
{
    public function __construct(
        public string $outcome,
        public int $inspectionRunId,
        public ?int $pdfReportId = null,
        public ?string $errorCode = null,
        public ?int $retryAfterSeconds = null,
        public int $attemptCount = 0,
        public int $maxAttempts = 0,
        public bool $retryable = false,
    ) {}

    public static function completed(int $inspectionRunId, int $pdfReportId): self
    {
        return new self(
            outcome: 'completed',
            inspectionRunId: $inspectionRunId,
            pdfReportId: $pdfReportId,
        );
    }

    public static function alreadyCompleted(int $inspectionRunId): self
    {
        return new self(
            outcome: 'already_completed',
            inspectionRunId: $inspectionRunId,
        );
    }

    public static function alreadyFailed(int $inspectionRunId, string $errorCode): self
    {
        return new self(
            outcome: 'already_failed',
            inspectionRunId: $inspectionRunId,
            errorCode: $errorCode,
        );
    }

    public static function locked(int $inspectionRunId): self
    {
        return new self(
            outcome: 'locked',
            inspectionRunId: $inspectionRunId,
        );
    }

    public static function deferred(int $inspectionRunId, int $retryAfterSeconds): self
    {
        return new self(
            outcome: 'deferred',
            inspectionRunId: $inspectionRunId,
            retryAfterSeconds: max(1, $retryAfterSeconds),
        );
    }

    public static function skipped(int $inspectionRunId, string $errorCode): self
    {
        return new self(
            outcome: 'skipped',
            inspectionRunId: $inspectionRunId,
            errorCode: $errorCode,
        );
    }

    public static function retryScheduled(
        int $inspectionRunId,
        string $errorCode,
        int $retryAfterSeconds,
        int $attemptCount,
        int $maxAttempts,
    ): self {
        return new self(
            outcome: 'retry_scheduled',
            inspectionRunId: $inspectionRunId,
            errorCode: $errorCode,
            retryAfterSeconds: max(1, $retryAfterSeconds),
            attemptCount: $attemptCount,
            maxAttempts: $maxAttempts,
            retryable: true,
        );
    }

    public static function failed(
        int $inspectionRunId,
        string $errorCode,
        int $attemptCount,
        int $maxAttempts,
        bool $retryable,
    ): self {
        return new self(
            outcome: 'failed',
            inspectionRunId: $inspectionRunId,
            errorCode: $errorCode,
            attemptCount: $attemptCount,
            maxAttempts: $maxAttempts,
            retryable: $retryable,
        );
    }
}