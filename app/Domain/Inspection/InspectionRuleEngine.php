<?php

namespace App\Domain\Inspection;

use App\Enums\DocumentBlockType;
use App\Enums\InspectionRuleResultStatus;
use App\Enums\InspectionRunStatus;
use App\Models\DocumentBlock;
use App\Models\InspectionRule;
use App\Models\InspectionRuleResult;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\ReportVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Throwable;

class InspectionRuleEngine
{
    public const ENGINE_VERSION = 'phase7-language-content-v1';

    public const DEFAULT_MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly DocxFormatMetadataReader $metadataReader = new DocxFormatMetadataReader(),
        private readonly DocumentStructureAnalyzer $structureAnalyzer = new DocumentStructureAnalyzer(),
        private readonly FormatRuleEvaluator $formatEvaluator = new FormatRuleEvaluator(),
        private readonly StructureAndAdminRuleEvaluator $structureAdminEvaluator = new StructureAndAdminRuleEvaluator(),
        private readonly LanguageAndReferenceRuleEvaluator $languageReferenceEvaluator = new LanguageAndReferenceRuleEvaluator(),
        private readonly ContentRubricRuleEvaluator $contentRubricEvaluator = new ContentRubricRuleEvaluator(),
        private readonly AiIndicatorHeuristicEvaluator $aiIndicatorEvaluator = new AiIndicatorHeuristicEvaluator(),
    ) {}

    /**
     * Mengeksekusi pemeriksaan deterministik untuk satu ReportVersion dan menyimpan
     * inspection_runs serta inspection_rule_results secara atomik.
     *
     * @param  array<string, mixed>|null  $docxMetadataOverride  Opsional untuk pengujian terisolasi dengan blok sintetis.
     */
    public function run(
        ReportVersion $reportVersion,
        ?InspectionRun $existingRun = null,
        ?array $docxMetadataOverride = null,
    ): InspectionRun {
        [$lockedVersion, $juknisVersion, $run] = $this->prepareRun($reportVersion, $existingRun);

        try {
            $rawBlocks = $this->loadNormalizedBlocks($lockedVersion);

            if ($rawBlocks === []) {
                return $this->markRunFailed(
                    $run,
                    'DOCUMENT_BLOCKS_EMPTY',
                    'Hasil ekstraksi dokumen belum tersedia sehingga pemeriksaan belum dapat dijalankan.'
                );
            }

            [$docxMetadata, $metadataError] = $this->resolveDocxMetadata($lockedVersion, $docxMetadataOverride);

            if ($metadataError !== null) {
                return $this->markRunFailed($run, $metadataError['code'], $metadataError['summary']);
            }

            $structure = $this->structureAnalyzer->analyze($rawBlocks);
            $context = InspectionRuleEvaluatorContext::fromBlocks($rawBlocks, $docxMetadata, $structure);

            $enabledRules = $juknisVersion->rules()
                ->where('is_enabled', true)
                ->orderBy('sort_order')
                ->orderBy('rule_code')
                ->orderBy('id')
                ->get();

            $evaluation = $this->evaluateContext($context, $enabledRules);
            $evaluatedAt = now();

            DB::transaction(function () use ($run, $evaluation, $evaluatedAt): void {
                foreach ($evaluation['results'] as $entry) {
                    /** @var InspectionRule $rule */
                    $rule = $entry['rule'];
                    /** @var RuleEvaluationResult $result */
                    $result = $entry['result'];

                    InspectionRuleResult::query()->updateOrCreate(
                        [
                            'inspection_run_id' => $run->id,
                            'inspection_rule_id' => $rule->id,
                        ],
                        [
                            'result_status' => $result->status,
                            'result_summary' => $result->summary,
                            'result_data' => $result->data,
                            'evaluated_at' => $evaluatedAt,
                        ]
                    );
                }

                $run->update([
                    'status' => InspectionRunStatus::Completed,
                    'summary' => $evaluation['summary'],
                    'next_retry_at' => null,
                    'last_error_code' => null,
                    'last_error_summary' => null,
                    'finished_at' => $evaluatedAt,
                ]);
            });

            return $run->fresh(['ruleResults.inspectionRule']) ?? $run;
        } catch (Throwable) {
            return $this->markRunFailed(
                $run,
                'ENGINE_UNEXPECTED_ERROR',
                'Terjadi kesalahan internal saat menjalankan mesin pemeriksaan dokumen.'
            );
        }
    }

    /**
     * Evaluasi murni tanpa menulis ke database (nyaman untuk pengujian unit).
     *
     * @param  iterable<int, InspectionRule>  $rules
     * @return array{
     *     results: list<array{rule: InspectionRule, result: RuleEvaluationResult}>,
     *     summary: array<string, mixed>
     * }
     */
    public function evaluateContext(InspectionRuleEvaluatorContext $context, iterable $rules): array
    {
        $results = [];
        $statusCounts = [
            InspectionRuleResultStatus::Passed->value => 0,
            InspectionRuleResultStatus::Finding->value => 0,
            InspectionRuleResultStatus::NotApplicable->value => 0,
            InspectionRuleResultStatus::NeedsHumanReview->value => 0,
            InspectionRuleResultStatus::Error->value => 0,
        ];
        $severityCounts = [
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
            'info' => 0,
        ];
        $categoryCounts = [];
        $unsupportedRuleCodes = [];
        $errorRuleCodes = [];
        $findingsCount = 0;
        $aiIndicatorFlaggedRules = 0;
        $aiIndicatorNotesCount = 0;

        foreach ($rules as $rule) {
            $result = $this->evaluateSingleRule($rule, $context);
            $results[] = [
                'rule' => $rule,
                'result' => $result,
            ];

            $statusValue = $result->status->value;
            $statusCounts[$statusValue] = ($statusCounts[$statusValue] ?? 0) + 1;

            $categoryKey = $rule->category?->value ?? 'unknown';
            if (! isset($categoryCounts[$categoryKey])) {
                $categoryCounts[$categoryKey] = [
                    InspectionRuleResultStatus::Passed->value => 0,
                    InspectionRuleResultStatus::Finding->value => 0,
                    InspectionRuleResultStatus::NotApplicable->value => 0,
                    InspectionRuleResultStatus::NeedsHumanReview->value => 0,
                    InspectionRuleResultStatus::Error->value => 0,
                ];
            }
            $categoryCounts[$categoryKey][$statusValue]++;

            if (($result->data['reason'] ?? null) === 'not_supported_in_engine_version') {
                $unsupportedRuleCodes[] = $rule->rule_code;
            }

            if ($result->status === InspectionRuleResultStatus::Error) {
                $errorRuleCodes[] = $rule->rule_code;
            }

            $isAiIndicator = ($result->data['is_ai_indicator'] ?? false) === true
                || $categoryKey === 'ai_indicator';

            if ($isAiIndicator) {
                if ($result->status === InspectionRuleResultStatus::NeedsHumanReview) {
                    $aiIndicatorFlaggedRules++;
                    $indicatorItems = $result->data['indicators'] ?? null;
                    $aiIndicatorNotesCount += is_array($indicatorItems) ? count($indicatorItems) : 0;
                }

                continue;
            }

            if ($result->status === InspectionRuleResultStatus::Finding) {
                $findingItems = $result->data['findings'] ?? null;

                if (is_array($findingItems) && $findingItems !== []) {
                    foreach ($findingItems as $item) {
                        $findingsCount++;
                        $severity = $this->normalizeSeverity(
                            is_array($item) ? ($item['severity'] ?? null) : null,
                            $rule
                        );
                        $severityCounts[$severity]++;
                    }
                } else {
                    $findingsCount++;
                    $severity = $this->normalizeSeverity(null, $rule);
                    $severityCounts[$severity]++;
                }
            }
        }

        $warnings = [];
        if ($results === []) {
            $warnings[] = 'Tidak ada aturan pemeriksaan aktif pada versi juknis ini.';
        }

        return [
            'results' => $results,
            'summary' => [
                'engine_version' => self::ENGINE_VERSION,
                'total_rules_evaluated' => count($results),
                'status_counts' => $statusCounts,
                'category_counts' => $categoryCounts,
                'findings_count' => $findingsCount,
                'severity_counts' => $severityCounts,
                'ai_indicator_summary' => [
                    'flagged_rules_count' => $aiIndicatorFlaggedRules,
                    'notes_count' => $aiIndicatorNotesCount,
                    'include_in_pdf_default' => false,
                ],
                'supported_rule_codes_count' => count(self::supportedRuleCodes()),
                'unsupported_rule_codes' => $unsupportedRuleCodes,
                'error_rule_codes' => $errorRuleCodes,
                'format_alignment_verified' => $context->formatAlignmentVerified,
                'structure_summary' => $context->structure->toSummaryArray(),
                'warnings' => $warnings,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function supportedRuleCodes(): array
    {
        return array_values(array_unique(array_merge(
            FormatRuleEvaluator::SUPPORTED_RULE_CODES,
            StructureAndAdminRuleEvaluator::SUPPORTED_RULE_CODES,
            LanguageAndReferenceRuleEvaluator::SUPPORTED_RULE_CODES,
            ContentRubricRuleEvaluator::SUPPORTED_RULE_CODES,
            AiIndicatorHeuristicEvaluator::SUPPORTED_RULE_CODES,
        )));
    }

    private function evaluateSingleRule(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $code = strtoupper(trim((string) $rule->rule_code));

        try {
            if (in_array($code, FormatRuleEvaluator::SUPPORTED_RULE_CODES, true)) {
                return $this->formatEvaluator->evaluate($rule, $context);
            }

            if (in_array($code, StructureAndAdminRuleEvaluator::SUPPORTED_RULE_CODES, true)) {
                return $this->structureAdminEvaluator->evaluate($rule, $context);
            }

            if (in_array($code, LanguageAndReferenceRuleEvaluator::SUPPORTED_RULE_CODES, true)) {
                return $this->languageReferenceEvaluator->evaluate($rule, $context);
            }

            if (in_array($code, ContentRubricRuleEvaluator::SUPPORTED_RULE_CODES, true)) {
                return $this->contentRubricEvaluator->evaluate($rule, $context);
            }

            if (in_array($code, AiIndicatorHeuristicEvaluator::SUPPORTED_RULE_CODES, true)) {
                return $this->aiIndicatorEvaluator->evaluate($rule, $context);
            }

            return RuleEvaluationResult::notApplicable(
                "Aturan {$code} belum didukung oleh mesin pemeriksaan versi ini.",
                [
                    'reason' => 'not_supported_in_engine_version',
                    'engine_version' => self::ENGINE_VERSION,
                    'rule_code' => $code,
                ]
            );
        } catch (Throwable $exception) {
            return RuleEvaluationResult::error(
                "Terjadi kesalahan internal saat mengevaluasi aturan {$code}.",
                [
                    'rule_code' => $code,
                    'error_class' => class_basename($exception),
                    'reason' => 'rule_evaluator_exception',
                ]
            );
        }
    }

    /**
     * @return array{0: ReportVersion, 1: JuknisVersion, 2: InspectionRun}
     */
    private function prepareRun(ReportVersion $reportVersion, ?InspectionRun $existingRun): array
    {
        return DB::transaction(function () use ($reportVersion, $existingRun): array {
            /** @var ReportVersion $lockedVersion */
            $lockedVersion = ReportVersion::query()
                ->with('submission.juknisVersion')
                ->whereKey($reportVersion->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $submission = $lockedVersion->submission;

            if ($submission === null || $submission->juknisVersion === null) {
                throw new LogicException('Versi laporan tidak memiliki pengajuan atau versi juknis yang terkunci.');
            }

            /** @var JuknisVersion $juknisVersion */
            $juknisVersion = $submission->juknisVersion;

            if ($existingRun !== null) {
                /** @var InspectionRun $lockedRun */
                $lockedRun = InspectionRun::query()
                    ->whereKey($existingRun->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $lockedRun->report_version_id !== (int) $lockedVersion->getKey()) {
                    throw new LogicException('InspectionRun tidak sesuai dengan versi laporan yang diperiksa.');
                }

                if ((int) $lockedRun->juknis_version_id !== (int) $juknisVersion->getKey()) {
                    throw new LogicException('Versi juknis pada InspectionRun tidak sesuai dengan versi juknis pengajuan.');
                }

                if ($lockedRun->status->isTerminal()) {
                    throw new LogicException('InspectionRun sudah berstatus terminal dan tidak dapat dijalankan ulang di baris yang sama.');
                }

                $lockedRun->update([
                    'status' => InspectionRunStatus::Processing,
                    'attempt_count' => $lockedRun->attempt_count + 1,
                    'next_retry_at' => null,
                    'last_error_code' => null,
                    'last_error_summary' => null,
                    'started_at' => $lockedRun->started_at ?? now(),
                    'finished_at' => null,
                ]);

                return [$lockedVersion, $juknisVersion, $lockedRun];
            }

            $nextRunNumber = ((int) (InspectionRun::query()
                ->where('report_version_id', $lockedVersion->getKey())
                ->max('run_number') ?? 0)) + 1;

            $run = InspectionRun::query()->create([
                'report_version_id' => $lockedVersion->getKey(),
                'juknis_version_id' => $juknisVersion->getKey(),
                'run_number' => $nextRunNumber,
                'status' => InspectionRunStatus::Processing,
                'attempt_count' => 1,
                'max_attempts' => self::DEFAULT_MAX_ATTEMPTS,
                'engine_version' => self::ENGINE_VERSION,
                'rule_set_hash' => $juknisVersion->computeRuleSetHash(),
                'started_at' => now(),
            ]);

            return [$lockedVersion, $juknisVersion, $run];
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadNormalizedBlocks(ReportVersion $reportVersion): array
    {
        /** @var Collection<int, DocumentBlock> $blocks */
        $blocks = $reportVersion->documentBlocks()
            ->orderBy('block_order')
            ->get();

        $normalized = [];

        foreach ($blocks as $block) {
            $type = $block->block_type;

            $normalized[] = [
                'block_order' => (int) $block->block_order,
                'block_type' => $type instanceof DocumentBlockType ? $type->value : (string) $type,
                'section_code' => $block->section_code,
                'section_title' => $block->section_title,
                'subsection_code' => $block->subsection_code,
                'subsection_title' => $block->subsection_title,
                'paragraph_code' => $block->paragraph_code,
                'text_content' => $block->text_content,
                'style_name' => $block->style_name,
                'format_metadata' => is_array($block->format_metadata) ? $block->format_metadata : [],
                'page_number' => $block->page_number !== null ? (int) $block->page_number : null,
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>|null  $docxMetadataOverride
     * @return array{0: array<string, mixed>, 1: array{code: string, summary: string}|null}
     */
    private function resolveDocxMetadata(ReportVersion $reportVersion, ?array $docxMetadataOverride): array
    {
        if ($docxMetadataOverride !== null) {
            return [$docxMetadataOverride, null];
        }

        $disk = Storage::disk($reportVersion->storage_disk);

        if (! $disk->exists($reportVersion->docx_path)) {
            return [[], [
                'code' => 'DOCX_FILE_MISSING',
                'summary' => 'File DOCX pada penyimpanan privat tidak ditemukan sehingga metadata format tidak dapat dibaca.',
            ]];
        }

        try {
            $metadata = $this->metadataReader->read($disk->path($reportVersion->docx_path));

            return [$metadata, null];
        } catch (Throwable) {
            return [[], [
                'code' => 'DOCX_METADATA_READ_FAILED',
                'summary' => 'Metadata format OOXML dari file DOCX tidak dapat dibaca. Pastikan berkas tidak rusak.',
            ]];
        }
    }

    private function markRunFailed(InspectionRun $run, string $errorCode, string $errorSummary): InspectionRun
    {
        $run->update([
            'status' => InspectionRunStatus::Failed,
            'last_error_code' => mb_substr($errorCode, 0, 80, 'UTF-8'),
            'last_error_summary' => $errorSummary,
            'finished_at' => now(),
        ]);

        return $run->fresh() ?? $run;
    }

    private function normalizeSeverity(mixed $rawSeverity, InspectionRule $rule): string
    {
        $value = is_string($rawSeverity) && trim($rawSeverity) !== ''
            ? strtolower(trim($rawSeverity))
            : strtolower((string) ($rule->severity?->value ?? 'medium'));

        return in_array($value, ['critical', 'high', 'medium', 'low', 'info'], true)
            ? $value
            : 'medium';
    }
}