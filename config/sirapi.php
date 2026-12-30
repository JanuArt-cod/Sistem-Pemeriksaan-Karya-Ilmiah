<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Konfigurasi Antrean & Worker Shared Hosting (SIRAPI)
    |--------------------------------------------------------------------------
    |
    | Nilai default bersifat konservatif untuk lingkungan shared hosting tanpa
    | daemon permanen. Sesuaikan melalui .env setelah batas resource dan
    | frekuensi cron aktual pada paket Hostinger hPanel diverifikasi (O-001).
    |
    */

    'queue' => [
        'connection' => env('SIRAPI_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database')),
        'name' => env('SIRAPI_QUEUE_NAME', env('DB_QUEUE', 'default')),
        'max_attempts' => max(1, (int) env('SIRAPI_QUEUE_MAX_ATTEMPTS', 3)),
        'timeout_seconds' => max(30, (int) env('SIRAPI_JOB_TIMEOUT', 120)),
        'backoff_seconds' => array_values(array_filter(
            array_map(
                static fn (string $value): int => (int) trim($value),
                explode(',', (string) env('SIRAPI_QUEUE_BACKOFF_SECONDS', '60,180,600'))
            ),
            static fn (int $seconds): bool => $seconds > 0
        )) ?: [60, 180, 600],
        'worker_max_time_seconds' => max(15, (int) env('SIRAPI_WORKER_MAX_TIME', 50)),
        'worker_max_jobs' => max(1, (int) env('SIRAPI_WORKER_MAX_JOBS', 3)),
        'worker_memory_mb' => max(64, (int) env('SIRAPI_WORKER_MEMORY_MB', 256)),
        'lock_seconds' => max(60, (int) env('SIRAPI_PIPELINE_LOCK_SECONDS', 180)),
        'stale_after_seconds' => max(120, (int) env('SIRAPI_STALE_AFTER_SECONDS', 300)),
        'dispatch_on_upload' => filter_var(env('SIRAPI_DISPATCH_ON_UPLOAD', true), FILTER_VALIDATE_BOOL),
    ],

];