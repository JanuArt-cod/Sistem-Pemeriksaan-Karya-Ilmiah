<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Reporting\PdfReportGenerator;
use App\Domain\Submissions\SubmissionService;
use App\Enums\AdminCommentType;
use App\Enums\InspectionRunStatus;
use App\Enums\PdfReportStatus;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DeleteSubmissionRequest;
use App\Http\Requests\Admin\GeneratePdfReportRequest;
use App\Http\Requests\Admin\StoreAdminCommentRequest;
use App\Models\AdminComment;
use App\Models\AdminNotification;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\PdfReport;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubmissionController extends Controller
{
    public function __construct(
        private readonly SubmissionService $submissionService,
        private readonly PdfReportGenerator $pdfGenerator,
    ) {}

    public function index(Request $request): View
    {
        $search = Str::limit(trim((string) $request->query('q', '')), 100, '');
        $statusFilter = trim((string) $request->query('status', ''));

        if (! in_array($statusFilter, SubmissionStatus::values(), true)) {
            $statusFilter = '';
        }

        $juknisFilterRaw = trim((string) $request->query('juknis', ''));
        $juknisFilter = ctype_digit($juknisFilterRaw) ? (int) $juknisFilterRaw : null;

        $query = Submission::query()
            ->with([
                'juknisVersion:id,version_number,title',
                'latestReportVersion',
            ])
            ->withCount('reportVersions');

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(static function ($subQuery) use ($like): void {
                $subQuery->where('reference_number', 'like', $like)
                    ->orWhere('student_name', 'like', $like)
                    ->orWhere('class_name', 'like', $like)
                    ->orWhere('nis', 'like', $like)
                    ->orWhere('internship_place', 'like', $like);
            });
        }

        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        }

        if ($juknisFilter !== null) {
            $query->where('juknis_version_id', $juknisFilter);
        }

        $submissions = $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $rawCounts = Submission::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $statusCounts = [
            'total' => (int) $rawCounts->sum(),
            'active' => (int) ($rawCounts[SubmissionStatus::Active->value] ?? 0),
            'reopened' => (int) ($rawCounts[SubmissionStatus::Reopened->value] ?? 0),
            'approved' => (int) ($rawCounts[SubmissionStatus::Approved->value] ?? 0),
        ];

        $juknisVersions = JuknisVersion::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'version_number', 'title']);

        return view('admin.submissions.index', [
            'submissions' => $submissions,
            'statusCounts' => $statusCounts,
            'statuses' => SubmissionStatus::cases(),
            'juknisVersions' => $juknisVersions,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'juknisFilter' => $juknisFilter,
        ]);
    }

    public function show(Request $request, Submission $submission): Response
    {
        $admin = $this->authenticatedAdmin($request);

        $submission->load([
            'juknisVersion:id,version_number,title,status',
            'approvedBy:id,name',
            'reportVersions.inspectionRuns' => static fn ($query) => $query
                ->reorder('run_number', 'desc')
                ->with([
                    'findings' => static fn ($findingQuery) => $findingQuery->orderBy('id'),
                    'pdfReports' => static fn ($pdfQuery) => $pdfQuery
                        ->reorder('report_number', 'desc')
                        ->with('generator:id,name')
                        ->withCount(['findings', 'comments']),
                ]),
            'reportVersions.adminComments' => static fn ($query) => $query
                ->reorder('id', 'desc')
                ->with([
                    'user:id,name',
                    'finding:id,finding_code,is_ai_indicator,section_code,subsection_code,paragraph_code',
                ]),
            'notifications' => static fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
        ]);

        AdminNotification::query()
            ->where('user_id', $admin->getKey())
            ->where('submission_id', $submission->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()
            ->view('admin.submissions.show', [
                'submission' => $submission,
                'versions' => $submission->reportVersions,
                'notifications' => $submission->notifications,
                'commentTypes' => AdminCommentType::cases(),
            ])
            ->withHeaders([
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'Referrer-Policy' => 'no-referrer',
                'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            ]);
    }

    public function downloadVersion(
        Request $request,
        Submission $submission,
        ReportVersion $reportVersion
    ): StreamedResponse {
        $admin = $this->authenticatedAdmin($request);

        abort_unless((int) $reportVersion->submission_id === (int) $submission->getKey(), 404);

        $disk = Storage::disk($reportVersion->storage_disk);

        if (! $disk->exists($reportVersion->docx_path)) {
            abort(404, 'File laporan tidak ditemukan di penyimpanan privat.');
        }

        $downloadName = $this->sanitizeDownloadName($submission, $reportVersion);

        Log::channel('security')->info('Dokumen laporan DOCX diunduh admin.', [
            'user_id' => $admin->getKey(),
            'submission_id' => $submission->getKey(),
            'reference_number' => $submission->reference_number,
            'report_version_id' => $reportVersion->getKey(),
            'version_number' => $reportVersion->version_number,
            'ip' => $request->ip(),
        ]);

        return $disk->download($reportVersion->docx_path, $downloadName, [
            'Content-Type' => $reportVersion->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function storeComment(
        StoreAdminCommentRequest $request,
        Submission $submission,
        ReportVersion $reportVersion
    ): RedirectResponse {
        $admin = $this->authenticatedAdmin($request);

        abort_unless((int) $reportVersion->submission_id === (int) $submission->getKey(), 404);

        if ($submission->isDeleting()) {
            return redirect()
                ->route('admin.submissions.show', $submission)
                ->with('error', 'Pengajuan sedang dalam proses penghapusan dan tidak dapat menerima komentar baru.');
        }

        $type = AdminCommentType::from((string) $request->validated('comment_type'));
        $findingId = $request->validated('finding_id');

        $comment = AdminComment::query()->create([
            'report_version_id' => $reportVersion->getKey(),
            'finding_id' => $findingId !== null ? (int) $findingId : null,
            'user_id' => $admin->getKey(),
            'comment_type' => $type,
            'comment_text' => (string) $request->validated('comment_text'),
            'include_in_pdf' => $request->boolean('include_in_pdf', true),
        ]);

        Log::channel('security')->info('Catatan pembimbing ditambahkan.', [
            'user_id' => $admin->getKey(),
            'submission_id' => $submission->getKey(),
            'reference_number' => $submission->reference_number,
            'report_version_id' => $reportVersion->getKey(),
            'admin_comment_id' => $comment->getKey(),
            'comment_type' => $type->value,
            'has_finding' => $comment->finding_id !== null,
            'ip' => $request->ip(),
        ]);

        return redirect()
            ->route('admin.submissions.show', $submission)
            ->with('status', "Catatan pembimbing berhasil ditambahkan pada {$reportVersion->versionLabel()}.");
    }

    public function generatePdf(
        GeneratePdfReportRequest $request,
        Submission $submission,
        ReportVersion $reportVersion,
        InspectionRun $inspectionRun
    ): RedirectResponse {
        $admin = $this->authenticatedAdmin($request);

        abort_unless((int) $reportVersion->submission_id === (int) $submission->getKey(), 404);
        abort_unless((int) $inspectionRun->report_version_id === (int) $reportVersion->getKey(), 404);

        if ($submission->isDeleting()) {
            return redirect()
                ->route('admin.submissions.show', $submission)
                ->with('error', 'Pengajuan sedang dalam proses penghapusan dan tidak dapat membuat PDF baru.');
        }

        if ($inspectionRun->status !== InspectionRunStatus::Completed) {
            return redirect()
                ->route('admin.submissions.show', $submission)
                ->with('error', 'PDF tambahan hanya dapat dibuat dari hasil pemeriksaan yang sudah berstatus selesai.');
        }

        $commentIds = $request->selectedCommentIds();

        $report = $this->pdfGenerator->generateAdminUpdated(
            run: $inspectionRun,
            selectedFindingIds: [],
            selectedCommentIds: $commentIds,
            generatedBy: $admin,
        );

        Log::channel('security')->info('Pembuatan PDF tambahan pembimbing dijalankan.', [
            'user_id' => $admin->getKey(),
            'submission_id' => $submission->getKey(),
            'reference_number' => $submission->reference_number,
            'report_version_id' => $reportVersion->getKey(),
            'inspection_run_id' => $inspectionRun->getKey(),
            'pdf_report_id' => $report->getKey(),
            'report_number' => $report->report_number,
            'status' => $report->status->value,
            'includes_ai_indicators' => $report->includes_ai_indicators,
            'finding_count' => 0,
            'comment_count' => count($commentIds),
            'ip' => $request->ip(),
        ]);

        if ($report->status !== PdfReportStatus::Completed) {
            return redirect()
                ->route('admin.submissions.show', $submission)
                ->with('error', $report->generation_error ?? 'Gagal menyusun PDF tambahan pembimbing.');
        }

        return redirect()
            ->route('admin.submissions.show', $submission)
            ->with('status', "{$report->reportLabel()} (komentar pembimbing) untuk {$reportVersion->versionLabel()} berhasil dibuat.");
    }

    public function downloadPdf(
        Request $request,
        Submission $submission,
        ReportVersion $reportVersion,
        InspectionRun $inspectionRun,
        PdfReport $pdfReport
    ): StreamedResponse {
        $admin = $this->authenticatedAdmin($request);

        abort_unless((int) $reportVersion->submission_id === (int) $submission->getKey(), 404);
        abort_unless((int) $inspectionRun->report_version_id === (int) $reportVersion->getKey(), 404);
        abort_unless((int) $pdfReport->inspection_run_id === (int) $inspectionRun->getKey(), 404);
        abort_unless(
            $pdfReport->status === PdfReportStatus::Completed
                && $pdfReport->pdf_path !== null
                && ! str_contains($pdfReport->pdf_path, '..'),
            404,
            'Laporan PDF belum tersedia.'
        );

        $disk = Storage::disk($pdfReport->storage_disk);

        if (! $disk->exists($pdfReport->pdf_path)) {
            abort(404, 'File laporan PDF tidak ditemukan di penyimpanan privat.');
        }

        $downloadName = $this->sanitizePdfDownloadName($submission, $reportVersion, $inspectionRun, $pdfReport);

        Log::channel('security')->info('Laporan PDF pemeriksaan diunduh admin.', [
            'user_id' => $admin->getKey(),
            'submission_id' => $submission->getKey(),
            'reference_number' => $submission->reference_number,
            'report_version_id' => $reportVersion->getKey(),
            'inspection_run_id' => $inspectionRun->getKey(),
            'pdf_report_id' => $pdfReport->getKey(),
            'report_number' => $pdfReport->report_number,
            'includes_ai_indicators' => $pdfReport->includes_ai_indicators,
            'ip' => $request->ip(),
        ]);

        return $disk->download($pdfReport->pdf_path, $downloadName, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function approve(Request $request, Submission $submission): RedirectResponse
    {
        $admin = $this->authenticatedAdmin($request);

        try {
            $updated = $this->submissionService->approve($submission, $admin, $request->ip());
        } catch (ValidationException $exception) {
            return redirect()
                ->route('admin.submissions.show', $submission)
                ->with('error', $exception->errors()['status'][0] ?? 'Pengajuan tidak dapat disetujui.');
        }

        return redirect()
            ->route('admin.submissions.show', $updated)
            ->with('status', "Pengajuan {$updated->reference_number} berhasil disetujui. Upload revisi siswa kini dikunci.");
    }

    public function reopen(Request $request, Submission $submission): RedirectResponse
    {
        $admin = $this->authenticatedAdmin($request);

        try {
            $updated = $this->submissionService->reopen($submission, $admin, $request->ip());
        } catch (ValidationException $exception) {
            return redirect()
                ->route('admin.submissions.show', $submission)
                ->with('error', $exception->errors()['status'][0] ?? 'Pengajuan tidak dapat dibuka kembali.');
        }

        return redirect()
            ->route('admin.submissions.show', $updated)
            ->with('status', "Pengajuan {$updated->reference_number} berhasil dibuka kembali. Siswa dapat mengunggah revisi dengan versi juknis awal.");
    }

    public function destroy(DeleteSubmissionRequest $request, Submission $submission): RedirectResponse
    {
        $admin = $this->authenticatedAdmin($request);

        try {
            $result = $this->submissionService->deleteSubmission($submission, $admin, $request->ip());
        } catch (ValidationException $exception) {
            return redirect()
                ->route('admin.submissions.show', $submission)
                ->with('error', $exception->errors()['delete'][0] ?? 'Pengajuan belum dapat dihapus.');
        }

        return redirect()
            ->route('admin.submissions.index')
            ->with(
                'status',
                "Pengajuan {$result['reference_number']} berhasil dihapus permanen ({$result['versions_deleted']} versi laporan, {$result['files_deleted']} file privat dibersihkan)."
            );
    }

    private function authenticatedAdmin(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function sanitizeDownloadName(Submission $submission, ReportVersion $version): string
    {
        $name = basename(str_replace('\\', '/', $version->source_filename));
        $name = preg_replace('/[\x00-\x1F\x7F"\/\\\\]+/u', '_', $name) ?? '';
        $name = trim($name);

        if ($name !== '') {
            return $name;
        }

        return "{$submission->reference_number}-{$version->versionLabel()}.docx";
    }

    private function sanitizePdfDownloadName(
        Submission $submission,
        ReportVersion $version,
        InspectionRun $run,
        PdfReport $pdfReport
    ): string {
        $raw = sprintf(
            '%s-%s-run-%d-pdf-%d.pdf',
            $submission->reference_number,
            strtolower($version->versionLabel()),
            $run->run_number,
            $pdfReport->report_number
        );

        return preg_replace('/[^A-Za-z0-9._-]+/', '-', $raw) ?: 'laporan-pemeriksaan.pdf';
    }
}