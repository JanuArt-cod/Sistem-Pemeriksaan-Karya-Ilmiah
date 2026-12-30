<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Submissions\SubmissionService;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Controller;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccessLinkController extends Controller
{
    public function __construct(
        private readonly SubmissionService $submissionService,
    ) {}

    public function index(Request $request): Response
    {
        $search = Str::limit(trim((string) $request->query('q', '')), 100, '');
        $statusFilter = trim((string) $request->query('status', ''));

        if (! in_array($statusFilter, SubmissionStatus::values(), true)) {
            $statusFilter = '';
        }

        $query = Submission::query()
            ->with([
                'juknisVersion:id,version_number,title',
                'latestReportVersion',
            ])
            ->withCount('reportVersions');

        if ($search !== '') {
            $cleanSearch = trim(str_replace(['%', '_'], '', $search));

            if ($cleanSearch === '') {
                $query->whereRaw('1 = 0');
            } else {
                $like = '%'.$cleanSearch.'%';
                $query->where(static function ($subQuery) use ($like): void {
                    $subQuery->where('reference_number', 'like', $like)
                        ->orWhere('student_name', 'like', $like)
                        ->orWhere('class_name', 'like', $like)
                        ->orWhere('nis', 'like', $like)
                        ->orWhere('internship_place', 'like', $like)
                        ->orWhere('whatsapp', 'like', $like);
                });
            }
        }

        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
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
            'deleting' => (int) ($rawCounts[SubmissionStatus::Deleting->value] ?? 0),
        ];

        return response()
            ->view('admin.access-links.index', [
                'submissions' => $submissions,
                'statusCounts' => $statusCounts,
                'statuses' => SubmissionStatus::cases(),
                'search' => $search,
                'statusFilter' => $statusFilter,
            ])
            ->withHeaders($this->privateNoCacheHeaders());
    }

    public function regenerate(Request $request, Submission $submission): RedirectResponse
    {
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);

        $redirectTo = $request->input('redirect_to') === 'show' ? 'show' : 'index';
        $targetUrl = $this->resolveRedirectTarget($request, $submission, $redirectTo);

        try {
            $result = $this->submissionService->regenerateAccessToken(
                $submission,
                $admin,
                $request->ip()
            );
        } catch (ValidationException $exception) {
            $response = redirect($targetUrl)->with(
                'error',
                $exception->errors()['status'][0] ?? 'Tautan privat tidak dapat diterbitkan ulang saat ini.'
            );
            $response->headers->add($this->privateNoCacheHeaders());

            return $response;
        }

        /** @var Submission $updated */
        $updated = $result['submission'];
        $plainToken = (string) $result['plain_token'];
        $versionsCount = $updated->reportVersions()->count();
        $portalUrl = route('submissions.portal', ['token' => $plainToken]);
        $accessPageUrl = Route::has('submissions.access.create')
            ? route('submissions.access.create')
            : url('/akses-laporan');

        $issuedLink = [
            'submission_id' => $updated->getKey(),
            'reference_number' => $updated->reference_number,
            'student_name' => $updated->student_name,
            'class_name' => $updated->class_name,
            'nis' => $updated->nis,
            'internship_place' => $updated->internship_place,
            'status_label' => $updated->status->label(),
            'versions_count' => $versionsCount,
            'plain_token' => $plainToken,
            'portal_url' => $portalUrl,
            'access_page_url' => $accessPageUrl,
            'issued_at' => now()->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB',
        ];

        $response = redirect($targetUrl)
            ->with(
                'status',
                "Tautan privat baru untuk {$updated->reference_number} berhasil diterbitkan. Tautan lama sudah tidak berlaku — segera salin dan kirimkan kepada siswa."
            )
            ->with('issued_access_link', $issuedLink);
        $response->headers->add($this->privateNoCacheHeaders());

        return $response;
    }

    private function resolveRedirectTarget(
        Request $request,
        Submission $submission,
        string $redirectTo
    ): string {
        if ($redirectTo === 'show') {
            return route('admin.submissions.show', $submission);
        }

        $query = [];

        $search = Str::limit(trim((string) $request->input('q', '')), 100, '');
        if ($search !== '') {
            $query['q'] = $search;
        }

        $status = trim((string) $request->input('status', ''));
        if (in_array($status, SubmissionStatus::values(), true)) {
            $query['status'] = $status;
        }

        $pageRaw = trim((string) $request->input('page', ''));
        if (ctype_digit($pageRaw) && (int) $pageRaw > 1) {
            $query['page'] = (int) $pageRaw;
        }

        return route('admin.access-links.index', $query);
    }

    /**
     * @return array<string, string>
     */
    private function privateNoCacheHeaders(): array
    {
        return [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ];
    }
}