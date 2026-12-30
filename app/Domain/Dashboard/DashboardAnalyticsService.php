<?php

namespace App\Domain\Dashboard;

use App\Enums\FindingCategory;
use App\Enums\InspectionRunStatus;
use App\Enums\PdfReportStatus;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Models\AdminNotification;
use App\Models\JuknisVersion;
use App\Models\Submission;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardAnalyticsService
{
    /**
     * @var list<string>
     */
    private const STRUCTURE_CONTENT_CATEGORIES = [
        FindingCategory::Structure->value,
        FindingCategory::Content->value,
        FindingCategory::Reference->value,
        FindingCategory::ManualNote->value,
    ];

    /**
     * @var array<string, string>
     */
    private const SECTION_LABELS = [
        'BAB-I' => 'BAB I — Pendahuluan',
        'BAB-II' => 'BAB II — Tinjauan Umum',
        'BAB-III' => 'BAB III — Pembahasan',
        'BAB-IV' => 'BAB IV — Penutup',
        'COVER' => 'Halaman Sampul',
        'DAFTAR-PUSTAKA' => 'Daftar Pustaka',
        'LAMPIRAN' => 'Lampiran',
        'TIDAK-TERDETEKSI' => 'Lokasi belum dapat dipastikan',
    ];

    /**
     * @var list<string>
     */
    private const SECTION_ORDER = [
        'COVER',
        'BAB-I',
        'BAB-II',
        'BAB-III',
        'BAB-IV',
        'DAFTAR-PUSTAKA',
        'LAMPIRAN',
    ];

    /**
     * @param  array<string, mixed>  $raw
     * @return array{class_name: string, juknis_version_id: ?int, date_from: ?string, date_to: ?string}
     */
    public function normalizeFilters(array $raw): array
    {
        $className = mb_substr(trim((string) ($raw['class_name'] ?? '')), 0, 50, 'UTF-8');

        $juknisRaw = trim((string) ($raw['juknis_version_id'] ?? ''));
        $juknisId = ctype_digit($juknisRaw) && (int) $juknisRaw > 0 ? (int) $juknisRaw : null;

        $dateFrom = $this->parseValidDate($raw['date_from'] ?? null);
        $dateTo = $this->parseValidDate($raw['date_to'] ?? null);

        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return [
            'class_name' => $className,
            'juknis_version_id' => $juknisId,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
    }

    /**
     * @param  array{class_name?: string, juknis_version_id?: ?int, date_from?: ?string, date_to?: ?string}  $filters
     * @return array{
     *     total: int,
     *     new_reports: int,
     *     processing: int,
     *     needs_revision: int,
     *     failed: int,
     *     approved: int,
     *     deleting: int
     * }
     */
    public function summaryKpis(array $filters = []): array
    {
        $normalized = $this->normalizeFilters($filters);

        $latestVersionSub = DB::table('report_versions')
            ->selectRaw('submission_id, MAX(version_number) as max_version_number')
            ->groupBy('submission_id');

        $rows = $this->filteredSubmissionsQuery($normalized)
            ->leftJoinSub($latestVersionSub, 'latest_rv', function ($join): void {
                $join->on('submissions.id', '=', 'latest_rv.submission_id');
            })
            ->leftJoin('report_versions as rv', function ($join): void {
                $join->on('rv.submission_id', '=', 'submissions.id')
                    ->on('rv.version_number', '=', 'latest_rv.max_version_number');
            })
            ->select([
                'submissions.id',
                'submissions.status as submission_status',
                'rv.processing_status as latest_processing_status',
            ])
            ->get();

        $total = 0;
        $newReports = 0;
        $processing = 0;
        $needsRevision = 0;
        $failed = 0;
        $approved = 0;

        foreach ($rows as $row) {
            $total++;

            $subStatus = (string) ($row->submission_status ?? '');
            $procStatus = (string) ($row->latest_processing_status ?? '');

            if ($subStatus === SubmissionStatus::Approved->value) {
                $approved++;

                continue;
            }

            if ($procStatus === ReportProcessingStatus::Failed->value) {
                $failed++;
            } elseif (in_array($procStatus, [
                ReportProcessingStatus::Processing->value,
                ReportProcessingStatus::PdfGenerating->value,
            ], true)) {
                $processing++;
            } elseif (in_array($procStatus, [
                ReportProcessingStatus::Uploaded->value,
                ReportProcessingStatus::Queued->value,
                '',
            ], true)) {
                $newReports++;
            } elseif ($procStatus === ReportProcessingStatus::Completed->value) {
                $needsRevision++;
            }
        }

        $deleting = (int) DB::table('submissions')
            ->where('status', SubmissionStatus::Deleting->value)
            ->count();

        return [
            'total' => $total,
            'new_reports' => $newReports,
            'processing' => $processing,
            'needs_revision' => $needsRevision,
            'failed' => $failed,
            'approved' => $approved,
            'deleting' => $deleting,
        ];
    }

    /**
     * Statistik kondisi terkini: hanya run completed terakhir dari versi laporan terbaru tiap pengajuan.
     * Indikasi AI dipisahkan secara ketat dari temuan terkonfirmasi.
     *
     * @param  array{class_name?: string, juknis_version_id?: ?int, date_from?: ?string, date_to?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function currentSnapshot(array $filters = []): array
    {
        $normalized = $this->normalizeFilters($filters);

        $submissionIds = $this->filteredSubmissionsQuery($normalized)
            ->pluck('submissions.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $submissionsCount = count($submissionIds);

        if ($submissionsCount === 0) {
            return $this->emptySnapshot(0, 0);
        }

        $latestVersionSub = DB::table('report_versions')
            ->selectRaw('submission_id, MAX(version_number) as max_version_number')
            ->whereIn('submission_id', $submissionIds)
            ->groupBy('submission_id');

        $latestVersionIds = DB::table('report_versions as rv')
            ->joinSub($latestVersionSub, 'latest_rv', function ($join): void {
                $join->on('rv.submission_id', '=', 'latest_rv.submission_id')
                    ->on('rv.version_number', '=', 'latest_rv.max_version_number');
            })
            ->pluck('rv.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($latestVersionIds === []) {
            return $this->emptySnapshot($submissionsCount, 0);
        }

        $runIds = $this->latestCompletedRunsForVersions($latestVersionIds)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $completedVersionsCount = count($runIds);

        if ($completedVersionsCount === 0) {
            return $this->emptySnapshot($submissionsCount, 0);
        }

        $confirmedCategoryRows = DB::table('findings')
            ->whereIn('inspection_run_id', $runIds)
            ->where('is_ai_indicator', false)
            ->selectRaw('category, COUNT(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $aiTotal = (int) DB::table('findings')
            ->whereIn('inspection_run_id', $runIds)
            ->where('is_ai_indicator', true)
            ->count();

        $byCategory = [
            FindingCategory::Format->value => [
                'label' => FindingCategory::Format->label(),
                'total' => (int) ($confirmedCategoryRows[FindingCategory::Format->value] ?? 0),
            ],
            FindingCategory::Structure->value => [
                'label' => FindingCategory::Structure->label(),
                'total' => (int) ($confirmedCategoryRows[FindingCategory::Structure->value] ?? 0),
            ],
            FindingCategory::Content->value => [
                'label' => FindingCategory::Content->label(),
                'total' => (int) ($confirmedCategoryRows[FindingCategory::Content->value] ?? 0),
            ],
            FindingCategory::Language->value => [
                'label' => FindingCategory::Language->label(),
                'total' => (int) ($confirmedCategoryRows[FindingCategory::Language->value] ?? 0),
            ],
            FindingCategory::Reference->value => [
                'label' => FindingCategory::Reference->label(),
                'total' => (int) ($confirmedCategoryRows[FindingCategory::Reference->value] ?? 0),
            ],
            FindingCategory::ManualNote->value => [
                'label' => FindingCategory::ManualNote->label(),
                'total' => (int) ($confirmedCategoryRows[FindingCategory::ManualNote->value] ?? 0),
            ],
        ];

        $languageTotal = $byCategory[FindingCategory::Language->value]['total'];
        $formatTotal = $byCategory[FindingCategory::Format->value]['total'];
        $structureContentTotal = 0;

        foreach (self::STRUCTURE_CONTENT_CATEGORIES as $cat) {
            $structureContentTotal += $byCategory[$cat]['total'];
        }

        $confirmedTotal = $languageTotal + $formatTotal + $structureContentTotal;

        $severityRows = DB::table('findings')
            ->whereIn('inspection_run_id', $runIds)
            ->where('is_ai_indicator', false)
            ->selectRaw('severity, COUNT(*) as total')
            ->groupBy('severity')
            ->pluck('total', 'severity');

        $severityTones = [
            'red' => (int) ($severityRows['critical'] ?? 0) + (int) ($severityRows['high'] ?? 0),
            'yellow' => (int) ($severityRows['medium'] ?? 0) + (int) ($severityRows['low'] ?? 0),
            'neutral' => (int) ($severityRows['info'] ?? 0),
        ];

        $sectionRows = DB::table('findings')
            ->whereIn('inspection_run_id', $runIds)
            ->where('is_ai_indicator', false)
            ->selectRaw("COALESCE(NULLIF(TRIM(section_code), ''), 'TIDAK-TERDETEKSI') as section_key, category, COUNT(*) as total")
            ->groupBy('section_key', 'category')
            ->get();

        $sections = [];

        foreach ($sectionRows as $row) {
            $key = (string) $row->section_key;
            $cat = (string) $row->category;
            $count = (int) $row->total;

            if (! isset($sections[$key])) {
                $sections[$key] = [
                    'code' => $key,
                    'label' => self::SECTION_LABELS[$key] ?? $key,
                    'total' => 0,
                    'structure_content' => 0,
                    'format' => 0,
                    'language' => 0,
                ];
            }

            $sections[$key]['total'] += $count;

            if ($cat === FindingCategory::Format->value) {
                $sections[$key]['format'] += $count;
            } elseif ($cat === FindingCategory::Language->value) {
                $sections[$key]['language'] += $count;
            } else {
                $sections[$key]['structure_content'] += $count;
            }
        }

        uksort($sections, static function (string $a, string $b): int {
            if ($a === 'TIDAK-TERDETEKSI') {
                return 1;
            }
            if ($b === 'TIDAK-TERDETEKSI') {
                return -1;
            }

            $posA = array_search($a, self::SECTION_ORDER, true);
            $posB = array_search($b, self::SECTION_ORDER, true);

            if ($posA !== false && $posB !== false) {
                return $posA <=> $posB;
            }
            if ($posA !== false) {
                return -1;
            }
            if ($posB !== false) {
                return 1;
            }

            return strcmp($a, $b);
        });

        return [
            'sample' => [
                'submissions_in_scope' => $submissionsCount,
                'versions_with_completed_run' => $completedVersionsCount,
                'versions_without_completed_run' => max(0, $submissionsCount - $completedVersionsCount),
            ],
            'confirmed_total' => $confirmedTotal,
            'ai_total' => $aiTotal,
            'groups' => [
                [
                    'key' => 'language',
                    'label' => 'Bahasa & EYD',
                    'total' => $languageTotal,
                    'bar_class' => 'bg-amber-500',
                ],
                [
                    'key' => 'format',
                    'label' => 'Format Dokumen',
                    'total' => $formatTotal,
                    'bar_class' => 'bg-teal-600',
                ],
                [
                    'key' => 'structure_content',
                    'label' => 'Struktur, Substansi & Referensi',
                    'total' => $structureContentTotal,
                    'bar_class' => 'bg-sky-600',
                ],
            ],
            'by_category' => $byCategory,
            'severity_tones' => $severityTones,
            'by_section' => array_values($sections),
        ];
    }

    /**
     * Statistik perkembangan lintas versi (V1, V2, V3, dst.).
     * Setiap versi diwakili maksimal satu run completed terakhir agar re-run tidak menggandakan angka.
     *
     * @param  array{class_name?: string, juknis_version_id?: ?int, date_from?: ?string, date_to?: ?string}  $filters
     * @return array{
     *     submissions_in_scope: int,
     *     versions_counted: int,
     *     series: list<array<string, int|float|string>>
     * }
     */
    public function historicalProgress(array $filters = []): array
    {
        $normalized = $this->normalizeFilters($filters);

        $submissionIds = $this->filteredSubmissionsQuery($normalized)
            ->pluck('submissions.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $submissionsCount = count($submissionIds);

        if ($submissionsCount === 0) {
            return [
                'submissions_in_scope' => 0,
                'versions_counted' => 0,
                'series' => [],
            ];
        }

        $versions = DB::table('report_versions')
            ->whereIn('submission_id', $submissionIds)
            ->select(['id', 'version_number'])
            ->get();

        if ($versions->isEmpty()) {
            return [
                'submissions_in_scope' => $submissionsCount,
                'versions_counted' => 0,
                'series' => [],
            ];
        }

        $versionNumberById = [];
        $versionIds = [];

        foreach ($versions as $version) {
            $id = (int) $version->id;
            $versionIds[] = $id;
            $versionNumberById[$id] = (int) $version->version_number;
        }

        $runs = $this->latestCompletedRunsForVersions($versionIds);

        if ($runs->isEmpty()) {
            return [
                'submissions_in_scope' => $submissionsCount,
                'versions_counted' => 0,
                'series' => [],
            ];
        }

        $runIds = [];
        $versionNumberByRunId = [];
        $buckets = [];

        foreach ($runs as $run) {
            $runId = (int) $run->id;
            $versionNumber = $versionNumberById[(int) $run->report_version_id] ?? 0;

            if ($versionNumber <= 0) {
                continue;
            }

            $runIds[] = $runId;
            $versionNumberByRunId[$runId] = $versionNumber;

            if (! isset($buckets[$versionNumber])) {
                $buckets[$versionNumber] = [
                    'version_number' => $versionNumber,
                    'version_label' => "V{$versionNumber}",
                    'report_count' => 0,
                    'confirmed_total' => 0,
                    'language_total' => 0,
                    'format_total' => 0,
                    'structure_content_total' => 0,
                    'ai_total' => 0,
                ];
            }

            $buckets[$versionNumber]['report_count']++;
        }

        if ($runIds !== []) {
            $findingRows = DB::table('findings')
                ->whereIn('inspection_run_id', $runIds)
                ->selectRaw('inspection_run_id, is_ai_indicator, category, COUNT(*) as total')
                ->groupBy('inspection_run_id', 'is_ai_indicator', 'category')
                ->get();

            foreach ($findingRows as $row) {
                $runId = (int) $row->inspection_run_id;
                $versionNumber = $versionNumberByRunId[$runId] ?? null;

                if ($versionNumber === null || ! isset($buckets[$versionNumber])) {
                    continue;
                }

                $count = (int) $row->total;
                $isAi = (bool) $row->is_ai_indicator;
                $category = (string) $row->category;

                if ($isAi) {
                    $buckets[$versionNumber]['ai_total'] += $count;

                    continue;
                }

                $buckets[$versionNumber]['confirmed_total'] += $count;

                if ($category === FindingCategory::Language->value) {
                    $buckets[$versionNumber]['language_total'] += $count;
                } elseif ($category === FindingCategory::Format->value) {
                    $buckets[$versionNumber]['format_total'] += $count;
                } else {
                    $buckets[$versionNumber]['structure_content_total'] += $count;
                }
            }
        }

        ksort($buckets);

        $series = [];

        foreach ($buckets as $bucket) {
            $reportCount = max(1, (int) $bucket['report_count']);
            $bucket['avg_confirmed'] = round(((int) $bucket['confirmed_total']) / $reportCount, 1);
            $bucket['avg_ai'] = round(((int) $bucket['ai_total']) / $reportCount, 1);
            $series[] = $bucket;
        }

        return [
            'submissions_in_scope' => $submissionsCount,
            'versions_counted' => count($runIds),
            'series' => $series,
        ];
    }

    /**
     * @return array{
     *     active_runs: int,
     *     failed_runs: int,
     *     orphaned_queued: int,
     *     stale_processing: int,
     *     deleting_submissions: int,
     *     needs_attention: bool
     * }
     */
    public function queueAttention(): array
    {
        $staleSeconds = max(60, (int) config('sirapi.queue.stale_after_seconds', 300));
        $processingCutoff = now()->subSeconds($staleSeconds);
        $queuedCutoff = now()->subSeconds(max(600, $staleSeconds * 2));

        $activeStatuses = [
            InspectionRunStatus::Queued->value,
            InspectionRunStatus::Processing->value,
            InspectionRunStatus::GeneratingPdf->value,
        ];
        $runningStatuses = [
            InspectionRunStatus::Processing->value,
            InspectionRunStatus::GeneratingPdf->value,
        ];

        $activeRuns = (int) DB::table('inspection_runs')
            ->whereIn('status', $activeStatuses)
            ->count();

        $failedRuns = (int) DB::table('inspection_runs')
            ->where('status', InspectionRunStatus::Failed->value)
            ->count();

        $orphanedQueued = (int) DB::table('inspection_runs')
            ->where('status', InspectionRunStatus::Queued->value)
            ->where('created_at', '<=', $queuedCutoff)
            ->where(static function ($query) use ($queuedCutoff): void {
                $query->whereNull('next_retry_at')
                    ->orWhere('next_retry_at', '<=', $queuedCutoff);
            })
            ->count();

        $staleProcessing = (int) DB::table('inspection_runs')
            ->whereIn('status', $runningStatuses)
            ->where('updated_at', '<=', $processingCutoff)
            ->count();

        $deletingSubmissions = (int) DB::table('submissions')
            ->where('status', SubmissionStatus::Deleting->value)
            ->count();

        return [
            'active_runs' => $activeRuns,
            'failed_runs' => $failedRuns,
            'orphaned_queued' => $orphanedQueued,
            'stale_processing' => $staleProcessing,
            'deleting_submissions' => $deletingSubmissions,
            'needs_attention' => ($failedRuns + $orphanedQueued + $staleProcessing + $deletingSubmissions) > 0,
        ];
    }

    /**
     * Agregasi ukuran penyimpanan dari metadata database tanpa scan filesystem.
     *
     * @return array{
     *     docx_count: int,
     *     docx_bytes: int,
     *     pdf_count: int,
     *     pdf_bytes: int,
     *     total_bytes: int,
     *     formatted_docx: string,
     *     formatted_pdf: string,
     *     formatted_total: string
     * }
     */
    public function storageSummary(): array
    {
        $docxCount = (int) DB::table('report_versions')->count();
        $docxBytes = (int) (DB::table('report_versions')->sum('file_size_bytes') ?? 0);

        $pdfCount = (int) DB::table('pdf_reports')
            ->where('status', PdfReportStatus::Completed->value)
            ->count();
        $pdfBytes = (int) (DB::table('pdf_reports')
            ->where('status', PdfReportStatus::Completed->value)
            ->sum('file_size_bytes') ?? 0);

        $totalBytes = $docxBytes + $pdfBytes;

        return [
            'docx_count' => $docxCount,
            'docx_bytes' => $docxBytes,
            'pdf_count' => $pdfCount,
            'pdf_bytes' => $pdfBytes,
            'total_bytes' => $totalBytes,
            'formatted_docx' => self::formatBytes($docxBytes),
            'formatted_pdf' => self::formatBytes($pdfBytes),
            'formatted_total' => self::formatBytes($totalBytes),
        ];
    }

    /**
     * @return array{juknis: ?JuknisVersion, enabled_rules_count: int}
     */
    public function activeJuknisSummary(): array
    {
        $juknis = JuknisVersion::query()
            ->where('status', 'active')
            ->first(['id', 'version_number', 'title', 'status', 'published_at']);

        if ($juknis === null) {
            return [
                'juknis' => null,
                'enabled_rules_count' => 0,
            ];
        }

        $enabledRulesCount = (int) DB::table('inspection_rules')
            ->where('juknis_version_id', $juknis->id)
            ->where('is_enabled', true)
            ->count();

        return [
            'juknis' => $juknis,
            'enabled_rules_count' => $enabledRulesCount,
        ];
    }

    /**
     * @return Collection<int, array{submission: Submission, confirmed_count: ?int, ai_count: ?int}>
     */
    public function recentSubmissions(int $limit = 6): Collection
    {
        $submissions = Submission::query()
            ->where('status', '!=', SubmissionStatus::Deleting->value)
            ->with([
                'juknisVersion:id,version_number,title',
                'latestReportVersion',
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get();

        $latestVersionIds = $submissions
            ->map(static fn (Submission $s): ?int => $s->latestReportVersion?->id)
            ->filter(static fn (?int $id): bool => $id !== null)
            ->values()
            ->all();

        $countsByVersionId = [];

        if ($latestVersionIds !== []) {
            $runs = $this->latestCompletedRunsForVersions($latestVersionIds);

            if ($runs->isNotEmpty()) {
                $versionByRunId = [];
                foreach ($runs as $run) {
                    $versionId = (int) $run->report_version_id;
                    $versionByRunId[(int) $run->id] = $versionId;
                    $countsByVersionId[$versionId] = ['confirmed' => 0, 'ai' => 0];
                }

                $findingTotals = DB::table('findings')
                    ->whereIn('inspection_run_id', array_keys($versionByRunId))
                    ->selectRaw('inspection_run_id, is_ai_indicator, COUNT(*) as total')
                    ->groupBy('inspection_run_id', 'is_ai_indicator')
                    ->get();

                foreach ($findingTotals as $row) {
                    $versionId = $versionByRunId[(int) $row->inspection_run_id] ?? null;
                    if ($versionId === null) {
                        continue;
                    }

                    if ((bool) $row->is_ai_indicator) {
                        $countsByVersionId[$versionId]['ai'] = (int) $row->total;
                    } else {
                        $countsByVersionId[$versionId]['confirmed'] = (int) $row->total;
                    }
                }
            }
        }

        return $submissions->map(static function (Submission $submission) use ($countsByVersionId): array {
            $versionId = $submission->latestReportVersion?->id;
            $counts = ($versionId !== null && isset($countsByVersionId[$versionId]))
                ? $countsByVersionId[$versionId]
                : null;

            return [
                'submission' => $submission,
                'confirmed_count' => $counts['confirmed'] ?? null,
                'ai_count' => $counts['ai'] ?? null,
            ];
        });
    }

    /**
     * @return Collection<int, AdminNotification>
     */
    public function recentNotifications(User $admin, int $limit = 6): Collection
    {
        return AdminNotification::query()
            ->where('user_id', $admin->getKey())
            ->with('submission:id,reference_number,student_name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get();
    }

    /**
     * @return array{classes: list<string>, juknis_versions: Collection<int, JuknisVersion>}
     */
    public function filterOptions(): array
    {
        $classes = Submission::query()
            ->where('status', '!=', SubmissionStatus::Deleting->value)
            ->whereNotNull('class_name')
            ->where('class_name', '!=', '')
            ->distinct()
            ->orderBy('class_name')
            ->pluck('class_name')
            ->map(static fn ($c): string => (string) $c)
            ->values()
            ->all();

        $juknisVersions = JuknisVersion::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'version_number', 'title', 'status']);

        return [
            'classes' => $classes,
            'juknis_versions' => $juknisVersions,
        ];
    }

    public static function formatBytes(int $bytes): string
    {
        $safe = max(0, $bytes);

        if ($safe < 1024) {
            return "{$safe} B";
        }

        if ($safe < 1048576) {
            return number_format($safe / 1024, 1, ',', '.').' KB';
        }

        return number_format($safe / 1048576, 2, ',', '.').' MB';
    }

    /**
     * @param  array{class_name: string, juknis_version_id: ?int, date_from: ?string, date_to: ?string}  $filters
     */
    private function filteredSubmissionsQuery(array $filters): Builder
    {
        $query = Submission::query()
            ->where('submissions.status', '!=', SubmissionStatus::Deleting->value);

        if ($filters['class_name'] !== '') {
            $query->where('submissions.class_name', $filters['class_name']);
        }

        if ($filters['juknis_version_id'] !== null) {
            $query->where('submissions.juknis_version_id', $filters['juknis_version_id']);
        }

        $appTimezone = (string) config('app.timezone', 'UTC');

        if ($filters['date_from'] !== null) {
            $from = Carbon::createFromFormat('!Y-m-d', $filters['date_from'], 'Asia/Jakarta')
                ->startOfDay()
                ->timezone($appTimezone);
            $query->where('submissions.created_at', '>=', $from);
        }

        if ($filters['date_to'] !== null) {
            $to = Carbon::createFromFormat('!Y-m-d', $filters['date_to'], 'Asia/Jakarta')
                ->endOfDay()
                ->timezone($appTimezone);
            $query->where('submissions.created_at', '<=', $to);
        }

        return $query;
    }

    /**
     * @param  list<int>  $versionIds
     * @return Collection<int, object{id: int|string, report_version_id: int|string}>
     */
    private function latestCompletedRunsForVersions(array $versionIds): Collection
    {
        if ($versionIds === []) {
            return collect();
        }

        $latestRunSub = DB::table('inspection_runs')
            ->selectRaw('report_version_id, MAX(run_number) as max_run_number')
            ->where('status', InspectionRunStatus::Completed->value)
            ->whereIn('report_version_id', $versionIds)
            ->groupBy('report_version_id');

        return DB::table('inspection_runs as ir')
            ->joinSub($latestRunSub, 'latest_ir', function ($join): void {
                $join->on('ir.report_version_id', '=', 'latest_ir.report_version_id')
                    ->on('ir.run_number', '=', 'latest_ir.max_run_number');
            })
            ->where('ir.status', InspectionRunStatus::Completed->value)
            ->select(['ir.id', 'ir.report_version_id'])
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySnapshot(int $submissionsCount, int $completedVersionsCount): array
    {
        $byCategory = [];

        foreach ([
            FindingCategory::Format,
            FindingCategory::Structure,
            FindingCategory::Content,
            FindingCategory::Language,
            FindingCategory::Reference,
            FindingCategory::ManualNote,
        ] as $category) {
            $byCategory[$category->value] = [
                'label' => $category->label(),
                'total' => 0,
            ];
        }

        return [
            'sample' => [
                'submissions_in_scope' => $submissionsCount,
                'versions_with_completed_run' => $completedVersionsCount,
                'versions_without_completed_run' => max(0, $submissionsCount - $completedVersionsCount),
            ],
            'confirmed_total' => 0,
            'ai_total' => 0,
            'groups' => [
                ['key' => 'language', 'label' => 'Bahasa & EYD', 'total' => 0, 'bar_class' => 'bg-amber-500'],
                ['key' => 'format', 'label' => 'Format Dokumen', 'total' => 0, 'bar_class' => 'bg-teal-600'],
                ['key' => 'structure_content', 'label' => 'Struktur, Substansi & Referensi', 'total' => 0, 'bar_class' => 'bg-sky-600'],
            ],
            'by_category' => $byCategory,
            'severity_tones' => ['red' => 0, 'yellow' => 0, 'neutral' => 0],
            'by_section' => [],
        ];
    }

    private function parseValidDate(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        if ($trimmed === '') {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);

        if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            return null;
        }

        return $trimmed;
    }
}