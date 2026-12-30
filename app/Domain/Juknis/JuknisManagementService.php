<?php

namespace App\Domain\Juknis;

use App\Enums\JuknisVersionStatus;
use App\Models\InspectionRule;
use App\Models\JuknisVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

class JuknisManagementService
{
    public const STORAGE_DISK = 'private';

    public const STORAGE_DIRECTORY = 'juknis';

    public function __construct(
        private readonly JuknisDocumentValidator $documentValidator,
    ) {}

    /**
     * @param  array{version_number: string, title: string, notes?: ?string}  $data
     */
    public function createDraftVersion(array $data, UploadedFile $file, User $admin): JuknisVersion
    {
        $metadata = $this->documentValidator->validate($file);
        $storedPath = $this->storeUploadedDocument($file, $metadata['extension']);

        try {
            $version = DB::transaction(function () use ($data, $metadata, $storedPath, $admin): JuknisVersion {
                return JuknisVersion::query()->create([
                    'version_number' => trim($data['version_number']),
                    'title' => trim($data['title']),
                    'source_filename' => $metadata['safe_original_name'],
                    'storage_disk' => self::STORAGE_DISK,
                    'document_path' => $storedPath,
                    'mime_type' => $metadata['mime_type'],
                    'file_size_bytes' => $metadata['file_size_bytes'],
                    'sha256' => $metadata['sha256'],
                    'status' => JuknisVersionStatus::Draft,
                    'notes' => $this->normalizeNullableText($data['notes'] ?? null),
                    'uploaded_by' => $admin->getKey(),
                ]);
            });
        } catch (Throwable $exception) {
            $this->safelyDeleteFile(self::STORAGE_DISK, $storedPath);
            throw $exception;
        }

        Log::channel('security')->info('Versi juknis draft dibuat.', [
            'user_id' => $admin->getKey(),
            'juknis_version_id' => $version->getKey(),
            'version_number' => $version->version_number,
            'file_size_bytes' => $version->file_size_bytes,
        ]);

        return $version;
    }

    /**
     * @param  array{version_number: string, title: string, notes?: ?string}  $data
     */
    public function updateDraftVersion(
        JuknisVersion $version,
        array $data,
        ?UploadedFile $newFile,
        User $admin
    ): JuknisVersion {
        $newMetadata = null;
        $newStoredPath = null;
        $oldDisk = null;
        $oldPath = null;

        if ($newFile !== null) {
            $newMetadata = $this->documentValidator->validate($newFile);
            $newStoredPath = $this->storeUploadedDocument($newFile, $newMetadata['extension']);
        }

        try {
            $updated = DB::transaction(function () use (
                $version,
                $data,
                $newMetadata,
                $newStoredPath,
                &$oldDisk,
                &$oldPath
            ): JuknisVersion {
                $locked = JuknisVersion::query()->lockForUpdate()->findOrFail($version->getKey());

                if (! $locked->isEditable()) {
                    throw new LogicException(
                        'Versi juknis sedang terkunci. Buka kunci versi terlebih dahulu atau salin ke versi baru untuk membuat perubahan.'
                    );
                }

                $locked->version_number = trim($data['version_number']);
                $locked->title = trim($data['title']);
                $locked->notes = $this->normalizeNullableText($data['notes'] ?? null);

                if ($newMetadata !== null && $newStoredPath !== null) {
                    $oldDisk = $locked->storage_disk;
                    $oldPath = $locked->document_path;

                    $locked->source_filename = $newMetadata['safe_original_name'];
                    $locked->storage_disk = self::STORAGE_DISK;
                    $locked->document_path = $newStoredPath;
                    $locked->mime_type = $newMetadata['mime_type'];
                    $locked->file_size_bytes = $newMetadata['file_size_bytes'];
                    $locked->sha256 = $newMetadata['sha256'];
                }

                $locked->save();

                return $locked;
            });
        } catch (Throwable $exception) {
            if ($newStoredPath !== null) {
                $this->safelyDeleteFile(self::STORAGE_DISK, $newStoredPath);
            }
            throw $exception;
        }

        if ($oldDisk !== null && $oldPath !== null && $oldPath !== $updated->document_path) {
            $this->safelyDeleteFile($oldDisk, $oldPath);
        }

        Log::channel('security')->info('Versi juknis draft diperbarui.', [
            'user_id' => $admin->getKey(),
            'juknis_version_id' => $updated->getKey(),
            'version_number' => $updated->version_number,
            'document_replaced' => $newStoredPath !== null,
        ]);

        return $updated;
    }

    /**
     * Mengaktifkan tepat satu versi juknis secara atomik dan mengarsipkan versi aktif sebelumnya.
     */
    public function activateVersion(JuknisVersion $version, User $admin): JuknisVersion
    {
        $archivedIds = [];

        $activated = DB::transaction(function () use ($version, &$archivedIds): JuknisVersion {
            $currentActives = JuknisVersion::query()
                ->where('status', JuknisVersionStatus::Active->value)
                ->lockForUpdate()
                ->get();

            $target = JuknisVersion::query()->lockForUpdate()->findOrFail($version->getKey());

            if (! $target->isDraft()) {
                throw new LogicException('Hanya versi berstatus draft yang dapat diaktifkan.');
            }

            $enabledRuleCount = $target->rules()->where('is_enabled', true)->count();

            if ($enabledRuleCount < 1) {
                throw new LogicException(
                    'Tambahkan minimal satu aturan pemeriksaan yang aktif sebelum mengaktifkan versi juknis ini.'
                );
            }

            foreach ($currentActives as $activeVersion) {
                if ($activeVersion->getKey() === $target->getKey()) {
                    continue;
                }

                $activeVersion->status = JuknisVersionStatus::Archived;
                $activeVersion->unlocked_at = null;
                $activeVersion->unlocked_by = null;
                $activeVersion->unlock_reason = null;
                $activeVersion->save();
                $archivedIds[] = $activeVersion->getKey();
            }

            $target->status = JuknisVersionStatus::Active;
            $target->published_at = now();
            $target->save();

            return $target;
        });

        Log::channel('security')->info('Versi juknis diaktifkan.', [
            'user_id' => $admin->getKey(),
            'juknis_version_id' => $activated->getKey(),
            'version_number' => $activated->version_number,
            'archived_version_ids' => $archivedIds,
            'rule_set_hash' => $activated->computeRuleSetHash(),
        ]);

        return $activated;
    }

    /**
     * Menyalin versi juknis beserta seluruh aturan ke versi draft baru.
     * File dokumen ikut disalin dengan UUID baru agar tetap terpisah dan aman.
     *
     * @param  array{version_number: string, title: string, notes?: ?string}  $data
     */
    public function duplicateAsDraft(JuknisVersion $source, array $data, User $admin): JuknisVersion
    {
        $sourceDisk = Storage::disk($source->storage_disk);

        if (! $sourceDisk->exists($source->document_path)) {
            throw new RuntimeException('Dokumen sumber versi yang akan disalin tidak ditemukan di penyimpanan privat.');
        }

        $extension = strtolower(pathinfo($source->document_path, PATHINFO_EXTENSION));
        $targetPath = self::STORAGE_DIRECTORY.'/'.Str::uuid()->toString().($extension !== '' ? ".{$extension}" : '');

        $copied = $sourceDisk->copy($source->document_path, $targetPath);

        if ($copied === false) {
            throw new RuntimeException('Gagal menyalin dokumen pedoman untuk versi baru.');
        }

        $copiedRules = 0;

        try {
            $clone = DB::transaction(function () use ($source, $data, $targetPath, $admin, &$copiedRules): JuknisVersion {
                $newVersion = JuknisVersion::query()->create([
                    'version_number' => trim($data['version_number']),
                    'title' => trim($data['title']),
                    'source_filename' => $source->source_filename,
                    'storage_disk' => $source->storage_disk,
                    'document_path' => $targetPath,
                    'mime_type' => $source->mime_type,
                    'file_size_bytes' => $source->file_size_bytes,
                    'sha256' => $source->sha256,
                    'status' => JuknisVersionStatus::Draft,
                    'notes' => $this->normalizeNullableText($data['notes'] ?? null),
                    'uploaded_by' => $admin->getKey(),
                ]);

                $rules = $source->rules()->get();

                foreach ($rules as $rule) {
                    InspectionRule::query()->create([
                        'juknis_version_id' => $newVersion->getKey(),
                        'rule_code' => $rule->rule_code,
                        'title' => $rule->title,
                        'category' => $rule->category,
                        'check_method' => $rule->check_method,
                        'target_section' => $rule->target_section,
                        'rule_definition' => $rule->rule_definition,
                        'parameters' => $rule->parameters,
                        'failure_message' => $rule->failure_message,
                        'suggestion_template' => $rule->suggestion_template,
                        'severity' => $rule->severity,
                        'is_enabled' => $rule->is_enabled,
                        'sort_order' => $rule->sort_order,
                    ]);
                    $copiedRules++;
                }

                return $newVersion;
            });
        } catch (Throwable $exception) {
            $this->safelyDeleteFile($source->storage_disk, $targetPath);
            throw $exception;
        }

        Log::channel('security')->info('Versi juknis disalin menjadi draft baru.', [
            'user_id' => $admin->getKey(),
            'source_version_id' => $source->getKey(),
            'new_version_id' => $clone->getKey(),
            'version_number' => $clone->version_number,
            'copied_rules' => $copiedRules,
        ]);

        return $clone;
    }

    public function unlockVersion(JuknisVersion $version, string $reason, User $admin): JuknisVersion
    {
        $cleanReason = trim($reason);

        if ($cleanReason === '') {
            throw new LogicException('Alasan membuka kunci versi juknis wajib diisi.');
        }

        $unlocked = DB::transaction(function () use ($version, $cleanReason, $admin): JuknisVersion {
            $target = JuknisVersion::query()->lockForUpdate()->findOrFail($version->getKey());

            if ($target->isEditable()) {
                throw new LogicException('Versi juknis ini sudah dapat diedit dan tidak perlu dibuka kuncinya.');
            }

            $target->unlocked_at = now();
            $target->unlocked_by = $admin->getKey();
            $target->unlock_reason = $cleanReason;
            $target->save();

            return $target;
        });

        Log::channel('security')->info('Kunci versi juknis dibuka sementara.', [
            'user_id' => $admin->getKey(),
            'juknis_version_id' => $unlocked->getKey(),
            'version_number' => $unlocked->version_number,
            'status' => $unlocked->status->value,
            'unlock_reason' => $cleanReason,
        ]);

        return $unlocked;
    }

    public function lockVersion(JuknisVersion $version, User $admin): JuknisVersion
    {
        $locked = DB::transaction(function () use ($version): JuknisVersion {
            $target = JuknisVersion::query()->lockForUpdate()->findOrFail($version->getKey());

            if (! $target->isUnlocked()) {
                throw new LogicException('Versi juknis ini tidak sedang dalam status dibuka kuncinya.');
            }

            $target->unlocked_at = null;
            $target->unlocked_by = null;
            $target->unlock_reason = null;
            $target->save();

            return $target;
        });

        Log::channel('security')->info('Versi juknis dikunci kembali.', [
            'user_id' => $admin->getKey(),
            'juknis_version_id' => $locked->getKey(),
            'version_number' => $locked->version_number,
            'status' => $locked->status->value,
            'rule_set_hash' => $locked->computeRuleSetHash(),
        ]);

        return $locked;
    }

    public function deleteDraftVersion(JuknisVersion $version, User $admin): void
    {
        $deletedId = $version->getKey();
        $deletedNumber = $version->version_number;
        $disk = $version->storage_disk;
        $path = $version->document_path;

        DB::transaction(function () use ($version, &$disk, &$path): void {
            $locked = JuknisVersion::query()->lockForUpdate()->findOrFail($version->getKey());

            if (! $locked->isDeletable()) {
                throw new LogicException(
                    'Hanya versi juknis berstatus draft yang belum dipakai pengajuan yang dapat dihapus.'
                );
            }

            $disk = $locked->storage_disk;
            $path = $locked->document_path;

            $locked->rules()->get()->each(static function (InspectionRule $rule): void {
                $rule->delete();
            });

            $locked->delete();
        });

        $this->safelyDeleteFile($disk, $path);

        Log::channel('security')->info('Versi juknis draft dihapus.', [
            'user_id' => $admin->getKey(),
            'juknis_version_id' => $deletedId,
            'version_number' => $deletedNumber,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRule(JuknisVersion $version, array $data, User $admin): InspectionRule
    {
        $rule = DB::transaction(function () use ($version, $data): InspectionRule {
            $locked = JuknisVersion::query()->lockForUpdate()->findOrFail($version->getKey());

            if (! $locked->isEditable()) {
                throw new LogicException('Aturan tidak dapat ditambahkan karena versi juknis sudah terkunci.');
            }

            return InspectionRule::query()->create([
                'juknis_version_id' => $locked->getKey(),
                'rule_code' => strtoupper(trim((string) $data['rule_code'])),
                'title' => trim((string) $data['title']),
                'category' => $data['category'],
                'check_method' => $data['check_method'],
                'target_section' => $this->normalizeNullableText($data['target_section'] ?? null),
                'rule_definition' => trim((string) $data['rule_definition']),
                'parameters' => $data['parameters'] ?? null,
                'failure_message' => $this->normalizeNullableText($data['failure_message'] ?? null),
                'suggestion_template' => $this->normalizeNullableText($data['suggestion_template'] ?? null),
                'severity' => $data['severity'],
                'is_enabled' => (bool) ($data['is_enabled'] ?? true),
                'sort_order' => (int) ($data['sort_order'] ?? 0),
            ]);
        });

        Log::channel('security')->info('Aturan pemeriksaan juknis ditambahkan.', [
            'user_id' => $admin->getKey(),
            'juknis_version_id' => $rule->juknis_version_id,
            'rule_id' => $rule->getKey(),
            'rule_code' => $rule->rule_code,
        ]);

        return $rule;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRule(InspectionRule $rule, array $data, User $admin): InspectionRule
    {
        $updated = DB::transaction(function () use ($rule, $data): InspectionRule {
            $lockedVersion = JuknisVersion::query()->lockForUpdate()->findOrFail($rule->juknis_version_id);

            if (! $lockedVersion->isEditable()) {
                throw new LogicException('Aturan tidak dapat diubah karena versi juknis sudah terkunci.');
            }

            $lockedRule = InspectionRule::query()->lockForUpdate()->findOrFail($rule->getKey());
            $lockedRule->fill([
                'rule_code' => strtoupper(trim((string) $data['rule_code'])),
                'title' => trim((string) $data['title']),
                'category' => $data['category'],
                'check_method' => $data['check_method'],
                'target_section' => $this->normalizeNullableText($data['target_section'] ?? null),
                'rule_definition' => trim((string) $data['rule_definition']),
                'parameters' => $data['parameters'] ?? null,
                'failure_message' => $this->normalizeNullableText($data['failure_message'] ?? null),
                'suggestion_template' => $this->normalizeNullableText($data['suggestion_template'] ?? null),
                'severity' => $data['severity'],
                'is_enabled' => (bool) ($data['is_enabled'] ?? false),
                'sort_order' => (int) ($data['sort_order'] ?? 0),
            ]);
            $lockedRule->save();

            return $lockedRule;
        });

        Log::channel('security')->info('Aturan pemeriksaan juknis diperbarui.', [
            'user_id' => $admin->getKey(),
            'juknis_version_id' => $updated->juknis_version_id,
            'rule_id' => $updated->getKey(),
            'rule_code' => $updated->rule_code,
        ]);

        return $updated;
    }

    public function deleteRule(InspectionRule $rule, User $admin): void
    {
        $versionId = $rule->juknis_version_id;
        $ruleId = $rule->getKey();
        $ruleCode = $rule->rule_code;

        DB::transaction(function () use ($rule): void {
            $lockedVersion = JuknisVersion::query()->lockForUpdate()->findOrFail($rule->juknis_version_id);

            if (! $lockedVersion->isEditable()) {
                throw new LogicException('Aturan tidak dapat dihapus karena versi juknis sudah terkunci.');
            }

            $lockedRule = InspectionRule::query()->lockForUpdate()->findOrFail($rule->getKey());
            $lockedRule->delete();
        });

        Log::channel('security')->info('Aturan pemeriksaan juknis dihapus.', [
            'user_id' => $admin->getKey(),
            'juknis_version_id' => $versionId,
            'rule_id' => $ruleId,
            'rule_code' => $ruleCode,
        ]);
    }

    private function storeUploadedDocument(UploadedFile $file, string $extension): string
    {
        $storedName = Str::uuid()->toString().".{$extension}";
        $storedPath = Storage::disk(self::STORAGE_DISK)->putFileAs(
            self::STORAGE_DIRECTORY,
            $file,
            $storedName
        );

        if ($storedPath === false) {
            throw new RuntimeException('Gagal menyimpan dokumen pedoman ke penyimpanan privat.');
        }

        return $storedPath;
    }

    private function safelyDeleteFile(string $disk, string $path): void
    {
        try {
            $filesystem = Storage::disk($disk);

            if ($filesystem->exists($path)) {
                $filesystem->delete($path);
            }
        } catch (Throwable $exception) {
            Log::warning('Gagal membersihkan file juknis di penyimpanan privat.', [
                'disk' => $disk,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function normalizeNullableText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}