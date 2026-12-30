<?php

namespace Tests\Feature;

use App\Enums\AdminNotificationType;
use App\Enums\InspectionRunStatus;
use App\Enums\JuknisVersionStatus;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Jobs\ProcessReportInspectionJob;
use App\Models\AdminNotification;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Monolog\Handler\TestHandler;
use Tests\TestCase;
use ZipArchive;

class StudentSubmissionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Queue::fake();
        config([
            'logging.channels.security' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
                'level' => 'info',
            ],
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    private function securityLogHandler(): TestHandler
    {
        $handler = Log::channel('security')->getLogger()->getHandlers()[0] ?? null;
        $this->assertInstanceOf(TestHandler::class, $handler);

        return $handler;
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'name' => 'Pembimbing PKL',
            'email' => 'pembimbing@smkbim.test',
        ]);
    }

    private function createJuknisVersion(
        User $admin,
        string $versionNumber = '2026.1',
        JuknisVersionStatus $status = JuknisVersionStatus::Active
    ): JuknisVersion {
        return JuknisVersion::query()->create([
            'version_number' => $versionNumber,
            'title' => "Pedoman PKL {$versionNumber}",
            'source_filename' => "pedoman-{$versionNumber}.pdf",
            'storage_disk' => 'private',
            'document_path' => "juknis/pedoman-{$versionNumber}.pdf",
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'sha256' => hash('sha256', "juknis-{$versionNumber}"),
            'status' => $status,
            'uploaded_by' => $admin->getKey(),
            'published_at' => $status === JuknisVersionStatus::Active ? now() : null,
        ]);
    }

    /**
     * @param  array<string, string>  $extraEntries
     */
    private function makeDocxUpload(
        string $filename = 'laporan-pkl.docx',
        string $paragraphText = 'Laporan PKL versi uji',
        bool $includeMainDocument = true,
        bool $macroContentType = false,
        array $extraEntries = []
    ): UploadedFile {
        $tempPath = tempnam(sys_get_temp_dir(), 'sirapi_docx_');
        $this->assertIsString($tempPath);
        $this->tempFiles[] = $tempPath;

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));

        $mainType = $macroContentType
            ? 'application/vnd.ms-word.document.macroEnabled.main+xml'
            : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Types xmlns="urn:oasis:names:tc:opendocument:xmlns:content-types:1">'
            .'<Default ContentType="application/xml" Extension="xml"/>'
            .'<Override ContentType="'.$mainType.'" PartName="/word/document.xml"/>'
            .'</Types>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);

        if ($includeMainDocument) {
            $escapedText = htmlspecialchars($paragraphText, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $documentXml = '<?xml version="1.0" encoding="UTF-8"?>'
                .'<w:document><w:body><w:p><w:r><w:t>'.$escapedText.'</w:t></w:r></w:p></w:body></w:document>';
            $zip->addFromString('word/document.xml', $documentXml);
        }

        foreach ($extraEntries as $entryName => $entryContent) {
            $zip->addFromString($entryName, $entryContent);
        }

        $zip->close();

        return new UploadedFile(
            $tempPath,
            $filename,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );
    }

    private function makeRawFileUpload(string $filename, string $content, string $mime): UploadedFile
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'sirapi_raw_');
        $this->assertIsString($tempPath);
        file_put_contents($tempPath, $content);
        $this->tempFiles[] = $tempPath;

        return new UploadedFile($tempPath, $filename, $mime, null, true);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validSubmissionPayload(UploadedFile $document, array $overrides = []): array
    {
        return array_merge([
            'submission_key' => (string) Str::uuid(),
            'student_name' => 'Raka Pratama',
            'class_name' => 'XII TKJ 1',
            'nis' => '2425.10.001',
            'internship_place' => 'PT Nusantara Jaringan',
            'whatsapp' => '0812-3456-7890',
            'document' => $document,
            'privacy_consent' => '1',
        ], $overrides);
    }

    private function assertPrivateNoCacheHeaders($response): void
    {
        $response->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $cacheControl = strtolower((string) $response->headers->get('Cache-Control', ''));
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
    }

    private function extractTokenFromPortalUrl(string $portalUrl): string
    {
        $path = (string) parse_url($portalUrl, PHP_URL_PATH);
        $segments = array_values(array_filter(explode('/', $path)));

        return (string) end($segments);
    }

    public function test_student_can_submit_once_receive_one_time_private_link_and_prevent_double_submit(): void
    {
        $admin = $this->createAdmin();
        $activeJuknis = $this->createJuknisVersion($admin, '2026.1', JuknisVersionStatus::Active);

        // Pertahankan satu ID sesi lintas request agar pengujian double-submit meniru browser nyata.
        $this->withCookie((string) config('session.cookie'), Str::random(40));

        $formResponse = $this->get(route('submissions.create'));
        $formResponse->assertOk();
        $this->assertPrivateNoCacheHeaders($formResponse);

        $submissionKey = (string) Str::uuid();
        $docx = $this->makeDocxUpload('Laporan Raka V1.docx', 'Isi laporan awal Raka');

        $storeResponse = $this->post(
            route('submissions.store'),
            $this->validSubmissionPayload($docx, ['submission_key' => $submissionKey])
        );

        $storeResponse->assertRedirect(route('submissions.receipt'));

        $receiptData = session('submission_receipt');
        $this->assertIsArray($receiptData);
        $plainToken = $this->extractTokenFromPortalUrl((string) $receiptData['portal_url']);
        $this->assertSame(43, strlen($plainToken));

        $receiptResponse = $this->get(route('submissions.receipt'));
        $receiptResponse->assertOk()
            ->assertSee((string) $receiptData['reference_number'])
            ->assertSee($plainToken);
        $this->assertPrivateNoCacheHeaders($receiptResponse);

        // Akses kedua ke halaman struk harus dialihkan kembali karena tautan hanya ditampilkan satu kali.
        $this->get(route('submissions.receipt'))
            ->assertRedirect(route('submissions.create'));

        // Mengirim ulang submission_key yang sama tidak boleh membuat pengajuan ganda.
        $duplicateDocx = $this->makeDocxUpload('Laporan Raka Duplikat.docx', 'Isi duplikat');
        $this->post(
            route('submissions.store'),
            $this->validSubmissionPayload($duplicateDocx, ['submission_key' => $submissionKey])
        )->assertRedirect(route('submissions.create'));

        $this->assertSame(1, Submission::query()->count());
        $this->assertSame(1, ReportVersion::query()->count());
        $this->assertSame(1, AdminNotification::query()->count());

        $submission = Submission::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^PKL-\d{4}-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/', $submission->reference_number);
        $this->assertSame($activeJuknis->getKey(), $submission->juknis_version_id);
        $this->assertSame('081234567890', $submission->whatsapp);
        $this->assertSame(SubmissionStatus::Active, $submission->status);
        $this->assertSame(hash('sha256', $plainToken), $submission->access_token_hash);
        $this->assertArrayNotHasKey('access_token_hash', $submission->toArray());

        $version = ReportVersion::query()->firstOrFail();
        $this->assertSame(1, $version->version_number);
        $this->assertSame('private', $version->storage_disk);
        $this->assertSame(ReportProcessingStatus::Queued, $version->processing_status);
        $this->assertStringStartsWith('submissions/', $version->docx_path);
        $this->assertStringEndsWith('.docx', $version->docx_path);
        Storage::disk('private')->assertExists($version->docx_path);
        $this->assertSame(
            hash('sha256', (string) Storage::disk('private')->get($version->docx_path)),
            $version->sha256
        );

        $this->assertSame(1, InspectionRun::query()->count());
        $run = InspectionRun::query()->firstOrFail();
        $this->assertSame($version->getKey(), $run->report_version_id);
        $this->assertSame($activeJuknis->getKey(), $run->juknis_version_id);
        $this->assertSame(1, $run->run_number);
        $this->assertSame(InspectionRunStatus::Queued, $run->status);
        $this->assertSame(0, $run->attempt_count);
        Queue::assertPushed(ProcessReportInspectionJob::class, 1);
        Queue::assertPushed(
            ProcessReportInspectionJob::class,
            static fn (ProcessReportInspectionJob $job): bool => $job->inspectionRunId === $run->getKey()
                && $job->connection === (string) config('sirapi.queue.connection')
        );

        $notification = AdminNotification::query()->firstOrFail();
        $this->assertSame($admin->getKey(), $notification->user_id);
        $this->assertSame(AdminNotificationType::NewSubmission, $notification->notification_type);
        $this->assertNull($notification->read_at);

        // Log keamanan tidak boleh memuat token asli maupun identitas pribadi siswa.
        $serializedLogs = json_encode(
            array_map(static fn ($record): array => $record->context, $this->securityLogHandler()->getRecords())
        ) ?: '';
        $this->assertStringNotContainsString($plainToken, $serializedLogs);
        $this->assertStringNotContainsString('Raka Pratama', $serializedLogs);
        $this->assertStringNotContainsString('2425.10.001', $serializedLogs);
        $this->assertStringNotContainsString('081234567890', $serializedLogs);
    }

    public function test_submission_is_rejected_when_no_active_juknis_exists(): void
    {
        $admin = $this->createAdmin();
        $this->createJuknisVersion($admin, '2026.0', JuknisVersionStatus::Draft);

        $response = $this->from(route('submissions.create'))->post(
            route('submissions.store'),
            $this->validSubmissionPayload($this->makeDocxUpload())
        );

        $response->assertRedirect(route('submissions.create'))
            ->assertSessionHasErrors('document');

        $this->assertSame(0, Submission::query()->count());
        $this->assertSame(0, ReportVersion::query()->count());
        $this->assertSame([], Storage::disk('private')->allFiles('submissions'));
        $this->assertSame(0, InspectionRun::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_invalid_extensions_and_oversized_file_are_rejected(): void
    {
        $admin = $this->createAdmin();
        $this->createJuknisVersion($admin);

        $cases = [
            UploadedFile::fake()->create('laporan.pdf', 20, 'application/pdf'),
            UploadedFile::fake()->create('laporan.doc', 20, 'application/msword'),
            UploadedFile::fake()->create('terlalu-besar.docx', 20481, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ];

        foreach ($cases as $invalidFile) {
            $this->from(route('submissions.create'))
                ->post(route('submissions.store'), $this->validSubmissionPayload($invalidFile))
                ->assertRedirect(route('submissions.create'))
                ->assertSessionHasErrors('document');
        }

        $this->assertSame(0, Submission::query()->count());
        $this->assertSame(0, ReportVersion::query()->count());
        $this->assertSame([], Storage::disk('private')->allFiles('submissions'));
        $this->assertSame(0, InspectionRun::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_malicious_and_malformed_docx_archives_are_rejected_without_saving_records(): void
    {
        $admin = $this->createAdmin();
        $this->createJuknisVersion($admin);

        $cases = [
            $this->makeRawFileUpload('palsu.docx', 'ini hanya teks biasa bukan zip', 'text/plain'),
            $this->makeRawFileUpload('terenkripsi.docx', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1data", 'application/octet-stream'),
            $this->makeDocxUpload('tanpa-main.docx', 'x', includeMainDocument: false),
            $this->makeDocxUpload('makro.docx', 'x', extraEntries: ['word/vbaProject.bin' => 'macro']),
            $this->makeDocxUpload('makro-ct.docx', 'x', macroContentType: true),
            $this->makeDocxUpload('embed.docx', 'x', extraEntries: ['word/embeddings/obj.bin' => 'ole']),
            $this->makeDocxUpload('traversal.docx', 'x', extraEntries: ['../keluar.xml' => 'evil']),
        ];

        foreach ($cases as $maliciousFile) {
            $this->from(route('submissions.create'))
                ->post(route('submissions.store'), $this->validSubmissionPayload($maliciousFile))
                ->assertRedirect(route('submissions.create'))
                ->assertSessionHasErrors('document');
        }

        $this->assertSame(0, Submission::query()->count());
        $this->assertSame(0, ReportVersion::query()->count());
        $this->assertSame([], Storage::disk('private')->allFiles('submissions'));
        $this->assertSame(0, InspectionRun::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_private_portal_revisions_juknis_locking_immutability_and_downloads(): void
    {
        $admin = $this->createAdmin();
        $juknisV1 = $this->createJuknisVersion($admin, '2026.1', JuknisVersionStatus::Active);

        $v1File = $this->makeDocxUpload('laporan-v1.docx', 'Konten V1');
        $v1ExpectedBytes = (string) file_get_contents((string) $v1File->getRealPath());

        $this->post(route('submissions.store'), $this->validSubmissionPayload($v1File))
            ->assertRedirect(route('submissions.receipt'));

        $receipt = (array) session('submission_receipt');
        $token = $this->extractTokenFromPortalUrl((string) $receipt['portal_url']);
        $referenceNumber = (string) $receipt['reference_number'];

        // Nomor referensi saja atau token palsu tidak boleh membuka portal.
        $this->get(route('submissions.portal', ['token' => $referenceNumber]))->assertNotFound();

        $fakeToken = 'token-salah-tidak-terdaftar-sama-sekali';
        $this->get(route('submissions.portal', ['token' => $fakeToken]))->assertNotFound();
        $warningJson = json_encode(
            array_map(static fn ($record): array => $record->context, $this->securityLogHandler()->getRecords())
        ) ?: '';
        $this->assertStringNotContainsString($fakeToken, $warningJson);
        $this->assertStringContainsString(hash('sha256', $fakeToken), $warningJson);

        // Portal valid menampilkan nomor referensi, V1, dan header privasi.
        $portalResponse = $this->get(route('submissions.portal', ['token' => $token]));
        $portalResponse->assertOk()
            ->assertSee($referenceNumber)
            ->assertSee('V1');
        $this->assertPrivateNoCacheHeaders($portalResponse);

        // Upload V2 dengan submission_key lalu ulangi key yang sama untuk menguji idempotensi.
        $revKey = (string) Str::uuid();
        $this->post(route('submissions.revisions.store', ['token' => $token]), [
            'submission_key' => $revKey,
            'document' => $this->makeDocxUpload('laporan-v2.docx', 'Konten V2'),
        ])->assertRedirect(route('submissions.portal', ['token' => $token]));

        $this->post(route('submissions.revisions.store', ['token' => $token]), [
            'submission_key' => $revKey,
            'document' => $this->makeDocxUpload('laporan-v2-dup.docx', 'Duplikat V2'),
        ])->assertRedirect(route('submissions.portal', ['token' => $token]));

        $this->assertSame(2, ReportVersion::query()->count());

        // Ganti versi juknis aktif ke 2026.2; pengajuan lama wajib tetap memakai 2026.1.
        $juknisV1->update(['status' => JuknisVersionStatus::Archived]);
        $this->createJuknisVersion($admin, '2026.2', JuknisVersionStatus::Active);

        $v3File = $this->makeDocxUpload('laporan-v3.docx', 'Konten V3');
        $v3ExpectedBytes = (string) file_get_contents((string) $v3File->getRealPath());
        $this->post(route('submissions.revisions.store', ['token' => $token]), [
            'document' => $v3File,
        ])->assertRedirect(route('submissions.portal', ['token' => $token]));

        $submission = Submission::query()->firstOrFail();
        $this->assertSame($juknisV1->getKey(), $submission->juknis_version_id);

        $versions = $submission->reportVersions()->get()->keyBy('version_number');
        $this->assertCount(3, $versions);
        $this->assertSame(3, InspectionRun::query()->count());
        $this->assertSame(
            3,
            InspectionRun::query()->where('juknis_version_id', $juknisV1->getKey())->count()
        );
        Queue::assertPushed(ProcessReportInspectionJob::class, 3);
        $this->assertNotSame($versions[1]->docx_path, $versions[2]->docx_path);
        $this->assertNotSame($versions[2]->docx_path, $versions[3]->docx_path);

        // Unduhan siswa V1 dan V3 akurat dan aman; V99 mengembalikan 404.
        $dlV1 = $this->get(route('submissions.versions.download', ['token' => $token, 'versionNumber' => 1]));
        $dlV1->assertOk();
        $this->assertPrivateNoCacheHeaders($dlV1);
        $this->assertSame($v1ExpectedBytes, $dlV1->streamedContent());

        $dlV3 = $this->get(route('submissions.versions.download', ['token' => $token, 'versionNumber' => 3]));
        $dlV3->assertOk();
        $this->assertSame($v3ExpectedBytes, $dlV3->streamedContent());

        $this->get(route('submissions.versions.download', ['token' => $token, 'versionNumber' => 99]))
            ->assertNotFound();

        // Verifikasi penguncian metadata pada model.
        try {
            $submission->update(['reference_number' => 'PKL-2099-UBAH']);
            $this->fail('Perubahan reference_number seharusnya ditolak.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $versions[1]->update(['docx_path' => 'submissions/diubah.docx']);
            $this->fail('Perubahan docx_path versi lama seharusnya ditolak.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }
    }

    public function test_admin_workflow_filtering_xss_escaping_approve_reopen_and_scoped_download(): void
    {
        $admin = $this->createAdmin();
        $this->createJuknisVersion($admin, '2026.1', JuknisVersionStatus::Active);

        $xssPayload = '<script>alert(1)</script>';
        $this->post(route('submissions.store'), $this->validSubmissionPayload(
            $this->makeDocxUpload('a-v1.docx', 'Dokumen A'),
            [
                'student_name' => "Siti {$xssPayload}",
                'class_name' => 'XII OTKP 1',
                'nis' => '2425.10.101',
                'internship_place' => "Kantor {$xssPayload}",
            ]
        ))->assertRedirect(route('submissions.receipt'));
        $tokenA = $this->extractTokenFromPortalUrl((string) session('submission_receipt.portal_url'));

        $this->post(route('submissions.store'), $this->validSubmissionPayload(
            $this->makeDocxUpload('b-v1.docx', 'Dokumen B'),
            [
                'student_name' => 'Budi Santoso',
                'class_name' => 'XII TKJ 2',
                'nis' => '2425.10.202',
                'internship_place' => 'CV Sinar Teknologi',
            ]
        ))->assertRedirect(route('submissions.receipt'));

        $subA = Submission::query()->where('nis', '2425.10.101')->firstOrFail();
        $subB = Submission::query()->where('nis', '2425.10.202')->firstOrFail();
        $verA1 = $subA->reportVersions()->firstOrFail();
        $verB1 = $subB->reportVersions()->firstOrFail();

        // Guest ditolak di semua endpoint admin pengajuan.
        $this->get(route('admin.submissions.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.submissions.show', $subA))->assertRedirect(route('admin.login'));
        $this->post(route('admin.submissions.approve', $subA))->assertRedirect(route('admin.login'));
        $this->post(route('admin.submissions.reopen', $subA))->assertRedirect(route('admin.login'));
        $this->get(route('admin.submissions.versions.download', [$subA, $verA1]))->assertRedirect(route('admin.login'));

        // Filter & escaping XSS pada daftar admin.
        $indexResponse = $this->actingAs($admin)
            ->get(route('admin.submissions.index', ['q' => 'OTKP']));
        $indexResponse->assertOk()
            ->assertSee('XII OTKP 1')
            ->assertDontSee('Budi Santoso')
            ->assertDontSee($xssPayload, false)
            ->assertSee(e($xssPayload), false);

        // Membuka detail A menandai notifikasi A sebagai dibaca, tanpa menyentuh notifikasi B.
        $showResponse = $this->actingAs($admin)
            ->get(route('admin.submissions.show', $subA));
        $showResponse->assertOk()
            ->assertDontSee($xssPayload, false)
            ->assertSee(e($xssPayload), false);

        $this->assertSame(
            0,
            AdminNotification::query()->where('submission_id', $subA->getKey())->whereNull('read_at')->count()
        );
        $this->assertSame(
            1,
            AdminNotification::query()->where('submission_id', $subB->getKey())->whereNull('read_at')->count()
        );

        // Unduhan lintas pengajuan ditolak (scopeBindings).
        $this->actingAs($admin)
            ->get(route('admin.submissions.versions.download', [$subA, $verB1]))
            ->assertNotFound();

        // Unduhan admin untuk milik sendiri berhasil.
        $adminDownload = $this->actingAs($admin)
            ->get(route('admin.submissions.versions.download', [$subA, $verA1]));
        $adminDownload->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(
            Storage::disk('private')->get($verA1->docx_path),
            $adminDownload->streamedContent()
        );

        // Approve mengunci upload revisi siswa.
        $this->actingAs($admin)
            ->post(route('admin.submissions.approve', $subA))
            ->assertRedirect(route('admin.submissions.show', $subA))
            ->assertSessionHas('status');

        $subA->refresh();
        $this->assertSame(SubmissionStatus::Approved, $subA->status);
        $this->assertNotNull($subA->approved_at);
        $this->assertSame($admin->getKey(), $subA->approved_by);

        // Approve ulang ditolak dengan pesan error aman.
        $this->actingAs($admin)
            ->post(route('admin.submissions.approve', $subA))
            ->assertRedirect(route('admin.submissions.show', $subA))
            ->assertSessionHas('error');

        // Siswa tidak dapat mengunggah revisi saat status approved.
        $this->from(route('submissions.portal', ['token' => $tokenA]))
            ->post(route('submissions.revisions.store', ['token' => $tokenA]), [
                'document' => $this->makeDocxUpload('a-ditolak.docx', 'Tidak boleh masuk'),
            ])
            ->assertRedirect(route('submissions.portal', ['token' => $tokenA]))
            ->assertSessionHasErrors('document');
        $this->assertSame(1, $subA->reportVersions()->count());

        // Reopen membuka kembali upload revisi dengan versi juknis yang tetap sama.
        $lockedJuknisId = $subA->juknis_version_id;
        $this->actingAs($admin)
            ->post(route('admin.submissions.reopen', $subA))
            ->assertRedirect(route('admin.submissions.show', $subA))
            ->assertSessionHas('status');

        $subA->refresh();
        $this->assertSame(SubmissionStatus::Reopened, $subA->status);
        $this->assertNotNull($subA->reopened_at);

        $this->post(route('submissions.revisions.store', ['token' => $tokenA]), [
            'document' => $this->makeDocxUpload('a-v2.docx', 'Revisi setelah dibuka kembali'),
        ])->assertRedirect(route('submissions.portal', ['token' => $tokenA]));

        $subA->refresh();
        $this->assertSame(2, $subA->reportVersions()->count());
        $this->assertSame($lockedJuknisId, $subA->juknis_version_id);

        // Status deleting mencabut akses portal, revisi, dan unduhan siswa.
        $subA->update(['status' => SubmissionStatus::Deleting]);
        $this->get(route('submissions.portal', ['token' => $tokenA]))->assertNotFound();
        $this->post(route('submissions.revisions.store', ['token' => $tokenA]), [
            'document' => $this->makeDocxUpload('a-v3-blocked.docx', 'Diblokir'),
        ])->assertNotFound();
        $this->get(route('submissions.versions.download', ['token' => $tokenA, 'versionNumber' => 1]))->assertNotFound();
    }

    public function test_public_revision_endpoint_is_rate_limited(): void
    {
        $admin = $this->createAdmin();
        $this->createJuknisVersion($admin, '2026.1', JuknisVersionStatus::Active);

        $this->post(route('submissions.store'), $this->validSubmissionPayload(
            $this->makeDocxUpload('rate-v1.docx', 'Awal')
        ))->assertRedirect(route('submissions.receipt'));

        $token = $this->extractTokenFromPortalUrl((string) session('submission_receipt.portal_url'));

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $response = $this->post(route('submissions.revisions.store', ['token' => $token]), []);
            $this->assertNotSame(429, $response->getStatusCode());
        }

        $this->post(route('submissions.revisions.store', ['token' => $token]), [])
            ->assertStatus(429);
    }
}