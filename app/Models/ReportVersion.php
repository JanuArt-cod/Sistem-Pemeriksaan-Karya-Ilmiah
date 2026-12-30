<?php

namespace App\Models;

use App\Enums\ReportProcessingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'submission_id',
    'version_number',
    'source_filename',
    'storage_disk',
    'docx_path',
    'mime_type',
    'file_size_bytes',
    'sha256',
    'processing_status',
    'uploaded_at',
])]
class ReportVersion extends Model
{
    /**
     * @var list<string>
     */
    private const IMMUTABLE_FIELDS = [
        'submission_id',
        'version_number',
        'source_filename',
        'storage_disk',
        'docx_path',
        'mime_type',
        'file_size_bytes',
        'sha256',
        'uploaded_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (ReportVersion $version): void {
            foreach (self::IMMUTABLE_FIELDS as $field) {
                if ($version->isDirty($field)) {
                    throw new LogicException(
                        "Metadata file versi laporan ({$field}) bersifat append-only dan tidak dapat diubah."
                    );
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'file_size_bytes' => 'integer',
            'processing_status' => ReportProcessingStatus::class,
            'uploaded_at' => 'datetime',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(AdminNotification::class);
    }

    public function documentBlocks(): HasMany
    {
        return $this->hasMany(DocumentBlock::class)->orderBy('block_order');
    }

    public function inspectionRuns(): HasMany
    {
        return $this->hasMany(InspectionRun::class)->orderBy('run_number');
    }

    public function adminComments(): HasMany
    {
        return $this->hasMany(AdminComment::class)->orderBy('id');
    }

    public function versionLabel(): string
    {
        return "V{$this->version_number}";
    }

    public function formattedFileSize(): string
    {
        $bytes = max(0, (int) $this->file_size_bytes);

        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.').' KB';
        }

        return number_format($bytes / 1048576, 2, ',', '.').' MB';
    }
}