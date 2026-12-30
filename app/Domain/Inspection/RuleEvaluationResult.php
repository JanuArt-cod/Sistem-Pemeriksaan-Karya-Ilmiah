<?php

namespace App\Domain\Inspection;

use App\Enums\InspectionRuleResultStatus;

readonly class RuleEvaluationResult
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public InspectionRuleResultStatus $status,
        public string $summary,
        public array $data = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function passed(string $summary, array $data = []): self
    {
        return new self(InspectionRuleResultStatus::Passed, $summary, $data);
    }

    /**
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, mixed>  $data
     */
    public static function finding(string $summary, array $findings = [], array $data = []): self
    {
        if ($findings !== []) {
            $data['findings'] = $findings;
        }

        return new self(InspectionRuleResultStatus::Finding, $summary, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function notApplicable(string $summary, array $data = []): self
    {
        return new self(InspectionRuleResultStatus::NotApplicable, $summary, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function needsHumanReview(string $summary, array $data = []): self
    {
        return new self(InspectionRuleResultStatus::NeedsHumanReview, $summary, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function error(string $summary, array $data = []): self
    {
        return new self(InspectionRuleResultStatus::Error, $summary, $data);
    }

    /**
     * @return array{result_status: string, result_summary: string, result_data: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'result_status' => $this->status->value,
            'result_summary' => $this->summary,
            'result_data' => $this->data,
        ];
    }
}