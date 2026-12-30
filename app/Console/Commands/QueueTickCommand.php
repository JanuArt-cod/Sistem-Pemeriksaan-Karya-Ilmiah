<?php

namespace App\Console\Commands;

use App\Domain\Inspection\ReportInspectionPipeline;
use App\Jobs\ProcessReportInspectionJob;
use App\Models\InspectionRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class QueueTickCommand extends Command
{
    protected $signature = 'sirapi:queue-tick {--recover-only : Hanya memulihkan run macet tanpa menjalankan worker antrean}';

    protected $description = 'Memulihkan pemeriksaan yang tertahan dan memproses antrean laporan PKL secara singkat (short-lived).';

    public function handle(ReportInspectionPipeline $pipeline): int
    {
        $connection = (string) config('sirapi.queue.connection', config('queue.default', 'database'));
        $queueName = (string) config('sirapi.queue.name', config('queue.connections.database.queue', 'default'));
        $maxTime = max(15, (int) config('sirapi.queue.worker_max_time_seconds', 50));
        $maxJobs = max(1, (int) config('sirapi.queue.worker_max_jobs', 3));
        $memoryMb = max(64, (int) config('sirapi.queue.worker_memory_mb', 256));
        $tries = max(1, (int) config('sirapi.queue.max_attempts', 3));
        $timeout = max(30, (int) config('sirapi.queue.timeout_seconds', 120));

        $lockSeconds = max(120, $timeout + $maxTime);
        $lock = Cache::lock('sirapi:queue-tick', $lockSeconds);

        if (! $lock->get()) {
            $this->info('Proses sirapi:queue-tick lain masih berjalan; tick ini dilewati.');

            return self::SUCCESS;
        }

        try {
            $recoveredIds = $pipeline->recoverStaleRuns();
            $orphanIds = $pipeline->findOrphanQueuedRunIds();

            $recoveredSet = array_fill_keys($recoveredIds, true);
            $orphanSet = array_fill_keys($orphanIds, true);
            $idsToDispatch = array_values(array_unique(array_merge($recoveredIds, $orphanIds)));

            if ($idsToDispatch !== []) {
                $runsToDispatch = InspectionRun::query()
                    ->whereIn('id', $idsToDispatch)
                    ->get();

                foreach ($runsToDispatch as $run) {
                    $delay = $run->next_retry_at !== null
                        ? max(0, $run->next_retry_at->getTimestamp() - now()->getTimestamp())
                        : 0;

                    $pending = ProcessReportInspectionJob::dispatch($run->id);

                    if ($delay > 0) {
                        $pending->delay($delay);
                    }

                    unset($pending);

                    if (isset($orphanSet[(int) $run->id]) && ! isset($recoveredSet[(int) $run->id])) {
                        $run->touch();

                        Log::warning('Run queued yatim ditemukan tanpa job aktif dan dijadwalkan ulang.', [
                            'inspection_run_id' => $run->id,
                            'report_version_id' => $run->report_version_id,
                        ]);
                    }
                }
            }

            $this->info('Run macet dijadwalkan ulang: '.count($recoveredIds));
            $this->info('Run queued yatim dijadwalkan ulang: '.count($orphanIds));

            if ((bool) $this->option('recover-only')) {
                return self::SUCCESS;
            }

            $driver = (string) config("queue.connections.{$connection}.driver", $connection);

            if (in_array($driver, ['sync', 'null'], true)) {
                $this->info("Driver antrean '{$driver}' tidak memerlukan worker terpisah.");

                return self::SUCCESS;
            }

            return Artisan::call('queue:work', [
                'connection' => $connection,
                '--queue' => $queueName,
                '--stop-when-empty' => true,
                '--max-time' => $maxTime,
                '--max-jobs' => $maxJobs,
                '--memory' => $memoryMb,
                '--tries' => $tries,
                '--timeout' => $timeout,
            ], $this->output);
        } finally {
            $lock->release();
        }
    }
}