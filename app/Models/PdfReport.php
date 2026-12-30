<?php

namespace App\Models;

use App\Enums\PdfReportStatus;
use App\Enums\PdfReportType;
use App\Models\AdminComment;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use LogicException;

#[Fillable([
    'inspection_run_id',
    'report_number',
    'report_type',
    'status',
    'storage_disk',
    'pdf_path',
    'file_size_bytes',
    'includes_ai_indicators',
    'generated_by',
    'generation_error',
    'generated_at',
])]
class PdfReport extends Model
{
    /**
     * @var list<string>
     */
    private const IMMUTABLE_FIELDS = [
        'inspection_run_id',
        'report_number',
        'report_type',
        'storage_disk',
    ];

    protected static function booted(): void
    {
        static::updating(function (PdfReport $report): void {
            foreach (self::IMMUTABLE_FIELDS as $field) {
                if ($report->isDirty($field)) {
                    throw new LogicException(
                        "Identitas laporan PDF ({$field}) bersifat append-only dan tidak dapat diubah."
                    );
                }
            }

            if ($report->getOriginal('pdf_path') !== null && $report->isDirty('pdf_path')) {
                throw new LogicException(
                    'Path file PDF yang sudah terbit bersifat append-only dan tidak dapat ditimpa.'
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
            'report_number' => 'integer',
            'report_type' => PdfReportType::class,
            'status' => PdfReportStatus::class,
            'file_size_bytes' => 'integer',
            'includes_ai_indicators' => 'boolean',
            'generated_at' => 'datetime',
        ];
    }

    public function inspectionRun(): BelongsTo
    {
        return $this->belongsTo(InspectionRun::class);
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function findings(): BelongsToMany
    {
        return $this->belongsToMany(Finding::class, 'pdf_report_findings')
            ->withPivot('created_at')
            ->orderBy('findings.id');
    }

    public function comments(): BelongsToMany
    {
        return $this->belongsToMany(AdminComment::class, 'pdf_report_comments')
            ->withPivot('created_at')
            ->orderBy('admin_comments.id');
    }

    public function reportLabel(): string
    {
        return "PDF #{$this->report_number}";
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