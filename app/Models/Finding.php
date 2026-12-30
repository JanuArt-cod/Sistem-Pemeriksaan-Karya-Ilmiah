<?php

namespace App\Models;

use App\Enums\FindingCategory;
use App\Enums\FindingSourceType;
use App\Enums\InspectionRuleSeverity;
use App\Models\AdminComment;
use App\Models\PdfReport;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'inspection_run_id',
    'inspection_rule_id',
    'document_block_id',
    'finding_code',
    'source_type',
    'category',
    'severity',
    'is_ai_indicator',
    'include_in_pdf_default',
    'section_code',
    'section_title',
    'subsection_code',
    'subsection_title',
    'paragraph_code',
    'page_number',
    'quote_text',
    'start_offset',
    'end_offset',
    'original_text',
    'explanation',
    'suggestion',
    'metadata',
])]
class Finding extends Model
{
    /**
     * @var list<string>
     */
    private const IMMUTABLE_FIELDS = [
        'inspection_run_id',
        'finding_code',
    ];

    protected static function booted(): void
    {
        static::updating(function (Finding $finding): void {
            foreach (self::IMMUTABLE_FIELDS as $field) {
                if ($finding->isDirty($field)) {
                    throw new LogicException(
                        "Identitas temuan ({$field}) bersifat append-only dan tidak dapat diubah."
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
            'source_type' => FindingSourceType::class,
            'category' => FindingCategory::class,
            'severity' => InspectionRuleSeverity::class,
            'is_ai_indicator' => 'boolean',
            'include_in_pdf_default' => 'boolean',
            'page_number' => 'integer',
            'start_offset' => 'integer',
            'end_offset' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function inspectionRun(): BelongsTo
    {
        return $this->belongsTo(InspectionRun::class);
    }

    public function inspectionRule(): BelongsTo
    {
        return $this->belongsTo(InspectionRule::class);
    }

    public function documentBlock(): BelongsTo
    {
        return $this->belongsTo(DocumentBlock::class);
    }

    public function pdfReports(): BelongsToMany
    {
        return $this->belongsToMany(PdfReport::class, 'pdf_report_findings')
            ->withPivot('created_at');
    }

    public function adminComments(): HasMany
    {
        return $this->hasMany(AdminComment::class)->orderBy('id');
    }

    public function locationLabel(): string
    {
        $parts = array_values(array_filter([
            $this->section_code,
            $this->subsection_code,
            $this->paragraph_code,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== ''));

        return $parts !== [] ? implode(' / ', $parts) : 'Lokasi belum dapat dipastikan';
    }

    public function highlightTone(): string
    {
        if ($this->is_ai_indicator) {
            return 'neutral';
        }

        return match ($this->severity) {
            InspectionRuleSeverity::Critical, InspectionRuleSeverity::High => 'red',
            InspectionRuleSeverity::Medium, InspectionRuleSeverity::Low => 'yellow',
            default => 'neutral',
        };
    }
}