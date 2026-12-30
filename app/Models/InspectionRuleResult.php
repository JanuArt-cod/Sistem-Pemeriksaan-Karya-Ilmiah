<?php

namespace App\Models;

use App\Enums\InspectionRuleResultStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'inspection_run_id',
    'inspection_rule_id',
    'result_status',
    'result_summary',
    'result_data',
    'evaluated_at',
])]
class InspectionRuleResult extends Model
{
    /**
     * @var list<string>
     */
    private const IMMUTABLE_FIELDS = [
        'inspection_run_id',
        'inspection_rule_id',
    ];

    protected static function booted(): void
    {
        static::updating(function (InspectionRuleResult $result): void {
            foreach (self::IMMUTABLE_FIELDS as $field) {
                if ($result->isDirty($field)) {
                    throw new LogicException(
                        "Relasi hasil aturan ({$field}) tidak dapat dipindahkan."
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
            'result_status' => InspectionRuleResultStatus::class,
            'result_data' => 'array',
            'evaluated_at' => 'datetime',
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

    public function isFinding(): bool
    {
        return $this->result_status === InspectionRuleResultStatus::Finding;
    }

    public function isNeedsHumanReview(): bool
    {
        return $this->result_status === InspectionRuleResultStatus::NeedsHumanReview;
    }
}