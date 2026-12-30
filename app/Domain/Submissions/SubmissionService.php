<?php

namespace App\Domain\Submissions;

use App\Domain\Inspection\ReportInspectionPipeline;
use App\Enums\AdminNotificationType;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Jobs\ProcessReportInspectionJob;
use App\Models\AdminNotification;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SubmissionService
{
    public const STORAGE_DISK = 'private';

    public const STORAGE_DIR = 'submissions';

    private const REFERENCE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const REFERENCE_RANDOM_LENGTH = 8;

    public function __construct(
        private readonly SubmissionDocxValidator $validator = new SubmissionDocxValidator(),
        private readonly ReportInspectionPipeline $pipeline = new ReportInspectionPipeline(),
    ) {}

    public function activeJuknisVersion(): ?JuknisVersion
    {
        return JuknisVersion::query()
            ->active()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Membuat pengajuan pertama siswa, mengunci versi juknis aktif,
     * menyimpan V1 DOCX secara privat, dan mengembalikan token asli sekali saja.
     *
     * @param  array{
     *     student_name: string,
     *     class_name: string,
     *     nis: string,
     *     internship_place: string,
     *     whatsapp: string
     * }  $data
     * @return array{
     *     submission: Submission,
     *     report_version: ReportVersion,
     *     plain_token: string,
     *     inspection_run: InspectionRun|null
     * }
     *
     * @throws ValidationException
     */
    public function createSubmission(array $data, UploadedFile $file, ?string $ip = null): array
    {
        if (! $this->activeJuknisVersion()) {
            throw ValidationException::withMessages([
                'document' => 'Pengajuan belum dapat diterima karena belum ada versi juknis aktif. Silakan hubungi pembimbing PKL.',
            ]);
        }

        $metadata = $this->validator->validate($file, 'document');
        $storedPath = $this->storePrivateDocx($file);

        try {
            $result = DB::transaction(function () use ($data, $metadata, $storedPath): array {
                $activeJuknis = JuknisVersion::query()
                    ->active()
                    ->lockForUpdate()
                    ->orderByDesc('published_at')
                    ->orderByDesc('id')
                    ->first();

                if (! $activeJuknis) {
                    throw ValidationException::withMessages([
                        'document' => 'Pengajuan belum dapat diterima karena belum ada versi juknis aktif. Silakan hubungi pembimbing PKL.',
                    ]);
                }

                $referenceNumber = $this->generateUniqueReferenceNumber();
                [$plainToken, $tokenHash] = $this->generateUniqueAccessTokenPair();

                $submission = Submission::query()->create([
                    'reference_number' => $referenceNumber,
                    'access_token_hash' => $tokenHash,
                    'juknis_version_id' => $activeJuknis->getKey(),
                    'student_name' => trim($data['student_name']),
                    'class_name' => trim($data['class_name']),
                    'nis' => trim($data['nis']),
                    'internship_place' => trim($data['internship_place']),
                    'whatsapp' => $this->normalizeWhatsapp($data['whatsapp']),
                    'status' => SubmissionStatus::Active,
                ]);

                $reportVersion = ReportVersion::query()->create([
                    'submission_id' => $submission->getKey(),
                    'version_number' => 1,
                    'source_filename' => $metadata['safe_original_name'],
                    'storage_disk' => self::STORAGE_DISK,
                    'docx_path' => $storedPath,
                    'mime_type' => $metadata['mime_type'],
                    'file_size_bytes' => $metadata['file_size_bytes'],
                    'sha256' => $metadata['sha256'],
                    'processing_status' => ReportProcessingStatus::Uploaded,
                    'uploaded_at' => now(),
                ]);

                $this->notifyAdmin(
                    AdminNotificationType::NewSubmission,
                    "Pengajuan Baru ({$submission->reference_number})",
                    "Laporan V1 kelas {$submission->class_name} berhasil diterima dan mengunci juknis v{$activeJuknis->version_number}.",
                    $submission,
                    $reportVersion
                );

                $inspectionRun = $this->shouldDispatchOnUpload()
                    ? $this->pipeline->enqueue($reportVersion)
                    : null;

                return [
                    'submission' => $submission,
                    'report_version' => $reportVersion->fresh() ?? $reportVersion,
                    'plain_token' => $plainToken,
                    'inspection_run' => $inspectionRun,
                ];
            });
        } catch (Throwable $exception) {
            $this->cleanupPrivateFile($storedPath);
            throw $exception;
        }

        if ($result['inspection_run'] instanceof InspectionRun) {
            $this->dispatchInspectionJob(
                $result['inspection_run'],
                $result['report_version'],
                'submission_upload'
            );
        }

        Log::channel('security')->info('Pengajuan laporan siswa baru diterima.', [
            'submission_id' => $result['submission']->getKey(),
            'reference_number' => $result['submission']->reference_number,
            'juknis_version_id' => $result['submission']->juknis_version_id,
            'report_version_id' => $result['report_version']->getKey(),
            'inspection_run_id' => $result['inspection_run']?->getKey(),
            'queued' => $result['inspection_run'] !== null,
            'file_size_bytes' => $result['report_version']->file_size_bytes,
            'ip' => $ip,
        ]);

        return $result;
    }

    /**
     * Menambahkan versi DOCX revisi baru pada pengajuan yang masih aktif/dibuka kembali.
     *
     * @throws ValidationException
     */
    public function uploadRevision(Submission $submission, UploadedFile $file, ?string $ip = null): ReportVersion
    {
        $this->assertAllowsRevision($submission);

        $metadata = $this->validator->validate($file, 'document');
        $storedPath = $this->storePrivateDocx($file);

        try {
            $txResult = DB::transaction(function () use ($submission, $metadata, $storedPath): array {
                $locked = Submission::query()
                    ->whereKey($submission->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertAllowsRevision($locked);

                $nextVersion = ((int) ReportVersion::query()
                    ->where('submission_id', $locked->getKey())
                    ->max('version_number')) + 1;

                $version = ReportVersion::query()->create([
                    'submission_id' => $locked->getKey(),
                    'version_number' => $nextVersion,
                    'source_filename' => $metadata['safe_original_name'],
                    'storage_disk' => self::STORAGE_DISK,
                    'docx_path' => $storedPath,
                    'mime_type' => $metadata['mime_type'],
                    'file_size_bytes' => $metadata['file_size_bytes'],
                    'sha256' => $metadata['sha256'],
                    'processing_status' => ReportProcessingStatus::Uploaded,
                    'uploaded_at' => now(),
                ]);

                $this->notifyAdmin(
                    AdminNotificationType::NewSubmission,
                    "Revisi V{$nextVersion} ({$locked->reference_number})",
                    "Revisi laporan V{$nextVersion} kelas {$locked->class_name} berhasil diunggah pada pengajuan yang sama.",
                    $locked,
                    $version
                );

                $inspectionRun = $this->shouldDispatchOnUpload()
                    ? $this->pipeline->enqueue($version)
                    : null;

                return [
                    'report_version' => $version->fresh() ?? $version,
                    'inspection_run' => $inspectionRun,
                ];
            });
        } catch (Throwable $exception) {
            $this->cleanupPrivateFile($storedPath);
            throw $exception;
        }

        /** @var ReportVersion $reportVersion */
        $reportVersion = $txResult['report_version'];
        $inspectionRun = $txResult['inspection_run'];

        if ($inspectionRun instanceof InspectionRun) {
            $this->dispatchInspectionJob(
                $inspectionRun,
                $reportVersion,
                'revision_upload'
            );
        }

        Log::channel('security')->info('Versi revisi laporan siswa diunggah.', [
            'submission_id' => $reportVersion->submission_id,
            'reference_number' => $submission->reference_number,
            'report_version_id' => $reportVersion->getKey(),
            'inspection_run_id' => $inspectionRun?->getKey(),
            'queued' => $inspectionRun !== null,
            'version_number' => $reportVersion->version_number,
            'file_size_bytes' => $reportVersion->file_size_bytes,
            'ip' => $ip,
        ]);

        return $reportVersion;
    }

    /**
     * Menyetujui pengajuan dan mengunci upload revisi selanjutnya.
     *
     * @throws ValidationException
     */
    public function approve(Submission $submission, User $admin, ?string $ip = null): Submission
    {
        $updated = DB::transaction(function () use ($submission, $admin): Submission {
            $locked = Submission::query()
                ->whereKey($submission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isDeleting()) {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan sedang dalam proses penghapusan dan tidak dapat disetujui.',
                ]);
            }

            if ($locked->isApproved()) {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan ini sudah berstatus disetujui.',
                ]);
            }

            $locked->update([
                'status' => SubmissionStatus::Approved,
                'approved_at' => now(),
                'approved_by' => $admin->getKey(),
            ]);

            $this->notifyAdmin(
                AdminNotificationType::SubmissionApproved,
                "Laporan Disetujui ({$locked->reference_number})",
                "Pengajuan kelas {$locked->class_name} telah disetujui. Upload revisi siswa kini dikunci.",
                $locked,
                $locked->latestReportVersion()->first(),
                $admin
            );

            return $locked->fresh();
        });

        Log::channel('security')->info('Pengajuan laporan disetujui admin.', [
            'user_id' => $admin->getKey(),
            'submission_id' => $updated->getKey(),
            'reference_number' => $updated->reference_number,
            'ip' => $ip,
        ]);

        return $updated;
    }

    /**
     * Membuka kembali pengajuan yang sudah disetujui agar siswa dapat mengunggah revisi
     * dengan tetap mengunci versi juknis awal.
     *
     * @throws ValidationException
     */
    public function reopen(Submission $submission, User $admin, ?string $ip = null): Submission
    {
        $updated = DB::transaction(function () use ($submission, $admin): Submission {
            $locked = Submission::query()
                ->whereKey($submission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isApproved()) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya pengajuan berstatus disetujui yang dapat dibuka kembali.',
                ]);
            }

            $locked->update([
                'status' => SubmissionStatus::Reopened,
                'reopened_at' => now(),
            ]);

            $this->notifyAdmin(
                AdminNotificationType::SubmissionReopened,
                "Pengajuan Dibuka Kembali ({$locked->reference_number})",
                "Pengajuan kelas {$locked->class_name} dibuka kembali sehingga siswa dapat mengunggah revisi dengan versi juknis awal.",
                $locked,
                $locked->latestReportVersion()->first(),
                $admin
            );

            return $locked->fresh();
        });

        Log::channel('security')->info('Pengajuan laporan dibuka kembali admin.', [
            'user_id' => $admin->getKey(),
            'submission_id' => $updated->getKey(),
            'reference_number' => $updated->reference_number,
            'ip' => $ip,
        ]);

        return $updated;
    }

    /**
     * Menerbitkan ulang token akses privat siswa dan menghanguskan tautan lama.
     * Token asli hanya dikembalikan satu kali dan tidak disimpan plaintext di database.
     *
     * @return array{
     *     submission: Submission,
     *     plain_token: string
     * }
     *
     * @throws ValidationException
     */
    public function regenerateAccessToken(Submission $submission, User $admin, ?string $ip = null): array
    {
        $result = DB::transaction(function () use ($submission): array {
            $locked = Submission::query()
                ->whereKey($submission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isDeleting()) {
                throw ValidationException::withMessages([
                    'status' => 'Tautan privat tidak dapat diterbitkan ulang untuk pengajuan yang sedang dihapus.',
                ]);
            }

            [$plainToken, $tokenHash] = $this->generateUniqueAccessTokenPair();

            $locked->update([
                'access_token_hash' => $tokenHash,
            ]);

            return [
                'submission' => $locked->fresh(),
                'plain_token' => $plainToken,
            ];
        });

        Log::channel('security')->info('Tautan privat pengajuan diterbitkan ulang admin.', [
            'user_id' => $admin->getKey(),
            'submission_id' => $result['submission']->getKey(),
            'reference_number' => $result['submission']->reference_number,
            'ip' => $ip,
        ]);

        return $result;
    }
    /**
     * Menghapus pengajuan secara terkontrol dalam dua tahap:
     * 1) Tandai status `deleting` agar portal siswa dan pipeline langsung berhenti.
     * 2) Hapus seluruh file DOCX/PDF privat terkait; bila gagal, status tetap `deleting` agar dapat dicoba ulang.
     * 3) Hapus notifikasi terkait lalu hapus baris pengajuan (cascade ke data anak).
     *
     * @return array{
     *     reference_number: string,
     *     versions_deleted: int,
     *     files_deleted: int
     * }
     *
     * @throws ValidationException
     */
    public function deleteSubmission(Submission $submission, User $admin, ?string $ip = null): array
    {
        $snapshot = DB::transaction(function () use ($submission): array {
            $locked = Submission::query()
                ->whereKey($submission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDeleting()) {
                $locked->update([
                    'status' => SubmissionStatus::Deleting,
                ]);
            }

            $versions = DB::table('report_versions')
                ->where('submission_id', $locked->getKey())
                ->get(['id', 'storage_disk', 'docx_path']);

            $versionIds = $versions
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $runIds = [];
            $files = [];
            $pdfDirs = [];

            foreach ($versions as $version) {
                $disk = trim((string) $version->storage_disk);
                $path = trim((string) $version->docx_path);

                if ($disk !== '' && $path !== '') {
                    $files["{$disk}|{$path}"] = ['disk' => $disk, 'path' => $path];
                }
            }

            if ($versionIds !== []) {
                $runIds = DB::table('inspection_runs')
                    ->whereIn('report_version_id', $versionIds)
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                if ($runIds !== []) {
                    $pdfRows = DB::table('pdf_reports')
                        ->whereIn('inspection_run_id', $runIds)
                        ->whereNotNull('pdf_path')
                        ->get(['inspection_run_id', 'storage_disk', 'pdf_path']);

                    foreach ($pdfRows as $pdfRow) {
                        $disk = trim((string) $pdfRow->storage_disk);
                        $path = trim((string) $pdfRow->pdf_path);

                        if ($disk !== '' && $path !== '') {
                            $files["{$disk}|{$path}"] = ['disk' => $disk, 'path' => $path];
                            $pdfDirs["{$disk}|pdf-reports/run-{$pdfRow->inspection_run_id}"] = [
                                'disk' => $disk,
                                'dir' => "pdf-reports/run-{$pdfRow->inspection_run_id}",
                            ];
                        }
                    }

                    foreach ($runIds as $runId) {
                        $dir = "pdf-reports/run-{$runId}";
                        $pdfDirs[self::STORAGE_DISK."|{$dir}"] = [
                            'disk' => self::STORAGE_DISK,
                            'dir' => $dir,
                        ];
                    }
                }
            }

            return [
                'submission_id' => (int) $locked->getKey(),
                'reference_number' => (string) $locked->reference_number,
                'version_ids' => $versionIds,
                'files' => array_values($files),
                'pdf_dirs' => array_values($pdfDirs),
            ];
        });

        $filesDeleted = 0;
        $failedCount = 0;

        foreach ($snapshot['files'] as $target) {
            $path = $target['path'];

            if (str_contains($path, '..')) {
                $failedCount++;
                Log::channel('security')->warning('Path file privat tidak valid dilewati saat penghapusan pengajuan.', [
                    'submission_id' => $snapshot['submission_id'],
                    'reference_number' => $snapshot['reference_number'],
                ]);
                continue;
            }

            try {
                $disk = Storage::disk($target['disk']);

                if (! $disk->exists($path)) {
                    continue;
                }

                $deleted = $disk->delete($path);

                if (! $deleted && $disk->exists($path)) {
                    $failedCount++;
                    continue;
                }

                $filesDeleted++;
            } catch (Throwable $exception) {
                $failedCount++;
                Log::channel('security')->warning('Gagal menghapus file privat pengajuan.', [
                    'submission_id' => $snapshot['submission_id'],
                    'reference_number' => $snapshot['reference_number'],
                    'error_class' => class_basename($exception),
                ]);
            }
        }

        if ($failedCount > 0) {
            Log::channel('security')->warning('Penghapusan pengajuan tertahan karena sebagian file privat gagal dihapus.', [
                'user_id' => $admin->getKey(),
                'submission_id' => $snapshot['submission_id'],
                'reference_number' => $snapshot['reference_number'],
                'failed_files_count' => $failedCount,
                'ip' => $ip,
            ]);

            throw ValidationException::withMessages([
                'delete' => 'Sebagian file privat gagal dihapus sehingga pengajuan tetap berstatus Sedang Dihapus. Periksa izin penyimpanan lalu coba hapus kembali.',
            ]);
        }

        foreach ($snapshot['pdf_dirs'] as $dirTarget) {
            $this->cleanupEmptyDirectory($dirTarget['disk'], $dirTarget['dir']);
        }

        DB::transaction(function () use ($snapshot): void {
            $locked = Submission::query()
                ->whereKey($snapshot['submission_id'])
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return;
            }

            AdminNotification::query()
                ->where('submission_id', $snapshot['submission_id'])
                ->when(
                    $snapshot['version_ids'] !== [],
                    static fn ($query) => $query->orWhereIn('report_version_id', $snapshot['version_ids']),
                )
                ->delete();

            $locked->delete();
        });

        Log::channel('security')->info('Pengajuan laporan dihapus permanen admin.', [
            'user_id' => $admin->getKey(),
            'submission_id' => $snapshot['submission_id'],
            'reference_number' => $snapshot['reference_number'],
            'versions_deleted' => count($snapshot['version_ids']),
            'files_deleted' => $filesDeleted,
            'ip' => $ip,
        ]);

        return [
            'reference_number' => $snapshot['reference_number'],
            'versions_deleted' => count($snapshot['version_ids']),
            'files_deleted' => $filesDeleted,
        ];
    }

    public function generateReferenceNumber(): string
    {
        $alphabetLength = strlen(self::REFERENCE_ALPHABET);
        $code = '';

        for ($i = 0; $i < self::REFERENCE_RANDOM_LENGTH; $i++) {
            $code .= self::REFERENCE_ALPHABET[random_int(0, $alphabetLength - 1)];
        }

        return 'PKL-'.now()->format('Y').'-'.$code;
    }

    public function generateAccessToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function shouldDispatchOnUpload(): bool
    {
        return (bool) config('sirapi.queue.dispatch_on_upload', true);
    }

    private function dispatchInspectionJob(
        InspectionRun $inspectionRun,
        ReportVersion $reportVersion,
        string $source
    ): void {
        try {
            ProcessReportInspectionJob::dispatch($inspectionRun->id);
        } catch (Throwable $exception) {
            Log::channel('security')->warning('Gagal memasukkan pemeriksaan laporan ke antrean.', [
                'source' => $source,
                'report_version_id' => $reportVersion->getKey(),
                'inspection_run_id' => $inspectionRun->getKey(),
                'error_class' => class_basename($exception),
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertAllowsRevision(Submission $submission): void
    {
        if ($submission->isApproved()) {
            throw ValidationException::withMessages([
                'document' => 'Pengajuan ini sudah disetujui dan terkunci. Hubungi pembimbing jika perlu membuka kembali revisi.',
            ]);
        }

        if ($submission->isDeleting()) {
            throw ValidationException::withMessages([
                'document' => 'Pengajuan ini sudah tidak menerima unggahan revisi.',
            ]);
        }

        if (! $submission->allowsRevisionUpload()) {
            throw ValidationException::withMessages([
                'document' => 'Status pengajuan saat ini tidak mengizinkan unggahan revisi.',
            ]);
        }
    }

    private function generateUniqueReferenceNumber(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $candidate = $this->generateReferenceNumber();

            if (! Submission::query()->where('reference_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new RuntimeException('Gagal membuat nomor referensi pengajuan yang unik.');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function generateUniqueAccessTokenPair(): array
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $plainToken = $this->generateAccessToken();
            $tokenHash = Submission::hashAccessToken($plainToken);

            if (! Submission::query()->where('access_token_hash', $tokenHash)->exists()) {
                return [$plainToken, $tokenHash];
            }
        }

        throw new RuntimeException('Gagal membuat token privat pengajuan yang unik.');
    }

    private function storePrivateDocx(UploadedFile $file): string
    {
        $filename = Str::uuid()->toString().'.docx';
        $storedPath = Storage::disk(self::STORAGE_DISK)->putFileAs(
            self::STORAGE_DIR,
            $file,
            $filename
        );

        if (! is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('Gagal menyimpan file laporan DOCX ke penyimpanan privat.');
        }

        return $storedPath;
    }

    private function cleanupPrivateFile(string $storedPath): void
    {
        try {
            Storage::disk(self::STORAGE_DISK)->delete($storedPath);
        } catch (Throwable) {
            // Abaikan error pembersihan agar error transaksi utama tetap terlihat.
        }
    }

    private function cleanupEmptyDirectory(string $diskName, string $dir): void
    {
        try {
            $disk = Storage::disk($diskName);

            if ($disk->directoryExists($dir) && $disk->allFiles($dir) === []) {
                $disk->deleteDirectory($dir);
            }
        } catch (Throwable) {
            // Best-effort; kegagalan menghapus folder kosong tidak membatalkan penghapusan data.
        }
    }

    private function normalizeWhatsapp(string $whatsapp): string
    {
        $clean = preg_replace('/[\s\-()]+/', '', trim($whatsapp));

        return is_string($clean) ? $clean : trim($whatsapp);
    }

    private function notifyAdmin(
        AdminNotificationType $type,
        string $title,
        string $message,
        Submission $submission,
        ?ReportVersion $reportVersion = null,
        ?User $recipient = null
    ): void {
        $admin = $recipient ?? User::query()->orderBy('id')->first();

        if (! $admin) {
            return;
        }

        AdminNotification::query()->create([
            'user_id' => $admin->getKey(),
            'submission_id' => $submission->getKey(),
            'report_version_id' => $reportVersion?->getKey(),
            'notification_type' => $type,
            'title' => Str::limit($title, 180, ''),
            'message' => $message,
        ]);
    }
}