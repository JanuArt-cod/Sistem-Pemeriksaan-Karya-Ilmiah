<?php

namespace App\Models;

use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleSeverity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'juknis_version_id',
    'rule_code',
    'title',
    'category',
    'check_method',
    'target_section',
    'rule_definition',
    'parameters',
    'failure_message',
    'suggestion_template',
    'severity',
    'is_enabled',
    'sort_order',
])]
class InspectionRule extends Model
{
    protected static function booted(): void
    {
        static::saving(function (InspectionRule $rule): void {
            if ($rule->exists && $rule->isDirty('juknis_version_id')) {
                throw new LogicException('Aturan pemeriksaan tidak dapat dipindahkan ke versi juknis lain.');
            }

            $version = JuknisVersion::query()->find($rule->juknis_version_id);

            if (! $version || ! $version->isEditable()) {
                throw new LogicException(
                    'Aturan tidak dapat ditambah atau diubah karena versi juknis sudah terkunci.'
                );
            }
        });

        static::deleting(function (InspectionRule $rule): void {
            $version = JuknisVersion::query()->find($rule->juknis_version_id);

            if (! $version || ! $version->isEditable()) {
                throw new LogicException(
                    'Aturan tidak dapat dihapus karena versi juknis sudah terkunci.'
                );
            }

            if ($rule->isUsedInHistory()) {
                throw new LogicException(
                    'Aturan ini sudah memiliki riwayat hasil pemeriksaan atau temuan sehingga tidak dapat dihapus. Edit atau nonaktifkan aturan ini saja.'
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
            'category' => InspectionRuleCategory::class,
            'check_method' => InspectionRuleCheckMethod::class,
            'severity' => InspectionRuleSeverity::class,
            'parameters' => 'array',
            'is_enabled' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function juknisVersion(): BelongsTo
    {
        return $this->belongsTo(JuknisVersion::class);
    }

    public function ruleResults(): HasMany
    {
        return $this->hasMany(InspectionRuleResult::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class)->orderBy('id');
    }

    public function isUsedInHistory(): bool
    {
        if (! $this->exists) {
            return false;
        }

        return $this->ruleResults()->exists() || $this->findings()->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function toSnapshotArray(): array
    {
        return [
            'rule_code' => $this->rule_code,
            'title' => $this->title,
            'category' => $this->category?->value ?? (string) $this->category,
            'check_method' => $this->check_method?->value ?? (string) $this->check_method,
            'target_section' => $this->target_section,
            'rule_definition' => $this->rule_definition,
            'parameters' => self::canonicalizeValue($this->parameters),
            'failure_message' => $this->failure_message,
            'suggestion_template' => $this->suggestion_template,
            'severity' => $this->severity?->value ?? (string) $this->severity,
            'is_enabled' => (bool) $this->is_enabled,
            'sort_order' => (int) $this->sort_order,
        ];
    }

    private static function canonicalizeValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(
            static fn (mixed $item): mixed => self::canonicalizeValue($item),
            $value
        );
    }
}