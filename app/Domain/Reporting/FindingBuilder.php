<?php

namespace App\Domain\Reporting;

use App\Enums\FindingCategory;
use App\Enums\FindingSourceType;
use App\Enums\InspectionRuleResultStatus;
use App\Enums\InspectionRuleSeverity;
use App\Models\DocumentBlock;
use App\Models\Finding;
use App\Models\InspectionRule;
use App\Models\InspectionRuleResult;
use App\Models\InspectionRun;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FindingBuilder
{
    /**
     * Membangun catatan findings terstruktur dari seluruh inspection_rule_results milik suatu run.
     * Idempoten: jika run sudah memiliki findings, mengembalikan data yang ada tanpa duplikasi.
     *
     * @return Collection<int, Finding>
     */
    public function buildForRun(InspectionRun $run): Collection
    {
        $existing = $run->findings()->get();
        if ($existing->isNotEmpty()) {
            return $existing;
        }

        return DB::transaction(function () use ($run): Collection {
            $lockedRun = InspectionRun::query()->lockForUpdate()->findOrFail($run->id);

            $existingLocked = $lockedRun->findings()->get();
            if ($existingLocked->isNotEmpty()) {
                return $existingLocked;
            }

            /** @var Collection<int, InspectionRuleResult> $ruleResults */
            $ruleResults = $lockedRun->ruleResults()
                ->with('inspectionRule')
                ->orderBy('id')
                ->get();

            $blocksByOrder = DocumentBlock::query()
                ->where('report_version_id', $lockedRun->report_version_id)
                ->get(['id', 'block_order', 'section_code', 'section_title', 'subsection_code', 'subsection_title', 'paragraph_code', 'page_number'])
                ->keyBy('block_order');

            $regularSeq = 0;
            $aiSeq = 0;
            $created = collect();

            foreach ($ruleResults as $ruleResult) {
                $rule = $ruleResult->inspectionRule;
                $data = is_array($ruleResult->result_data) ? $ruleResult->result_data : [];
                $isAiRule = ($data['is_ai_indicator'] ?? false) === true
                    || $rule?->category?->value === 'ai_indicator';

                if ($isAiRule) {
                    if ($ruleResult->result_status !== InspectionRuleResultStatus::NeedsHumanReview) {
                        continue;
                    }

                    $indicators = $data['indicators'] ?? null;
                    if (! is_array($indicators) || $indicators === []) {
                        continue;
                    }

                    foreach ($indicators as $item) {
                        if (! is_array($item)) {
                            continue;
                        }

                        $aiSeq++;
                        $code = sprintf('AI%02d', $aiSeq);
                        $created->push($this->createFindingRecord(
                            $lockedRun,
                            $rule,
                            $ruleResult,
                            $item,
                            $code,
                            true,
                            $blocksByOrder
                        ));
                    }

                    continue;
                }

                if ($ruleResult->result_status !== InspectionRuleResultStatus::Finding) {
                    continue;
                }

                $items = $data['findings'] ?? null;
                if (is_array($items) && $items !== []) {
                    foreach ($items as $item) {
                        if (! is_array($item)) {
                            continue;
                        }

                        $regularSeq++;
                        $code = sprintf('R%02d', $regularSeq);
                        $created->push($this->createFindingRecord(
                            $lockedRun,
                            $rule,
                            $ruleResult,
                            $item,
                            $code,
                            false,
                            $blocksByOrder
                        ));
                    }
                } else {
                    $regularSeq++;
                    $code = sprintf('R%02d', $regularSeq);
                    $fallbackItem = [
                        'message' => $ruleResult->result_summary ?: ($rule?->failure_message ?: 'Temuan pemeriksaan terdeteksi.'),
                        'suggestion' => $rule?->suggestion_template,
                        'severity' => $rule?->severity?->value ?? 'medium',
                        'evidence' => $data,
                    ];

                    $created->push($this->createFindingRecord(
                        $lockedRun,
                        $rule,
                        $ruleResult,
                        $fallbackItem,
                        $code,
                        false,
                        $blocksByOrder
                    ));
                }
            }

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  Collection<int, DocumentBlock>  $blocksByOrder
     */
    private function createFindingRecord(
        InspectionRun $run,
        ?InspectionRule $rule,
        InspectionRuleResult $ruleResult,
        array $item,
        string $findingCode,
        bool $isAiIndicator,
        Collection $blocksByOrder
    ): Finding {
        $blockOrder = isset($item['block_order']) && is_numeric($item['block_order'])
            ? (int) $item['block_order']
            : null;
        $block = $blockOrder !== null ? $blocksByOrder->get($blockOrder) : null;

        $evidence = is_array($item['evidence'] ?? null) ? $item['evidence'] : [];
        $sourceType = $isAiIndicator
            ? FindingSourceType::AiHeuristic
            : $this->resolveSourceType(
                $item['source_type'] ?? $evidence['source_type'] ?? ($ruleResult->result_data['source_type'] ?? null),
                $rule
            );

        $category = $isAiIndicator
            ? FindingCategory::AiIndicator
            : $this->resolveCategory($item['category'] ?? $rule?->category?->value);

        $severity = $isAiIndicator
            ? InspectionRuleSeverity::Info
            : $this->resolveSeverity($item['severity'] ?? $rule?->severity?->value);

        $excerpt = isset($item['excerpt']) && is_string($item['excerpt']) && trim($item['excerpt']) !== ''
            ? trim($item['excerpt'])
            : null;

        $explanation = trim((string) ($item['explanation'] ?? $item['message'] ?? $ruleResult->result_summary ?? ''));
        if ($explanation === '') {
            $explanation = $rule?->failure_message ?: 'Perlu penyesuaian sesuai pedoman laporan PKL.';
        }

        $suggestionRaw = $item['suggestion'] ?? $rule?->suggestion_template;
        $suggestion = is_string($suggestionRaw) && trim($suggestionRaw) !== '' ? trim($suggestionRaw) : null;

        $metadata = array_filter([
            'rule_code' => $item['rule_code'] ?? $rule?->rule_code,
            'rule_title' => $this->truncateNullable($rule?->title, 200),
            'location_label' => $item['location_label'] ?? null,
            'block_order' => $blockOrder,
            'evidence' => $evidence !== [] ? $evidence : null,
            'raw_source_type' => $item['source_type'] ?? $evidence['source_type'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);

        return Finding::query()->create([
            'inspection_run_id' => $run->id,
            'inspection_rule_id' => $rule?->id,
            'document_block_id' => $block?->id,
            'finding_code' => $findingCode,
            'source_type' => $sourceType,
            'category' => $category,
            'severity' => $severity,
            'is_ai_indicator' => $isAiIndicator,
            'include_in_pdf_default' => true,
            'section_code' => $this->truncateNullable($item['section_code'] ?? $block?->section_code, 40, false),
            'section_title' => $this->truncateNullable($item['section_title'] ?? $block?->section_title, 200),
            'subsection_code' => $this->truncateNullable($item['subsection_code'] ?? $block?->subsection_code, 40, false),
            'subsection_title' => $this->truncateNullable($item['subsection_title'] ?? $block?->subsection_title, 200),
            'paragraph_code' => $this->truncateNullable($item['paragraph_code'] ?? $block?->paragraph_code, 30, false),
            'page_number' => isset($item['page_number']) && is_numeric($item['page_number'])
                ? (int) $item['page_number']
                : $block?->page_number,
            'quote_text' => $excerpt,
            'start_offset' => isset($item['start_offset']) && is_numeric($item['start_offset']) ? (int) $item['start_offset'] : null,
            'end_offset' => isset($item['end_offset']) && is_numeric($item['end_offset']) ? (int) $item['end_offset'] : null,
            'original_text' => $excerpt,
            'explanation' => $explanation,
            'suggestion' => $suggestion,
            'metadata' => $metadata !== [] ? $metadata : null,
        ]);
    }

    private function truncateNullable(mixed $value, int $maxLength, bool $appendEllipsis = true): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (mb_strlen($trimmed, 'UTF-8') <= $maxLength) {
            return $trimmed;
        }

        if (! $appendEllipsis) {
            return mb_substr($trimmed, 0, $maxLength, 'UTF-8');
        }

        return rtrim(mb_substr($trimmed, 0, max(1, $maxLength - 1), 'UTF-8')).'…';
    }

    private function resolveSourceType(mixed $raw, ?InspectionRule $rule): FindingSourceType
    {
        $normalized = is_string($raw) ? strtolower(trim($raw)) : '';

        return match ($normalized) {
            'dictionary' => FindingSourceType::Dictionary,
            'content_rubric' => FindingSourceType::ContentRubric,
            'ai_heuristic' => FindingSourceType::AiHeuristic,
            'admin' => FindingSourceType::Admin,
            'heuristic', 'rule_engine' => FindingSourceType::RuleEngine,
            default => match ($rule?->category?->value) {
                'content' => FindingSourceType::ContentRubric,
                'ai_indicator' => FindingSourceType::AiHeuristic,
                'manual_review' => FindingSourceType::Admin,
                default => FindingSourceType::RuleEngine,
            },
        };
    }

    private function resolveCategory(mixed $raw): FindingCategory
    {
        $normalized = is_string($raw) ? strtolower(trim($raw)) : '';

        if ($normalized === 'manual_review' || $normalized === 'manual_note') {
            return FindingCategory::ManualNote;
        }

        return FindingCategory::tryFrom($normalized) ?? FindingCategory::ManualNote;
    }

    private function resolveSeverity(mixed $raw): InspectionRuleSeverity
    {
        $normalized = is_string($raw) ? strtolower(trim($raw)) : '';

        return InspectionRuleSeverity::tryFrom($normalized) ?? InspectionRuleSeverity::Medium;
    }
}