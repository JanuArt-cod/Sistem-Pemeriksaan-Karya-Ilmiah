<?php

namespace App\Models;

use App\Enums\AdminCommentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'report_version_id',
    'finding_id',
    'user_id',
    'comment_type',
    'comment_text',
    'include_in_pdf',
])]
class AdminComment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'comment_type' => AdminCommentType::class,
            'include_in_pdf' => 'boolean',
        ];
    }

    public function reportVersion(): BelongsTo
    {
        return $this->belongsTo(ReportVersion::class);
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pdfReports(): BelongsToMany
    {
        return $this->belongsToMany(PdfReport::class, 'pdf_report_comments')
            ->withPivot('created_at');
    }
}