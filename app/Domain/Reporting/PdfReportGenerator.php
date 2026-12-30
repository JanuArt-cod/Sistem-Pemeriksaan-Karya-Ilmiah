<?php

namespace App\Domain\Reporting;

use App\Enums\InspectionRuleResultStatus;
use App\Enums\PdfReportStatus;
use App\Enums\PdfReportType;
use App\Models\AdminComment;
use App\Models\Finding;
use App\Models\InspectionRun;
use App\Models\PdfReport;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PdfReportGenerator
{
    public function __construct(
        private readonly FindingBuilder $findingBuilder = new FindingBuilder(),
    ) {}

    public function generateAutomatic(InspectionRun $run): PdfReport
    {
        $this->findingBuilder->buildForRun($run);

        $allFindingIds = $run->findings()
            ->orderBy('id')
            ->pluck('id')
            ->all();

        return $this->generate(
            run: $run,
            reportType: PdfReportType::Automatic,
            selectedFindingIds: $allFindingIds,
            selectedCommentIds: [],
            generatedBy: null,
        );
    }

    /**
     * Parameter $selectedFindingIds dipertahankan sementara demi kompatibilitas pemanggil lama,
     * tetapi selalu diabaikan karena PDF tambahan hanya memuat komentar pembimbing (revisi D-018 & D-032).
     *
     * @param  list<int>  $selectedFindingIds
     * @param  list<int>  $selectedCommentIds
     */
    public function generateAdminUpdated(
        InspectionRun $run,
        array $selectedFindingIds = [],
        array $selectedCommentIds = [],
        ?User $generatedBy = null,
    ): PdfReport {
        $this->findingBuilder->buildForRun($run);

        return $this->generate(
            run: $run,
            reportType: PdfReportType::AdminUpdated,
            selectedFindingIds: [],
            selectedCommentIds: $selectedCommentIds,
            generatedBy: $generatedBy,
        );
    }

    /**
     * @param  list<int>  $selectedFindingIds
     * @param  list<int>  $selectedCommentIds
     */
    private function generate(
        InspectionRun $run,
        PdfReportType $reportType,
        array $selectedFindingIds,
        array $selectedCommentIds,
        ?User $generatedBy,
    ): PdfReport {
        /** @var Collection<int, Finding> $selectedFindings */
        $selectedFindings = ($reportType === PdfReportType::Automatic && $selectedFindingIds !== [])
            ? $run->findings()
                ->whereIn('id', $selectedFindingIds)
                ->orderBy('id')
                ->get()
            : collect();

        /** @var Collection<int, AdminComment> $selectedComments */
        $selectedComments = ($reportType === PdfReportType::AdminUpdated && $selectedCommentIds !== [])
            ? AdminComment::query()
                ->with('finding')
                ->where('report_version_id', $run->report_version_id)
                ->whereIn('id', $selectedCommentIds)
                ->orderBy('id')
                ->get()
            : collect();

        $includesAi = $reportType === PdfReportType::Automatic
            && $selectedFindings->contains(
                static fn (Finding $finding): bool => (bool) $finding->is_ai_indicator
            );

        $report = DB::transaction(function () use ($run, $reportType, $includesAi, $generatedBy, $selectedFindings, $selectedComments): PdfReport {
            $lockedRun = InspectionRun::query()->lockForUpdate()->findOrFail($run->id);
            $nextNumber = ((int) PdfReport::query()
                ->where('inspection_run_id', $lockedRun->id)
                ->max('report_number')) + 1;

            $pdfReport = PdfReport::query()->create([
                'inspection_run_id' => $lockedRun->id,
                'report_number' => $nextNumber,
                'report_type' => $reportType,
                'status' => PdfReportStatus::Generating,
                'storage_disk' => 'private',
                'includes_ai_indicators' => $includesAi,
                'generated_by' => $generatedBy?->id,
            ]);

            if ($selectedFindings->isNotEmpty()) {
                $now = now();
                $findingPivot = [];
                foreach ($selectedFindings as $finding) {
                    $findingPivot[$finding->id] = ['created_at' => $now];
                }
                $pdfReport->findings()->attach($findingPivot);
            }

            if ($selectedComments->isNotEmpty()) {
                $now = now();
                $commentPivot = [];
                foreach ($selectedComments as $comment) {
                    $commentPivot[$comment->id] = ['created_at' => $now];
                }
                $pdfReport->comments()->attach($commentPivot);
            }

            return $pdfReport;
        });

        try {
            $run->loadMissing(['reportVersion.submission', 'juknisVersion']);
            $version = $run->reportVersion;
            $submission = $version->submission;
            $juknis = $run->juknisVersion;

            $ruleResults = $reportType === PdfReportType::Automatic
                ? $run->ruleResults()
                    ->with('inspectionRule')
                    ->orderBy('id')
                    ->get()
                : collect();

            $ruleTitlesByCode = [];
            foreach ($ruleResults as $ruleResult) {
                $ruleCode = $ruleResult->inspectionRule?->rule_code;
                $ruleTitle = $ruleResult->inspectionRule?->title;
                if (is_string($ruleCode) && trim($ruleCode) !== '' && is_string($ruleTitle) && trim($ruleTitle) !== '') {
                    $ruleTitlesByCode[trim($ruleCode)] = trim($ruleTitle);
                }
            }

            $regularFindings = $selectedFindings
                ->reject(static fn (Finding $finding): bool => (bool) $finding->is_ai_indicator)
                ->values();
            $aiFindings = $selectedFindings
                ->filter(static fn (Finding $finding): bool => (bool) $finding->is_ai_indicator)
                ->values();

            $counts = [
                'red' => $regularFindings->filter(static fn (Finding $f): bool => $f->highlightTone() === 'red')->count(),
                'yellow' => $regularFindings->filter(static fn (Finding $f): bool => $f->highlightTone() === 'yellow')->count(),
                'neutral' => $regularFindings->filter(static fn (Finding $f): bool => $f->highlightTone() === 'neutral')->count(),
                'ai' => $aiFindings->count(),
                'comments' => $selectedComments->count(),
                'rules_total' => $ruleResults->count(),
                'rules_passed' => $ruleResults->filter(static fn ($r): bool => $r->result_status === InspectionRuleResultStatus::Passed)->count(),
                'rules_finding' => $ruleResults->filter(static fn ($r): bool => $r->result_status === InspectionRuleResultStatus::Finding)->count(),
                'rules_review' => $ruleResults->filter(static fn ($r): bool => $r->result_status === InspectionRuleResultStatus::NeedsHumanReview)->count(),
                'rules_other' => $ruleResults->filter(static fn ($r): bool => in_array($r->result_status, [
                    InspectionRuleResultStatus::NotApplicable,
                    InspectionRuleResultStatus::Error,
                ], true))->count(),
            ];

            $pdf = Pdf::loadView('pdf.inspection-report', [
                'report' => $report,
                'run' => $run,
                'version' => $version,
                'submission' => $submission,
                'juknis' => $juknis,
                'ruleResults' => $ruleResults,
                'ruleTitlesByCode' => $ruleTitlesByCode,
                'regularFindings' => $regularFindings,
                'aiFindings' => $aiFindings,
                'comments' => $selectedComments,
                'counts' => $counts,
            ])->setPaper('a4', 'portrait');

            $pdf->render();
            $dompdf = $pdf->getDomPDF();
            $canvas = $dompdf->getCanvas();
            $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');

            if (is_string($font) && $font !== '') {
                $footerLeft = sprintf(
                    'Sistem Revisi Laporan PKL  |  %s  |  %s',
                    $submission->reference_number ?? ('Run #'.$run->run_number),
                    $report->reportLabel(),
                );
                $y = $canvas->get_height() - 28;
                $color = [0.39, 0.45, 0.55];

                $canvas->page_text(42.5, $y, $footerLeft, $font, 7.2, $color);
                $canvas->page_text(
                    $canvas->get_width() - 128,
                    $y,
                    'Halaman {PAGE_NUM} dari {PAGE_COUNT}',
                    $font,
                    7.2,
                    $color
                );
            }

            $binary = $pdf->output();
            $relativePath = sprintf('pdf-reports/run-%d/%s.pdf', $run->id, Str::uuid()->toString());

            Storage::disk('private')->put($relativePath, $binary);
            $sizeBytes = Storage::disk('private')->size($relativePath);

            $report->update([
                'status' => PdfReportStatus::Completed,
                'pdf_path' => $relativePath,
                'file_size_bytes' => $sizeBytes,
                'generation_error' => null,
                'generated_at' => now(),
            ]);

            return $report->fresh(['findings', 'comments']) ?? $report;
        } catch (Throwable) {
            $report->update([
                'status' => PdfReportStatus::Failed,
                'generation_error' => 'Terjadi kesalahan saat menyusun atau menyimpan dokumen PDF laporan pemeriksaan.',
            ]);

            return $report->fresh(['findings', 'comments']) ?? $report;
        }
    }
}