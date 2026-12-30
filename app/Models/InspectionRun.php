<?php

namespace App\Models;

use App\Enums\InspectionRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'report_version_id',
    'juknis_version_id',
    'run_number',
    'status',
    'attempt_count',
    'max_attempts',
    'next_retry_at',
    'engine_version',
    'rule_set_hash',
    'summary',
    'last_error_code',
    'last_error_summary',
    'started_at',
    'finished_at',
])]
class InspectionRun extends Model
{
    /**
     * @var list<string>
     */
    private const IMMUTABLE_FIELDS = [
        'report_version_id',
        'juknis_version_id',
        'run_number',
    ];

    protected static function booted(): void
    {
        static::updating(function (InspectionRun $run): void {
            foreach (self::IMMUTABLE_FIELDS as $field) {
                if ($run->isDirty($field)) {
                    throw new LogicException(
                        "Kolom identitas proses pemeriksaan ({$field}) tidak dapat diubah."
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
            'run_number' => 'integer',
            'status' => InspectionRunStatus::class,
            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'next_retry_at' => 'datetime',
            'summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function reportVersion(): BelongsTo
    {
        return $this->belongsTo(ReportVersion::class);
    }

    public function juknisVersion(): BelongsTo
    {
        return $this->belongsTo(JuknisVersion::class);
    }

    public function ruleResults(): HasMany
    {
        return $this->hasMany(InspectionRuleResult::class)->orderBy('id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class)->orderBy('id');
    }

    public function pdfReports(): HasMany
    {
        return $this->hasMany(PdfReport::class)->orderBy('report_number');
    }

    public function isTerminal(): bool
    {
        return $this->status instanceof InspectionRunStatus
            ? $this->status->isTerminal()
            : false;
    }

    public function runLabel(): string
    {
        return "Run #{$this->run_number}";
    }
}