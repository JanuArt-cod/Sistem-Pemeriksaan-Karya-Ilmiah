<?php

namespace App\Http\Controllers\Public;

use App\Domain\Submissions\SubmissionService;
use App\Enums\PdfReportStatus;
use App\Enums\PdfReportType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\AccessPortalRequest;
use App\Http\Requests\Public\StoreRevisionRequest;
use App\Http\Requests\Public\StoreSubmissionRequest;
use App\Models\InspectionRun;
use App\Models\PdfReport;
use App\Models\ReportVersion;
use App\Models\Submission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SubmissionController extends Controller
{
    public function __construct(
        private readonly SubmissionService $submissionService,
    ) {}

    public function create(): Response
    {
        $activeJuknis = $this->submissionService->activeJuknisVersion();

        return response()
            ->view('public.submissions.create', [
                'activeJuknis' => $activeJuknis,
            ])
            ->withHeaders($this->privateNoCacheHeaders());
    }

    public function store(StoreSubmissionRequest $request): RedirectResponse
    {
        $file = $request->file('document');

        abort_unless($file instanceof UploadedFile, 422, 'File laporan tidak valid.');

        $idemKey = null;
        $submissionKey = $request->validated('submission_key');

        if (is_string($submissionKey) && $submissionKey !== '') {
            $sessionHash = hash('sha256', $request->session()->getId());
            $idemKey = "submit_idem:{$sessionHash}:{$submissionKey}";

            if (! Cache::add($idemKey, true, now()->addMinutes(5))) {
                if ($request->session()->has('submission_receipt')) {
                    $request->session()->reflash();

                    return redirect()->route('submissions.receipt');
                }

                return redirect()
                    ->route('submissions.create')
                    ->with('status', 'Pengajuan dari formulir ini sudah diproses sebelumnya. Muat ulang halaman bila Anda ingin mengirim pengajuan baru.');
            }
        }

        try {
            $result = $this->submissionService->createSubmission([
                'student_name' => (string) $request->validated('student_name'),
                'class_name' => (string) $request->validated('class_name'),
                'nis' => (string) $request->validated('nis'),
                'internship_place' => (string) $request->validated('internship_place'),
                'whatsapp' => (string) $request->validated('whatsapp'),
            ], $file, $request->ip());
        } catch (Throwable $exception) {
            if ($idemKey !== null) {
                Cache::forget($idemKey);
            }

            throw $exception;
        }

        $submission = $result['submission']->loadMissing('juknisVersion:id,version_number,title');
        $reportVersion = $result['report_version'];

        $request->session()->flash('submission_receipt', [
            'reference_number' => $submission->reference_number,
            'portal_url' => route('submissions.portal', ['token' => $result['plain_token']]),
            'juknis_version' => $submission->juknisVersion?->version_number ?? '-',
            'juknis_title' => $submission->juknisVersion?->title ?? 'Pedoman PKL',
            'version_label' => $reportVersion->versionLabel(),
            'source_filename' => $reportVersion->source_filename,
            'file_size' => $reportVersion->formattedFileSize(),
            'uploaded_at' => $reportVersion->uploaded_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-',
        ]);

        return redirect()->route('submissions.receipt');
    }

    public function receipt(Request $request): Response|RedirectResponse
    {
        $receipt = $request->session()->get('submission_receipt');

        if (! is_array($receipt) || empty($receipt['portal_url'])) {
            return redirect()
                ->route('submissions.create')
                ->with('status', 'Halaman tautan privat hanya ditampilkan satu kali segera setelah pengajuan berhasil dibuat.');
        }

        return response()
            ->view('public.submissions.receipt', [
                'receipt' => $receipt,
            ])
            ->withHeaders($this->privateNoCacheHeaders());
    }

    public function accessForm(): Response
    {
        return response()
            ->view('public.submissions.access')
            ->withHeaders($this->privateNoCacheHeaders());
    }

    public function accessRedirect(AccessPortalRequest $request): RedirectResponse
    {
        $token = $request->extractedToken();

        if ($token === null || preg_match('/^[A-Za-z0-9_-]{32,128}$/', $token) !== 1) {
            $response = redirect()
                ->route('submissions.access.create')
                ->withInput($request->only('access_input'))
                ->withErrors([
                    'access_input' => 'Format token atau tautan privat tidak valid. Tempelkan tautan lengkap atau token privat asli Anda.',
                ]);
            $response->headers->add($this->privateNoCacheHeaders());

            return $response;
        }

        $submission = Submission::findByAccessToken($token);

        if (! $submission || $submission->isDeleting()) {
            Log::channel('security')->warning('Pencarian tautan privat publik gagal (token tidak ditemukan atau dicabut).', [
                'token_hash' => hash('sha256', $token),
                'ip' => $request->ip(),
            ]);

            $response = redirect()
                ->route('submissions.access.create')
                ->withInput($request->only('access_input'))
                ->withErrors([
                    'access_input' => 'Tautan atau token privat tidak ditemukan atau sudah tidak berlaku. Periksa kembali karakter tautan Anda, atau hubungi pembimbing PKL untuk menerbitkan ulang tautan baru.',
                ]);
            $response->headers->add($this->privateNoCacheHeaders());

            return $response;
        }

        $response = redirect()->route('submissions.portal', ['token' => $token]);
        $response->headers->add([
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);

        return $response;
    }

    public function portal(Request $request, string $token): Response
    {
        $submission = $this->findAccessibleSubmissionOrFail($token, $request, 'portal');
        $submission->load([
            'juknisVersion:id,version_number,title',
            'reportVersions.inspectionRuns' => static fn ($query) => $query
                ->reorder('run_number', 'desc')
                ->with([
                    'pdfReports' => static fn ($pdfQuery) => $pdfQuery
                        ->where('status', PdfReportStatus::Completed)
                        ->reorder('report_number', 'desc'),
                ]),
        ]);

        $pdfsByVersion = [];

        foreach ($submission->reportVersions as $version) {
            $items = [];

            foreach ($version->inspectionRuns as $run) {
                foreach ($run->pdfReports as $pdf) {
                    if (
                        $pdf->pdf_path === null
                        || trim($pdf->pdf_path) === ''
                        || str_contains($pdf->pdf_path, '..')
                        || ! Storage::disk($pdf->storage_disk)->exists($pdf->pdf_path)
                    ) {
                        continue;
                    }

                    $items[] = [
                        'id' => $pdf->getKey(),
                        'report_number' => $pdf->report_number,
                        'run_number' => $run->run_number,
                        'type_label' => $pdf->report_type->label(),
                        'is_admin_updated' => $pdf->report_type === PdfReportType::AdminUpdated,
                        'includes_ai_indicators' => (bool) $pdf->includes_ai_indicators,
                        'label' => "PDF #{$pdf->report_number} ({$pdf->report_type->label()})",
                        'short_label' => "PDF #{$pdf->report_number}",
                        'generated_at' => $pdf->generated_at,
                        'download_url' => route('submissions.versions.pdf.download', [
                            'token' => $token,
                            'versionNumber' => $version->version_number,
                            'pdfReport' => $pdf->getKey(),
                        ]),
                    ];
                }
            }

            $pdfsByVersion[$version->getKey()] = $items;
        }

        return response()
            ->view('public.submissions.portal', [
                'submission' => $submission,
                'versions' => $submission->reportVersions,
                'pdfsByVersion' => $pdfsByVersion,
                'token' => $token,
                'allowsRevision' => $submission->allowsRevisionUpload(),
            ])
            ->withHeaders($this->privateNoCacheHeaders());
    }

    public function storeRevision(StoreRevisionRequest $request, string $token): RedirectResponse
    {
        $submission = $this->findAccessibleSubmissionOrFail($token, $request, 'revision');
        $file = $request->file('document');

        abort_unless($file instanceof UploadedFile, 422, 'File laporan revisi tidak valid.');

        $idemKey = null;
        $submissionKey = $request->validated('submission_key');

        if (is_string($submissionKey) && $submissionKey !== '') {
            $tokenHash = Submission::hashAccessToken($token);
            $idemKey = "rev_idem:{$tokenHash}:{$submissionKey}";

            if (! Cache::add($idemKey, true, now()->addMinutes(5))) {
                return redirect()
                    ->route('submissions.portal', ['token' => $token])
                    ->with('status', 'Revisi dari formulir ini sudah diterima sebelumnya.');
            }
        }

        try {
            $version = $this->submissionService->uploadRevision($submission, $file, $request->ip());
        } catch (Throwable $exception) {
            if ($idemKey !== null) {
                Cache::forget($idemKey);
            }

            throw $exception;
        }

        return redirect()
            ->route('submissions.portal', ['token' => $token])
            ->with('status', "Revisi laporan {$version->versionLabel()} berhasil diunggah dan tersimpan secara aman.");
    }

    public function downloadVersion(Request $request, string $token, int $versionNumber): StreamedResponse
    {
        $submission = $this->findAccessibleSubmissionOrFail($token, $request, 'download');

        $reportVersion = $submission->reportVersions()
            ->where('version_number', $versionNumber)
            ->first();

        abort_unless($reportVersion instanceof ReportVersion, 404);

        $disk = Storage::disk($reportVersion->storage_disk);

        if (! $disk->exists($reportVersion->docx_path)) {
            abort(404, 'File laporan tidak ditemukan di penyimpanan privat.');
        }

        $downloadName = $this->sanitizeDownloadName($submission, $reportVersion);

        Log::channel('security')->info('Dokumen laporan DOCX diunduh siswa melalui tautan privat.', [
            'submission_id' => $submission->getKey(),
            'reference_number' => $submission->reference_number,
            'report_version_id' => $reportVersion->getKey(),
            'version_number' => $reportVersion->version_number,
            'ip' => $request->ip(),
        ]);

        return $disk->download($reportVersion->docx_path, $downloadName, array_merge(
            $this->privateNoCacheHeaders(),
            [
                'Content-Type' => $reportVersion->mime_type,
            ]
        ));
    }

    public function downloadPdf(Request $request, string $token, int $versionNumber, int $pdfReport): StreamedResponse
    {
        $submission = $this->findAccessibleSubmissionOrFail($token, $request, 'download_pdf');

        $reportVersion = $submission->reportVersions()
            ->where('version_number', $versionNumber)
            ->first();

        abort_unless($reportVersion instanceof ReportVersion, 404);

        $pdf = PdfReport::query()
            ->with('inspectionRun:id,report_version_id,run_number')
            ->whereKey($pdfReport)
            ->where('status', PdfReportStatus::Completed)
            ->whereHas('inspectionRun', static function ($query) use ($reportVersion): void {
                $query->where('report_version_id', $reportVersion->getKey());
            })
            ->first();

        abort_unless(
            $pdf instanceof PdfReport
                && $pdf->inspectionRun instanceof InspectionRun
                && $pdf->pdf_path !== null
                && trim($pdf->pdf_path) !== ''
                && ! str_contains($pdf->pdf_path, '..'),
            404,
            'Laporan PDF belum tersedia.'
        );

        $disk = Storage::disk($pdf->storage_disk);

        if (! $disk->exists($pdf->pdf_path)) {
            abort(404, 'File laporan PDF tidak ditemukan di penyimpanan privat.');
        }

        $run = $pdf->inspectionRun;
        $downloadName = $this->sanitizePdfDownloadName($submission, $reportVersion, $run, $pdf);

        Log::channel('security')->info('Laporan PDF pemeriksaan diunduh siswa melalui tautan privat.', [
            'submission_id' => $submission->getKey(),
            'reference_number' => $submission->reference_number,
            'report_version_id' => $reportVersion->getKey(),
            'version_number' => $reportVersion->version_number,
            'inspection_run_id' => $run->getKey(),
            'pdf_report_id' => $pdf->getKey(),
            'report_number' => $pdf->report_number,
            'includes_ai_indicators' => (bool) $pdf->includes_ai_indicators,
            'ip' => $request->ip(),
        ]);

        return $disk->download($pdf->pdf_path, $downloadName, array_merge(
            $this->privateNoCacheHeaders(),
            [
                'Content-Type' => 'application/pdf',
            ]
        ));
    }

    private function findAccessibleSubmissionOrFail(string $token, Request $request, string $action): Submission
    {
        $submission = Submission::findByAccessToken($token);

        if (! $submission || $submission->isDeleting()) {
            Log::channel('security')->warning('Akses tautan privat siswa ditolak (token tidak valid atau dicabut).', [
                'action' => $action,
                'token_hash' => hash('sha256', $token),
                'ip' => $request->ip(),
            ]);

            abort(404);
        }

        return $submission;
    }

    /**
     * @return array<string, string>
     */
    private function privateNoCacheHeaders(): array
    {
        return [
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
        ];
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