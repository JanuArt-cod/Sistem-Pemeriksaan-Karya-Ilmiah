<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Juknis\JuknisManagementService;
use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleSeverity;
use App\Enums\JuknisVersionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Juknis\DuplicateJuknisVersionRequest;
use App\Http\Requests\Admin\Juknis\StoreJuknisVersionRequest;
use App\Http\Requests\Admin\Juknis\UnlockJuknisVersionRequest;
use App\Http\Requests\Admin\Juknis\UpdateJuknisVersionRequest;
use App\Models\JuknisVersion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JuknisVersionController extends Controller
{
    public function __construct(
        private readonly JuknisManagementService $juknisService,
    ) {}

    public function index(): View
    {
        $versions = JuknisVersion::query()
            ->with('uploader:id,name')
            ->withCount([
                'rules',
                'rules as enabled_rules_count' => static fn ($query) => $query->where('is_enabled', true),
            ])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $activeVersion = $versions->first(
            static fn (JuknisVersion $version): bool => $version->status === JuknisVersionStatus::Active
        );

        return view('admin.juknis.index', [
            'versions' => $versions,
            'activeVersion' => $activeVersion,
        ]);
    }

    public function create(): View
    {
        return view('admin.juknis.create');
    }

    public function store(StoreJuknisVersionRequest $request): RedirectResponse
    {
        $admin = $this->authenticatedAdmin($request);
        $document = $request->file('document');

        abort_unless($document instanceof UploadedFile, 422, 'Dokumen pedoman tidak valid.');

        $version = $this->juknisService->createDraftVersion(
            $request->versionData(),
            $document,
            $admin
        );

        return redirect()
            ->route('admin.juknis.show', $version)
            ->with('status', "Versi draft {$version->version_number} berhasil dibuat. Tambahkan aturan pemeriksaan sebelum mengaktifkannya.");
    }

    public function show(Request $request, JuknisVersion $juknisVersion): View
    {
        $juknisVersion->load(['uploader:id,name', 'unlocker:id,name']);

        $categoryFilter = trim((string) $request->query('category', ''));
        if (! in_array($categoryFilter, InspectionRuleCategory::values(), true)) {
            $categoryFilter = '';
        }

        $enabledFilter = trim((string) $request->query('enabled', ''));
        if (! in_array($enabledFilter, ['1', '0'], true)) {
            $enabledFilter = '';
        }

        $rulesQuery = $juknisVersion->rules()->withExists([
            'ruleResults as has_rule_results',
            'findings as has_findings',
        ]);

        if ($categoryFilter !== '') {
            $rulesQuery->where('category', $categoryFilter);
        }

        if ($enabledFilter !== '') {
            $rulesQuery->where('is_enabled', $enabledFilter === '1');
        }

        $filteredRules = $rulesQuery->get();
        $allRules = $juknisVersion->rules()->get(['id', 'category', 'is_enabled']);

        $categoryCounts = [];
        foreach (InspectionRuleCategory::cases() as $category) {
            $categoryCounts[$category->value] = $allRules
                ->where('category', $category)
                ->count();
        }

        return view('admin.juknis.show', [
            'version' => $juknisVersion,
            'rules' => $filteredRules,
            'totalRulesCount' => $allRules->count(),
            'enabledRulesCount' => $allRules->where('is_enabled', true)->count(),
            'categoryCounts' => $categoryCounts,
            'categoryFilter' => $categoryFilter,
            'enabledFilter' => $enabledFilter,
            'categories' => InspectionRuleCategory::cases(),
            'checkMethods' => InspectionRuleCheckMethod::cases(),
            'severities' => InspectionRuleSeverity::cases(),
            'isEditable' => $juknisVersion->isEditable(),
            'isUnlocked' => $juknisVersion->isUnlocked(),
            'canBeUnlocked' => $juknisVersion->canBeUnlocked(),
            'isDeletable' => $juknisVersion->isDeletable(),
            'isUsedBySubmissions' => $juknisVersion->isUsedBySubmissions(),
            'ruleSetHash' => $juknisVersion->computeRuleSetHash(),
        ]);
    }

    public function edit(JuknisVersion $juknisVersion): View|RedirectResponse
    {
        if (! $juknisVersion->isEditable()) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', 'Versi juknis sedang terkunci. Buka kunci versi terlebih dahulu atau salin ke versi baru untuk membuat perubahan.');
        }

        return view('admin.juknis.edit', [
            'version' => $juknisVersion,
        ]);
    }

    public function update(
        UpdateJuknisVersionRequest $request,
        JuknisVersion $juknisVersion
    ): RedirectResponse {
        $admin = $this->authenticatedAdmin($request);
        $document = $request->file('document');

        try {
            $updated = $this->juknisService->updateDraftVersion(
                $juknisVersion,
                $request->versionData(),
                $document instanceof UploadedFile ? $document : null,
                $admin
            );
        } catch (LogicException $exception) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', $exception->getMessage());
        }

        $label = $updated->isDraft()
            ? "Versi draft {$updated->version_number}"
            : "Versi {$updated->version_number}";

        return redirect()
            ->route('admin.juknis.show', $updated)
            ->with('status', "{$label} berhasil diperbarui.");
    }

    public function destroy(Request $request, JuknisVersion $juknisVersion): RedirectResponse
    {
        $admin = $this->authenticatedAdmin($request);
        $versionNumber = $juknisVersion->version_number;

        try {
            $this->juknisService->deleteDraftVersion($juknisVersion, $admin);
        } catch (LogicException $exception) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.juknis.index')
            ->with('status', "Versi draft {$versionNumber} beserta dokumen sumbernya berhasil dihapus.");
    }

    public function downloadDocument(Request $request, JuknisVersion $juknisVersion): StreamedResponse
    {
        $admin = $this->authenticatedAdmin($request);
        $disk = Storage::disk($juknisVersion->storage_disk);

        if (! $disk->exists($juknisVersion->document_path)) {
            abort(404, 'Dokumen pedoman tidak ditemukan di penyimpanan privat.');
        }

        $downloadName = $this->sanitizeDownloadName($juknisVersion);

        Log::channel('security')->info('Dokumen pedoman juknis diunduh admin.', [
            'user_id' => $admin->getKey(),
            'juknis_version_id' => $juknisVersion->getKey(),
            'version_number' => $juknisVersion->version_number,
        ]);

        return $disk->download($juknisVersion->document_path, $downloadName, [
            'Content-Type' => $juknisVersion->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function activate(Request $request, JuknisVersion $juknisVersion): RedirectResponse
    {
        $admin = $this->authenticatedAdmin($request);

        try {
            $activated = $this->juknisService->activateVersion($juknisVersion, $admin);
        } catch (LogicException $exception) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.juknis.show', $activated)
            ->with('status', "Versi {$activated->version_number} berhasil diaktifkan. Versi ini sekarang terkunci sebagai acuan pengajuan baru.");
    }

    public function duplicate(
        DuplicateJuknisVersionRequest $request,
        JuknisVersion $juknisVersion
    ): RedirectResponse {
        $admin = $this->authenticatedAdmin($request);

        try {
            $clone = $this->juknisService->duplicateAsDraft(
                $juknisVersion,
                $request->versionData(),
                $admin
            );
        } catch (RuntimeException $exception) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.juknis.show', $clone)
            ->with('status', "Versi draft baru {$clone->version_number} berhasil dibuat dari salinan {$juknisVersion->version_number}.");
    }

    public function unlock(
        UnlockJuknisVersionRequest $request,
        JuknisVersion $juknisVersion
    ): RedirectResponse {
        $admin = $this->authenticatedAdmin($request);

        try {
            $unlocked = $this->juknisService->unlockVersion(
                $juknisVersion,
                $request->unlockReason(),
                $admin
            );
        } catch (LogicException $exception) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.juknis.show', $unlocked)
            ->with('status', "Kunci versi {$unlocked->version_number} berhasil dibuka sementara. Kunci kembali setelah perbaikan selesai.");
    }

    public function lock(Request $request, JuknisVersion $juknisVersion): RedirectResponse
    {
        $admin = $this->authenticatedAdmin($request);

        try {
            $locked = $this->juknisService->lockVersion($juknisVersion, $admin);
        } catch (LogicException $exception) {
            return redirect()
                ->route('admin.juknis.show', $juknisVersion)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.juknis.show', $locked)
            ->with('status', "Versi {$locked->version_number} berhasil dikunci kembali.");
    }

    private function authenticatedAdmin(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function sanitizeDownloadName(JuknisVersion $version): string
    {
        $name = basename(str_replace('\\', '/', $version->source_filename));
        $name = preg_replace('/[\x00-\x1F\x7F"\/\\\\]+/u', '_', $name) ?? '';
        $name = trim($name);

        if ($name !== '') {
            return $name;
        }

        $extension = strtolower(pathinfo($version->document_path, PATHINFO_EXTENSION)) ?: 'bin';

        return "juknis-{$version->version_number}.{$extension}";
    }
}