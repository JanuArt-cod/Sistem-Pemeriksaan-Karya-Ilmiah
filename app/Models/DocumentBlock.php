<?php

namespace App\Models;

use App\Enums\DocumentBlockType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'report_version_id',
    'parent_block_id',
    'block_order',
    'block_type',
    'section_code',
    'section_title',
    'subsection_code',
    'subsection_title',
    'paragraph_code',
    'text_content',
    'style_name',
    'format_metadata',
    'page_number',
])]
class DocumentBlock extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'block_order' => 'integer',
            'block_type' => DocumentBlockType::class,
            'format_metadata' => 'array',
            'page_number' => 'integer',
        ];
    }

    public function reportVersion(): BelongsTo
    {
        return $this->belongsTo(ReportVersion::class);
    }

    public function parentBlock(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_block_id');
    }

    public function childBlocks(): HasMany
    {
        return $this->hasMany(self::class, 'parent_block_id')->orderBy('block_order');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class)->orderBy('id');
    }

    public function locationLabel(): string
    {
        $parts = array_filter([
            $this->section_code,
            $this->subsection_code,
            $this->paragraph_code,
        ]);

        return $parts !== [] ? implode(' / ', $parts) : "Blok #{$this->block_order}";
    }
}