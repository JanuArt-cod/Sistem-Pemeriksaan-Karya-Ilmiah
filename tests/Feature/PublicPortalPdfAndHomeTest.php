<?php

namespace Tests\Feature;

use App\Enums\InspectionRunStatus;
use App\Enums\JuknisVersionStatus;
use App\Enums\PdfReportStatus;
use App\Enums\PdfReportType;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\PdfReport;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicPortalPdfAndHomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_renders_sirapi_landing_instead_of_laravel_welcome(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('SIRAPI');
        $response->assertSee('Kirim Laporan PKL');
        $response->assertSee('Alur Pemeriksaan');
        $response->assertDontSee('Laravel News');
    }

    public function test_student_can_see_and_download_completed_pdf_with_security_headers(): void
    {
        Storage::fake('private');

        $admin = User::factory()->create();
        $juknis = $this->createJuknis($admin);

        [$submission, $token, $version, $run] = $this->createSubmissionBundle($juknis);

        $pdfPath = 'pdf-reports/run-'.$run->id.'/completed.pdf';
        Storage::disk('private')->put($pdfPath, '%PDF-1.7 test content');

        $completedPdf = PdfReport::query()->create([
            'inspection_run_id' => $run->id,
            'report_number' => 1,
            'report_type' => PdfReportType::Automatic,
            'status' => PdfReportStatus::Completed,
            'storage_disk' => 'private',
            'pdf_path' => $pdfPath,
            'file_size_bytes' => 21,
            'includes_ai_indicators' => false,
            'generated_at' => now(),
        ]);

        $generatingPdf = PdfReport::query()->create([
            'inspection_run_id' => $run->id,
            'report_number' => 2,
            'report_type' => PdfReportType::AdminUpdated,
            'status' => PdfReportStatus::Generating,
            'storage_disk' => 'private',
            'includes_ai_indicators' => false,
        ]);

        $failedPdf = PdfReport::query()->create([
            'inspection_run_id' => $run->id,
            'report_number' => 3,
            'report_type' => PdfReportType::AdminUpdated,
            'status' => PdfReportStatus::Failed,
            'storage_disk' => 'private',
            'includes_ai_indicators' => false,
            'generation_error' => 'Gagal uji',
        ]);

        // 1. Portal hanya menampilkan PDF completed
        $portalResponse = $this->get(route('submissions.portal', ['token' => $token]));
        $portalResponse->assertOk();
        $portalResponse->assertSee('Unduh Hasil (PDF #1)');
        $portalResponse->assertDontSee('PDF #2');
        $portalResponse->assertDontSee('PDF #3');

        // 2. Unduh PDF completed berhasil + header privasi lengkap
        $downloadResponse = $this->get(route('submissions.versions.pdf.download', [
            'token' => $token,
            'versionNumber' => $version->version_number,
            'pdfReport' => $completedPdf->id,
        ]));
        $downloadResponse->assertOk();
        $downloadResponse->assertHeader('Content-Type', 'application/pdf');
        $downloadResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $downloadResponse->assertHeader('Referrer-Policy', 'no-referrer');
        $downloadResponse->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString(
            'no-store',
            (string) $downloadResponse->headers->get('Cache-Control')
        );

        // 3. PDF generating & failed ditolak (404)
        $this->get(route('submissions.versions.pdf.download', [
            'token' => $token,
            'versionNumber' => $version->version_number,
            'pdfReport' => $generatingPdf->id,
        ]))->assertNotFound();

        $this->get(route('submissions.versions.pdf.download', [
            'token' => $token,
            'versionNumber' => $version->version_number,
            'pdfReport' => $failedPdf->id,
        ]))->assertNotFound();

        // 4. Isolasi lintas pengajuan & nomor versi
        [$otherSubmission, $otherToken, $otherVersion, $otherRun] = $this->createSubmissionBundle($juknis);
        $otherPath = 'pdf-reports/run-'.$otherRun->id.'/other.pdf';
        Storage::disk('private')->put($otherPath, '%PDF-1.7 other');
        $otherPdf = PdfReport::query()->create([
            'inspection_run_id' => $otherRun->id,
            'report_number' => 1,
            'report_type' => PdfReportType::Automatic,
            'status' => PdfReportStatus::Completed,
            'storage_disk' => 'private',
            'pdf_path' => $otherPath,
            'file_size_bytes' => 14,
            'includes_ai_indicators' => false,
            'generated_at' => now(),
        ]);

        // Token A tidak bisa mengunduh PDF milik B
        $this->get(route('submissions.versions.pdf.download', [
            'token' => $token,
            'versionNumber' => $version->version_number,
            'pdfReport' => $otherPdf->id,
        ]))->assertNotFound();

        // Nomor versi salah pada pengajuan sendiri ditolak
        $this->get(route('submissions.versions.pdf.download', [
            'token' => $otherToken,
            'versionNumber' => 99,
            'pdfReport' => $otherPdf->id,
        ]))->assertNotFound();
    }

    private function createJuknis(User $admin): JuknisVersion
    {
        return JuknisVersion::query()->create([
            'version_number' => 'JUKNIS-'.Str::upper(Str::random(4)),
            'title' => 'Pedoman Uji Portal',
            'source_filename' => 'pedoman.pdf',
            'storage_disk' => 'private',
            'document_path' => 'juknis/pedoman.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'sha256' => hash('sha256', Str::random(12)),
            'status' => JuknisVersionStatus::Active,
            'published_at' => now(),
            'uploaded_by' => $admin->id,
        ]);
    }

    /**
     * @return array{0: Submission, 1: string, 2: ReportVersion, 3: InspectionRun}
     */
    private function createSubmissionBundle(JuknisVersion $juknis): array
    {
        $plainToken = Str::random(40);

        $submission = Submission::query()->create([
            'reference_number' => 'PKL-2026-'.Str::upper(Str::random(8)),
            'access_token_hash' => Submission::hashAccessToken($plainToken),
            'juknis_version_id' => $juknis->id,
            'student_name' => 'Siswa Uji',
            'class_name' => 'XII TKJ 1',
            'nis' => (string) random_int(10000000, 99999999),
            'internship_place' => 'PT Uji Portal',
            'whatsapp' => '081234567890',
            'status' => SubmissionStatus::Active,
        ]);

        $version = ReportVersion::query()->create([
            'submission_id' => $submission->id,
            'version_number' => 1,
            'source_filename' => 'laporan-v1.docx',
            'storage_disk' => 'private',
            'docx_path' => 'submissions/'.Str::uuid().'.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'file_size_bytes' => 2048,
            'sha256' => hash('sha256', Str::random(12)),
            'processing_status' => ReportProcessingStatus::Completed,
            'uploaded_at' => now(),
        ]);

        $run = InspectionRun::query()->create([
            'report_version_id' => $version->id,
            'juknis_version_id' => $juknis->id,
            'run_number' => 1,
            'status' => InspectionRunStatus::Completed,
            'engine_version' => 'phase7-language-content-v1',
            'rule_set_hash' => hash('sha256', 'rules'),
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        return [$submission, $plainToken, $version, $run];
    }
}