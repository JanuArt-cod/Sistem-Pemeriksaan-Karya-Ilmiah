<?php

namespace App\Models;

use App\Enums\JuknisVersionStatus;
use App\Models\InspectionRule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

#[Fillable([
    'version_number',
    'title',
    'source_filename',
    'storage_disk',
    'document_path',
    'mime_type',
    'file_size_bytes',
    'sha256',
    'status',
    'notes',
    'uploaded_by',
    'published_at',
    'unlocked_at',
    'unlocked_by',
    'unlock_reason',
])]
class JuknisVersion extends Model
{
    protected static function booted(): void
    {
        static::updating(function (JuknisVersion $version): void {
            $originalStatus = JuknisVersionStatus::tryFrom((string) $version->getRawOriginal('status'));
            $nextStatus = $version->status instanceof JuknisVersionStatus
                ? $version->status
                : JuknisVersionStatus::tryFrom((string) $version->status);

            if ($originalStatus === null || $nextStatus === null) {
                throw new LogicException('Status versi juknis tidak valid.');
            }

            $unlockFields = ['unlocked_at', 'unlocked_by', 'unlock_reason'];
            $wasUnlocked = $version->getRawOriginal('unlocked_at') !== null;
            $isNowUnlocked = $version->unlocked_at !== null;
            $dirtyKeys = array_keys($version->getDirty());
            $nonUnlockDirty = array_diff($dirtyKeys, array_merge($unlockFields, ['updated_at']));

            if ($originalStatus === JuknisVersionStatus::Draft) {
                if ($nextStatus === JuknisVersionStatus::Archived) {
                    throw new LogicException('Versi draft tidak dapat langsung diarsipkan sebelum diaktifkan.');
                }

                if ($version->isUsedBySubmissions() && ! $wasUnlocked && $nonUnlockDirty !== []) {
                    throw new LogicException(
                        'Versi juknis sudah digunakan pengajuan dan tidak dapat diubah. Buka kunci versi terlebih dahulu bila perlu melakukan perbaikan.'
                    );
                }

                return;
            }

            $isAllowedArchiveTransition = $originalStatus === JuknisVersionStatus::Active
                && $nextStatus === JuknisVersionStatus::Archived;

            if (! $isAllowedArchiveTransition && $originalStatus !== $nextStatus) {
                throw new LogicException(
                    'Transisi status versi juknis tidak diizinkan. Buat versi baru dan salin aturan bila perlu.'
                );
            }

            $nonStatusOrUnlockDirty = array_diff($dirtyKeys, array_merge(['status'], $unlockFields, ['updated_at']));

            if ($nonStatusOrUnlockDirty !== [] && ! ($wasUnlocked && $isNowUnlocked)) {
                throw new LogicException(
                    'Versi juknis yang sudah aktif atau diarsipkan terkunci dan tidak dapat diubah. Buka kunci versi ini terlebih dahulu atau salin ke versi baru.'
                );
            }
        });

        static::deleting(function (JuknisVersion $version): void {
            if (! $version->isDeletable()) {
                throw new LogicException(
                    'Hanya versi juknis berstatus draft yang belum dipakai pengajuan yang dapat dihapus.'
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => JuknisVersionStatus::class,
            'file_size_bytes' => 'integer',
            'published_at' => 'datetime',
            'unlocked_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function unlocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unlocked_by');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(InspectionRule::class)
            ->orderBy('sort_order')
            ->orderBy('rule_code');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', JuknisVersionStatus::Active->value);
    }

    public function isDraft(): bool
    {
        return $this->status === JuknisVersionStatus::Draft;
    }

    public function isActive(): bool
    {
        return $this->status === JuknisVersionStatus::Active;
    }

    public function isArchived(): bool
    {
        return $this->status === JuknisVersionStatus::Archived;
    }

    public function isUnlocked(): bool
    {
        return $this->unlocked_at !== null;
    }

    public function isUsedBySubmissions(): bool
    {
        if (! $this->exists || ! Schema::hasTable('submissions')) {
            return false;
        }

        return DB::table('submissions')
            ->where('juknis_version_id', $this->getKey())
            ->exists();
    }

    public function isEditable(): bool
    {
        return ($this->isDraft() && ! $this->isUsedBySubmissions()) || $this->isUnlocked();
    }

    public function canBeUnlocked(): bool
    {
        return ! $this->isEditable();
    }

    public function isDeletable(): bool
    {
        $originalStatus = JuknisVersionStatus::tryFrom((string) $this->getRawOriginal('status'));

        return $originalStatus === JuknisVersionStatus::Draft && ! $this->isUsedBySubmissions();
    }

    public function formattedFileSize(): string
    {
        $bytes = (int) $this->file_size_bytes;

        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.').' KB';
        }

        return number_format($bytes / 1048576, 2, ',', '.').' MB';
    }

    /**
     * Menghasilkan hash SHA-256 deterministik dari snapshot aturan aktif pada versi ini.
     */
    public function computeRuleSetHash(): string
    {
        $rules = $this->rules()
            ->where('is_enabled', true)
            ->orderBy('sort_order')
            ->orderBy('rule_code')
            ->orderBy('id')
            ->get()
            ->map(static fn (InspectionRule $rule): array => $rule->toSnapshotArray())
            ->values()
            ->all();

        $payload = [
            'version_number' => $this->version_number,
            'document_sha256' => $this->sha256,
            'rules' => $rules,
        ];

        return hash(
            'sha256',
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
    }
}