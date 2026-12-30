<?php

namespace Tests\Feature;

use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleResultStatus;
use App\Enums\InspectionRuleSeverity;
use App\Enums\InspectionRunStatus;
use App\Enums\JuknisVersionStatus;
use App\Enums\ReportProcessingStatus;
use App\Enums\SubmissionStatus;
use App\Models\InspectionRule;
use App\Models\InspectionRuleResult;
use App\Models\InspectionRun;
use App\Models\JuknisVersion;
use App\Models\ReportVersion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Monolog\Handler\TestHandler;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class AdminJuknisManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        $this->configureSecurityTestLog();
        $this->admin = User::factory()->create([
            'name' => 'Pembimbing Uji',
            'email' => 'pembimbing@smkbim.test',
        ]);
    }

    private function configureSecurityTestLog(): void
    {
        config([
            'logging.channels.security' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
                'level' => 'info',
            ],
        ]);
    }

    private function securityLogMessages(): array
    {
        $handler = Log::channel('security')->getLogger()->getHandlers()[0] ?? null;
        $this->assertInstanceOf(TestHandler::class, $handler);

        return array_map(
            static fn ($record): string => $record->message,
            $handler->getRecords()
        );
    }

    private function makeValidPdfContent(string $label = 'Pedoman Uji'): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Title ({$label}) >>\nendobj\n%%EOF\n";
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function makeZipBytes(array $entries): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'sirapi_zip_');

        if ($tmpPath === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk fixture ZIP.');
        }

        try {
            $zip = new ZipArchive();
            $opened = $zip->open($tmpPath, ZipArchive::OVERWRITE);

            if ($opened !== true) {
                throw new RuntimeException('Gagal membuka ZipArchive untuk fixture uji.');
            }

            foreach ($entries as $name => $content) {
                $zip->addFromString($name, $content);
            }

            $zip->close();
            $bytes = file_get_contents($tmpPath);

            if ($bytes === false || $bytes === '') {
                throw new RuntimeException('Fixture ZIP gagal dibaca.');
            }

            return $bytes;
        } finally {
            @unlink($tmpPath);
        }
    }

    /**
     * @param  array<string, string>  $extraEntries
     */
    private function makeValidDocxUpload(string $filename = 'pedoman.docx', array $extraEntries = []): UploadedFile
    {
        $entries = array_merge([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>',
            'word/document.xml' => '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Pedoman PKL</w:t></w:r></w:p></w:body></w:document>',
        ], $extraEntries);

        return UploadedFile::fake()->createWithContent($filename, $this->makeZipBytes($entries));
    }

    private function createDraftVersion(string $versionNumber = '2026.1', string $title = 'Pedoman PKL 2026'): JuknisVersion
    {
        $pdfContent = $this->makeValidPdfContent($versionNumber);
        $upload = UploadedFile::fake()->createWithContent('pedoman.pdf', $pdfContent);

        $this->actingAs($this->admin)
            ->post(route('admin.juknis.store'), [
                'version_number' => $versionNumber,
                'title' => $title,
                'notes' => 'Catatan versi uji',
                'document' => $upload,
            ])
            ->assertRedirect();

        return JuknisVersion::query()->where('version_number', $versionNumber)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRuleForVersion(JuknisVersion $version, array $overrides = []): InspectionRule
    {
        $payload = array_merge([
            'rule_code' => 'FMT-FONT-01',
            'title' => 'Jenis font naskah utama',
            'category' => InspectionRuleCategory::Format->value,
            'check_method' => InspectionRuleCheckMethod::DocxProperty->value,
            'target_section' => 'Isi Naskah',
            'rule_definition' => 'Gunakan Times New Roman 12pt untuk paragraf isi.',
            'parameters_json' => '{"property":"font_name","expected":"Times New Roman"}',
            'failure_message' => 'Font tidak sesuai ketentuan.',
            'suggestion_template' => 'Ubah font paragraf menjadi Times New Roman.',
            'severity' => InspectionRuleSeverity::High->value,
            'is_enabled' => '1',
            'sort_order' => 10,
        ], $overrides);

        $this->actingAs($this->admin)
            ->post(route('admin.juknis.rules.store', $version), $payload)
            ->assertRedirect(route('admin.juknis.show', $version));

        return InspectionRule::query()
            ->where('juknis_version_id', $version->getKey())
            ->where('rule_code', strtoupper((string) $payload['rule_code']))
            ->firstOrFail();
    }

    public function test_guest_cannot_access_juknis_or_rule_routes(): void
    {
        $version = $this->createDraftVersion('2026.0');
        $rule = $this->createRuleForVersion($version);
        $this->post(route('admin.logout'));

        $this->get(route('admin.juknis.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.juknis.create'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.juknis.store'), [])->assertRedirect(route('admin.login'));
        $this->get(route('admin.juknis.show', $version))->assertRedirect(route('admin.login'));
        $this->get(route('admin.juknis.edit', $version))->assertRedirect(route('admin.login'));
        $this->put(route('admin.juknis.update', $version), [])->assertRedirect(route('admin.login'));
        $this->delete(route('admin.juknis.destroy', $version))->assertRedirect(route('admin.login'));
        $this->get(route('admin.juknis.document', $version))->assertRedirect(route('admin.login'));
        $this->post(route('admin.juknis.activate', $version))->assertRedirect(route('admin.login'));
        $this->post(route('admin.juknis.duplicate', $version), [])->assertRedirect(route('admin.login'));
        $this->get(route('admin.juknis.rules.create', $version))->assertRedirect(route('admin.login'));
        $this->post(route('admin.juknis.rules.store', $version), [])->assertRedirect(route('admin.login'));
        $this->get(route('admin.juknis.rules.edit', [$version, $rule]))->assertRedirect(route('admin.login'));
        $this->put(route('admin.juknis.rules.update', [$version, $rule]), [])->assertRedirect(route('admin.login'));
        $this->delete(route('admin.juknis.rules.destroy', [$version, $rule]))->assertRedirect(route('admin.login'));

        $this->getJson(route('admin.juknis.index'))->assertUnauthorized();
    }

    public function test_admin_can_upload_pdf_and_docx_drafts_to_private_storage_and_download_safely(): void
    {
        $pdfContent = $this->makeValidPdfContent('Pedoman 2026');
        $pdfUpload = UploadedFile::fake()->createWithContent('../../Pedoman Laporan PKL:2026?.pdf', $pdfContent);

        $response = $this->actingAs($this->admin)->post(route('admin.juknis.store'), [
            'version_number' => '2026.1',
            'title' => 'Pedoman PKL 2026 PDF',
            'notes' => 'Catatan awal PDF',
            'document' => $pdfUpload,
        ]);

        $pdfVersion = JuknisVersion::query()->where('version_number', '2026.1')->firstOrFail();
        $response->assertRedirect(route('admin.juknis.show', $pdfVersion));

        $this->assertSame(JuknisVersionStatus::Draft, $pdfVersion->status);
        $this->assertSame('application/pdf', $pdfVersion->mime_type);
        $this->assertSame('private', $pdfVersion->storage_disk);
        $this->assertSame(hash('sha256', $pdfContent), $pdfVersion->sha256);
        $this->assertSame('Pedoman Laporan PKL_2026.pdf', $pdfVersion->source_filename);
        $this->assertStringStartsWith('juknis/', $pdfVersion->document_path);
        $this->assertStringEndsWith('.pdf', $pdfVersion->document_path);
        $this->assertStringNotContainsString('Pedoman', $pdfVersion->document_path);
        Storage::disk('private')->assertExists($pdfVersion->document_path);

        $docxUpload = $this->makeValidDocxUpload('pedoman-sekolah.docx');
        $this->actingAs($this->admin)->post(route('admin.juknis.store'), [
            'version_number' => '2026.2',
            'title' => 'Pedoman PKL 2026 DOCX',
            'document' => $docxUpload,
        ])->assertRedirect();

        $docxVersion = JuknisVersion::query()->where('version_number', '2026.2')->firstOrFail();
        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            $docxVersion->mime_type
        );
        Storage::disk('private')->assertExists($docxVersion->document_path);

        $download = $this->actingAs($this->admin)->get(route('admin.juknis.document', $pdfVersion));
        $download->assertOk();
        $this->assertSame('application/pdf', $download->headers->get('Content-Type'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        $cacheControl = strtolower((string) $download->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString(
            'attachment',
            strtolower((string) $download->headers->get('Content-Disposition'))
        );
        $this->assertStringContainsString(
            'Pedoman Laporan PKL_2026.pdf',
            (string) $download->headers->get('Content-Disposition')
        );

        $this->assertContains('Versi juknis draft dibuat.', $this->securityLogMessages());
        $this->assertContains('Dokumen pedoman juknis diunduh admin.', $this->securityLogMessages());
    }

    public function test_invalid_and_malicious_documents_are_rejected_without_saving_records(): void
    {
        // 1. Ekstensi terlarang (.docm)
        $docm = UploadedFile::fake()->createWithContent('pedoman.docm', $this->makeValidPdfContent());
        $this->actingAs($this->admin)
            ->from(route('admin.juknis.create'))
            ->post(route('admin.juknis.store'), [
                'version_number' => 'BAD-EXT',
                'title' => 'Dokumen Macro',
                'document' => $docm,
            ])
            ->assertRedirect(route('admin.juknis.create'))
            ->assertSessionHasErrors('document');

        // 2. Ukuran melebihi 20 MB
        $oversized = UploadedFile::fake()->create('besar.pdf', 20481, 'application/pdf');
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.store'), [
                'version_number' => 'BAD-SIZE',
                'title' => 'Dokumen Terlalu Besar',
                'document' => $oversized,
            ])
            ->assertSessionHasErrors('document');

        // 3. MIME / signature PDF palsu
        $fakePdf = UploadedFile::fake()->createWithContent('palsu.pdf', 'ini bukan file pdf asli');
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.store'), [
                'version_number' => 'BAD-PDF',
                'title' => 'PDF Palsu',
                'document' => $fakePdf,
            ])
            ->assertSessionHasErrors('document');

        // 4. Arsip ZIP tanpa struktur OOXML inti
        $plainZip = UploadedFile::fake()->createWithContent(
            'kosong.docx',
            $this->makeZipBytes(['hello.txt' => 'bukan docx'])
        );
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.store'), [
                'version_number' => 'BAD-OOXML',
                'title' => 'DOCX Tidak Lengkap',
                'document' => $plainZip,
            ])
            ->assertSessionHasErrors('document');

        // 5. Path traversal di dalam arsip DOCX
        $traversalDocx = $this->makeValidDocxUpload('traversal.docx', [
            '../evil.xml' => '<evil/>',
        ]);
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.store'), [
                'version_number' => 'BAD-TRAV',
                'title' => 'DOCX Traversal',
                'document' => $traversalDocx,
            ])
            ->assertSessionHasErrors('document');

        // 6. DOCX bermacro (VBA)
        $macroDocx = $this->makeValidDocxUpload('macro.docx', [
            'word/vbaProject.bin' => 'macro-binary',
        ]);
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.store'), [
                'version_number' => 'BAD-VBA',
                'title' => 'DOCX Macro',
                'document' => $macroDocx,
            ])
            ->assertSessionHasErrors('document');

        // 7. DOCX dengan embedded OLE object
        $oleDocx = $this->makeValidDocxUpload('ole.docx', [
            'word/embeddings/oleObject1.bin' => 'embedded-binary',
        ]);
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.store'), [
                'version_number' => 'BAD-OLE',
                'title' => 'DOCX OLE',
                'document' => $oleDocx,
            ])
            ->assertSessionHasErrors('document');

        // 8. Rasio kompresi abnormal (simulasi ZIP bomb terkendali)
        $zipBombDocx = $this->makeValidDocxUpload('bomb.docx', [
            'word/document.xml' => '<w:document>'.str_repeat('A', 200000).'</w:document>',
        ]);
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.store'), [
                'version_number' => 'BAD-BOMB',
                'title' => 'DOCX Bomb',
                'document' => $zipBombDocx,
            ])
            ->assertSessionHasErrors('document');

        $this->assertSame(0, JuknisVersion::query()->count());
        $this->assertSame([], Storage::disk('private')->allFiles('juknis'));
    }

    public function test_draft_version_can_be_updated_and_replaced_document_cleans_old_file(): void
    {
        $version = $this->createDraftVersion('2026.1', 'Judul Awal');
        $oldPath = $version->document_path;
        $oldSha = $version->sha256;

        // Pastikan halaman edit & index merender bersih
        $this->actingAs($this->admin)->get(route('admin.juknis.index'))->assertOk()->assertSee('2026.1');
        $this->actingAs($this->admin)->get(route('admin.juknis.edit', $version))->assertOk()->assertSee('Judul Awal');

        // Upload pengganti tidak valid tidak mengubah file maupun metadata lama
        $this->actingAs($this->admin)
            ->put(route('admin.juknis.update', $version), [
                'version_number' => '2026.1-b',
                'title' => 'Gagal Ganti',
                'document' => UploadedFile::fake()->createWithContent('palsu.pdf', 'rusak'),
            ])
            ->assertSessionHasErrors('document');

        $version->refresh();
        $this->assertSame($oldPath, $version->document_path);
        $this->assertSame('Judul Awal', $version->title);
        Storage::disk('private')->assertExists($oldPath);

        // Ganti dengan DOCX valid
        $replacement = $this->makeValidDocxUpload('pedoman-revisi.docx');
        $this->actingAs($this->admin)
            ->put(route('admin.juknis.update', $version), [
                'version_number' => '2026.1-rev',
                'title' => 'Judul Revisi',
                'notes' => 'Dokumen diganti ke DOCX',
                'document' => $replacement,
            ])
            ->assertRedirect(route('admin.juknis.show', $version));

        $version->refresh();
        $this->assertSame('2026.1-rev', $version->version_number);
        $this->assertSame('Judul Revisi', $version->title);
        $this->assertNotSame($oldPath, $version->document_path);
        $this->assertNotSame($oldSha, $version->sha256);
        Storage::disk('private')->assertMissing($oldPath);
        Storage::disk('private')->assertExists($version->document_path);
    }

    public function test_rules_crud_json_validation_scoping_xss_escaping_and_canonical_hash(): void
    {
        $v1 = $this->createDraftVersion('2026.1');
        $v2 = $this->createDraftVersion('2026.2');

        $this->actingAs($this->admin)->get(route('admin.juknis.rules.create', $v1))->assertOk();

        // JSON tidak valid dan JSON skalar ditolak
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.rules.store', $v1), [
                'rule_code' => 'FMT-01',
                'title' => 'Aturan JSON Salah',
                'category' => 'format',
                'check_method' => 'docx_property',
                'rule_definition' => 'Definisi aturan.',
                'parameters_json' => '{rusak',
                'severity' => 'medium',
            ])
            ->assertSessionHasErrors('parameters_json');

        $this->actingAs($this->admin)
            ->post(route('admin.juknis.rules.store', $v1), [
                'rule_code' => 'FMT-01',
                'title' => 'Aturan JSON Skalar',
                'category' => 'format',
                'check_method' => 'docx_property',
                'rule_definition' => 'Definisi aturan.',
                'parameters_json' => '"hanya teks"',
                'severity' => 'medium',
            ])
            ->assertSessionHasErrors('parameters_json');

        $ruleV1 = $this->createRuleForVersion($v1, [
            'rule_code' => 'fmt-01',
            'title' => 'Aturan <script>alert(1)</script>',
            'parameters_json' => '{"b":2,"a":1}',
            'is_enabled' => '1',
        ]);
        $this->assertSame('FMT-01', $ruleV1->rule_code);

        // Kode aturan duplikat pada versi yang sama ditolak, di versi berbeda diizinkan
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.rules.store', $v1), [
                'rule_code' => 'FMT-01',
                'title' => 'Duplikat',
                'category' => 'format',
                'check_method' => 'docx_property',
                'rule_definition' => 'Duplikat pada v1.',
                'severity' => 'medium',
                'is_enabled' => '1',
            ])
            ->assertSessionHasErrors('rule_code');

        $ruleV2 = $this->createRuleForVersion($v2, ['rule_code' => 'FMT-01']);

        // Cross-version scope binding harus mengembalikan 404
        $this->actingAs($this->admin)->get(route('admin.juknis.rules.edit', [$v1, $ruleV2]))->assertNotFound();
        $this->actingAs($this->admin)->put(route('admin.juknis.rules.update', [$v1, $ruleV2]), [])->assertNotFound();
        $this->actingAs($this->admin)->delete(route('admin.juknis.rules.destroy', [$v1, $ruleV2]))->assertNotFound();
        $this->assertDatabaseHas('inspection_rules', ['id' => $ruleV2->getKey()]);

        // Tampilan detail melakukan escaping terhadap payload XSS dan filter kategori berfungsi
        $this->actingAs($this->admin)
            ->get(route('admin.juknis.show', ['juknisVersion' => $v1, 'category' => 'format', 'enabled' => '1']))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);

        // Hash snapshot aturan kanonis (tidak sensitif urutan key objek JSON, mengabaikan aturan nonaktif)
        $hashInitial = $v1->computeRuleSetHash();

        $this->actingAs($this->admin)
            ->put(route('admin.juknis.rules.update', [$v1, $ruleV1]), [
                'rule_code' => 'FMT-01',
                'title' => 'Aturan <script>alert(1)</script>',
                'category' => 'format',
                'check_method' => 'docx_property',
                'target_section' => 'Isi Naskah',
                'rule_definition' => 'Gunakan Times New Roman 12pt untuk paragraf isi.',
                'parameters_json' => '{"a":1,"b":2}',
                'failure_message' => 'Font tidak sesuai ketentuan.',
                'suggestion_template' => 'Ubah font paragraf menjadi Times New Roman.',
                'severity' => 'high',
                'is_enabled' => '1',
                'sort_order' => 10,
            ])
            ->assertRedirect(route('admin.juknis.show', $v1));

        $this->assertSame($hashInitial, $v1->fresh()->computeRuleSetHash());

        $disabledRule = $this->createRuleForVersion($v1, [
            'rule_code' => 'STR-01',
            'category' => 'structure',
            'is_enabled' => '0',
        ]);
        $this->assertSame($hashInitial, $v1->fresh()->computeRuleSetHash());

        $this->actingAs($this->admin)
            ->put(route('admin.juknis.rules.update', [$v1, $disabledRule]), [
                'rule_code' => 'STR-01',
                'title' => 'Jenis font naskah utama',
                'category' => 'structure',
                'check_method' => 'docx_property',
                'target_section' => 'Isi Naskah',
                'rule_definition' => 'Gunakan Times New Roman 12pt untuk paragraf isi.',
                'parameters_json' => '{"property":"font_name","expected":"Times New Roman"}',
                'failure_message' => 'Font tidak sesuai ketentuan.',
                'suggestion_template' => 'Ubah font paragraf menjadi Times New Roman.',
                'severity' => 'high',
                'is_enabled' => '1',
                'sort_order' => 10,
            ])
            ->assertRedirect(route('admin.juknis.show', $v1));

        $this->assertNotSame($hashInitial, $v1->fresh()->computeRuleSetHash());

        // Aturan pada versi draft dapat dihapus
        $this->actingAs($this->admin)
            ->delete(route('admin.juknis.rules.destroy', [$v1, $disabledRule]))
            ->assertRedirect(route('admin.juknis.show', $v1));
        $this->assertDatabaseMissing('inspection_rules', ['id' => $disabledRule->getKey()]);
    }

    public function test_atomic_activation_locking_and_duplication_workflow(): void
    {
        $v1 = $this->createDraftVersion('2026.1', 'Pedoman v1');
        $v2 = $this->createDraftVersion('2026.2', 'Pedoman v2');

        // Aktivasi tanpa aturan aktif ditolak
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.activate', $v1))
            ->assertRedirect(route('admin.juknis.show', $v1))
            ->assertSessionHas('error');
        $this->assertSame(JuknisVersionStatus::Draft, $v1->fresh()->status);

        // Tambah aturan aktif pada v1 lalu aktifkan
        $ruleV1 = $this->createRuleForVersion($v1, ['rule_code' => 'FMT-01', 'is_enabled' => '1']);
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.activate', $v1))
            ->assertRedirect(route('admin.juknis.show', $v1))
            ->assertSessionHas('status');

        $v1->refresh();
        $this->assertSame(JuknisVersionStatus::Active, $v1->status);
        $this->assertNotNull($v1->published_at);

        // Versi aktif terkunci untuk edit/hapus/modifikasi aturan
        $this->actingAs($this->admin)
            ->get(route('admin.juknis.edit', $v1))
            ->assertRedirect(route('admin.juknis.show', $v1))
            ->assertSessionHas('error');
        $this->actingAs($this->admin)
            ->put(route('admin.juknis.update', $v1), [
                'version_number' => '2026.1',
                'title' => 'Coba Ubah Aktif',
            ])
            ->assertRedirect(route('admin.juknis.show', $v1))
            ->assertSessionHas('error');
        $this->actingAs($this->admin)
            ->delete(route('admin.juknis.destroy', $v1))
            ->assertRedirect(route('admin.juknis.show', $v1))
            ->assertSessionHas('error');
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.rules.store', $v1), [
                'rule_code' => 'NEW-01',
                'title' => 'Aturan Ilegal',
                'category' => 'format',
                'check_method' => 'manual',
                'rule_definition' => 'Tidak boleh tersimpan.',
                'severity' => 'low',
                'is_enabled' => '1',
            ])
            ->assertRedirect(route('admin.juknis.show', $v1))
            ->assertSessionHas('error');

        $this->assertSame('Pedoman v1', $v1->fresh()->title);
        $this->assertSame(1, $v1->rules()->count());

        // Proteksi level model Eloquent menolak mutasi langsung maupun pemindahan aturan
        try {
            $v1->update(['title' => 'Mutasi Langsung']);
            $this->fail('Model seharusnya menolak perubahan versi aktif.');
        } catch (LogicException) {
            $this->assertSame('Pedoman v1', $v1->fresh()->title);
        }

        try {
            $ruleV1->update(['juknis_version_id' => $v2->getKey()]);
            $this->fail('Model seharusnya menolak pemindahan aturan antar versi.');
        } catch (LogicException) {
            $this->assertSame($v1->getKey(), $ruleV1->fresh()->juknis_version_id);
        }

        // Tambah aturan aktif pada v2 lalu aktifkan: v1 otomatis diarsipkan
        $this->createRuleForVersion($v2, ['rule_code' => 'FMT-02', 'is_enabled' => '1']);
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.activate', $v2))
            ->assertRedirect(route('admin.juknis.show', $v2));

        $this->assertSame(JuknisVersionStatus::Archived, $v1->fresh()->status);
        $this->assertSame(JuknisVersionStatus::Active, $v2->fresh()->status);
        $this->assertSame(1, JuknisVersion::query()->active()->count());

        // Salin versi yang sudah diarsipkan ke draft baru beserta file & aturan terpisah
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.duplicate', $v1), [
                'version_number' => '2026.3-draft',
                'title' => 'Salinan dari v1',
                'notes' => 'Revisi aturan dari arsip',
            ])
            ->assertRedirect();

        $clone = JuknisVersion::query()->where('version_number', '2026.3-draft')->firstOrFail();
        $this->assertSame(JuknisVersionStatus::Draft, $clone->status);
        $this->assertNotSame($v1->document_path, $clone->document_path);
        $this->assertSame($v1->sha256, $clone->sha256);
        Storage::disk('private')->assertExists($clone->document_path);
        $this->assertSame(1, $clone->rules()->count());
        $this->assertSame('FMT-01', $clone->rules()->firstOrFail()->rule_code);

        $this->assertContains('Versi juknis diaktifkan.', $this->securityLogMessages());
        $this->assertContains('Versi juknis disalin menjadi draft baru.', $this->securityLogMessages());
    }

    public function test_draft_version_used_by_submissions_is_locked_and_unused_draft_can_be_deleted(): void
    {
        $lockedDraft = $this->createDraftVersion('2026.9', 'Draft Dipakai Pengajuan');
        $unusedDraft = $this->createDraftVersion('2026.10', 'Draft Tidak Dipakai');
        $this->createRuleForVersion($unusedDraft, ['rule_code' => 'TMP-01']);
        $unusedPath = $unusedDraft->document_path;

        Submission::query()->create([
            'reference_number' => 'PKL-2026-LOCK01',
            'access_token_hash' => Submission::hashAccessToken('token-uji-penguncian-draft'),
            'juknis_version_id' => $lockedDraft->getKey(),
            'student_name' => 'Siswa Uji Penguncian',
            'class_name' => 'XII TKJ 1',
            'nis' => '123456',
            'internship_place' => 'PT Uji Nusantara',
            'whatsapp' => '081234567890',
            'status' => SubmissionStatus::Active,
        ]);

        $this->assertTrue($lockedDraft->isUsedBySubmissions());
        $this->assertFalse($lockedDraft->isEditable());
        $this->assertFalse($lockedDraft->isDeletable());

        $this->actingAs($this->admin)
            ->put(route('admin.juknis.update', $lockedDraft), [
                'version_number' => '2026.9',
                'title' => 'Coba Ubah',
            ])
            ->assertRedirect(route('admin.juknis.show', $lockedDraft))
            ->assertSessionHas('error');

        $this->actingAs($this->admin)
            ->delete(route('admin.juknis.destroy', $lockedDraft))
            ->assertRedirect(route('admin.juknis.show', $lockedDraft))
            ->assertSessionHas('error');

        $this->actingAs($this->admin)
            ->post(route('admin.juknis.rules.store', $lockedDraft), [
                'rule_code' => 'LOCK-01',
                'title' => 'Tidak Boleh Masuk',
                'category' => 'manual_review',
                'check_method' => 'manual',
                'rule_definition' => 'Harus tertolak karena dipakai pengajuan.',
                'severity' => 'info',
                'is_enabled' => '1',
            ])
            ->assertRedirect(route('admin.juknis.show', $lockedDraft))
            ->assertSessionHas('error');

        $this->assertSame('Draft Dipakai Pengajuan', $lockedDraft->fresh()->title);
        $this->assertSame(0, $lockedDraft->rules()->count());
        Storage::disk('private')->assertExists($lockedDraft->document_path);

        // Draft yang tidak dipakai bisa dihapus beserta seluruh aturan dan file fisiknya
        $this->actingAs($this->admin)
            ->delete(route('admin.juknis.destroy', $unusedDraft))
            ->assertRedirect(route('admin.juknis.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('juknis_versions', ['id' => $unusedDraft->getKey()]);
        $this->assertSame(0, InspectionRule::query()->where('juknis_version_id', $unusedDraft->getKey())->count());
        Storage::disk('private')->assertMissing($unusedPath);
        $this->assertContains('Versi juknis draft dihapus.', $this->securityLogMessages());
    }

    public function test_active_version_unlock_edit_history_protection_and_relock_workflow(): void
    {
        $editableDraft = $this->createDraftVersion('2026.11-draft', 'Draft Masih Bisa Diedit');
        $version = $this->createDraftVersion('2026.12', 'Pedoman PKL 2026 (OTKP & TKJ)');

        $historyRule = InspectionRule::query()->create([
            'juknis_version_id' => $version->getKey(),
            'rule_code' => 'FMT-002',
            'title' => 'Jenis Font Lama',
            'category' => InspectionRuleCategory::Format,
            'check_method' => InspectionRuleCheckMethod::DocxProperty,
            'target_section' => 'SELURUH-DOKUMEN',
            'rule_definition' => 'Definisi uji sebelum koreksi font.',
            'parameters' => ['property' => 'font_name', 'expected' => 'Arial', 'literal_match' => true],
            'failure_message' => 'Font lama tidak sesuai.',
            'suggestion_template' => 'Perbaiki font.',
            'severity' => InspectionRuleSeverity::High,
            'is_enabled' => true,
            'sort_order' => 2,
        ]);
        $unusedRule = $this->createRuleForVersion($version, ['rule_code' => 'TMP-02']);

        // 1. Tamu (guest) tidak boleh membuka atau mengunci kembali versi juknis
        // Bersihkan guard & sesi bila helper pembuatan fixture sebelumnya memanggil actingAs().
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->assertGuest();

        $this->post(route('admin.juknis.unlock', $version), [
            'unlock_reason' => 'Percobaan tanpa login.',
        ])->assertRedirect(route('admin.login'));
        $this->post(route('admin.juknis.lock', $version))
            ->assertRedirect(route('admin.login'));

        // 2. Aktifkan versi sehingga terkunci sebagai acuan
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.activate', $version))
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHas('status');

        $version->refresh();
        $this->assertTrue($version->isActive());
        $this->assertFalse($version->isUnlocked());
        $this->assertFalse($version->isEditable());
        $this->assertTrue($version->canBeUnlocked());

        // 3. Pastikan subtitle hanya di-escape satu kali (bukan OTKP &amp;amp; TKJ)
        $this->actingAs($this->admin)
            ->get(route('admin.juknis.show', $version))
            ->assertOk()
            ->assertSee('OTKP &amp; TKJ', false)
            ->assertDontSee('OTKP &amp;amp; TKJ', false)
            ->assertSee('Buka Kunci');

        // 4. Validasi unlock_reason dan guard status
        $this->actingAs($this->admin)
            ->from(route('admin.juknis.show', $version))
            ->post(route('admin.juknis.unlock', $version), ['unlock_reason' => '   '])
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHasErrors('unlock_reason');

        $this->actingAs($this->admin)
            ->from(route('admin.juknis.show', $version))
            ->post(route('admin.juknis.unlock', $version), ['unlock_reason' => 'abcd'])
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHasErrors('unlock_reason');

        $this->actingAs($this->admin)
            ->from(route('admin.juknis.show', $version))
            ->post(route('admin.juknis.unlock', $version), ['unlock_reason' => str_repeat('a', 501)])
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHasErrors('unlock_reason');

        $this->actingAs($this->admin)
            ->post(route('admin.juknis.unlock', $editableDraft), [
                'unlock_reason' => 'Tidak diperlukan karena masih draft.',
            ])
            ->assertRedirect(route('admin.juknis.show', $editableDraft))
            ->assertSessionHas('error');
        $this->assertNull($editableDraft->fresh()->unlocked_at);

        $this->actingAs($this->admin)
            ->post(route('admin.juknis.lock', $version))
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHas('error');

        // 5. Buat riwayat pemeriksaan untuk FMT-002
        $submission = Submission::query()->create([
            'reference_number' => 'PKL-2026-UNLK01',
            'access_token_hash' => Submission::hashAccessToken('token-uji-unlock-riwayat'),
            'juknis_version_id' => $version->getKey(),
            'student_name' => 'Siswa Uji Unlock',
            'class_name' => 'XII TKJ 1',
            'nis' => '654321',
            'internship_place' => 'PT Uji Unlock',
            'whatsapp' => '081234567891',
            'status' => SubmissionStatus::Active,
        ]);
        $reportVersion = ReportVersion::query()->create([
            'submission_id' => $submission->getKey(),
            'version_number' => 1,
            'source_filename' => 'laporan-v1.docx',
            'storage_disk' => 'private',
            'docx_path' => 'submissions/uji-unlock-v1.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'file_size_bytes' => 1024,
            'sha256' => hash('sha256', 'uji-unlock-v1'),
            'processing_status' => ReportProcessingStatus::Completed,
            'uploaded_at' => now(),
        ]);
        $run = InspectionRun::query()->create([
            'report_version_id' => $reportVersion->getKey(),
            'juknis_version_id' => $version->getKey(),
            'run_number' => 1,
            'status' => InspectionRunStatus::Completed,
            'attempt_count' => 1,
            'max_attempts' => 3,
            'engine_version' => 'test-engine-v1',
            'rule_set_hash' => $version->computeRuleSetHash(),
            'started_at' => now(),
            'finished_at' => now(),
        ]);
        $ruleResult = InspectionRuleResult::query()->create([
            'inspection_run_id' => $run->getKey(),
            'inspection_rule_id' => $historyRule->getKey(),
            'result_status' => InspectionRuleResultStatus::Finding,
            'result_summary' => 'Hasil lama sebelum koreksi.',
            'result_data' => ['expected_font' => 'Arial'],
            'evaluated_at' => now(),
        ]);

        // 6. Buka kunci sementara (uji trim & XSS escaping alasan)
        $rawReason = '  Koreksi FMT-002 menjadi Times New Roman <script>alert(1)</script>  ';
        $expectedReason = 'Koreksi FMT-002 menjadi Times New Roman <script>alert(1)</script>';

        $this->actingAs($this->admin)
            ->post(route('admin.juknis.unlock', $version), ['unlock_reason' => $rawReason])
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHas('status');

        $version->refresh();
        $this->assertTrue($version->isUnlocked());
        $this->assertTrue($version->isEditable());
        $this->assertFalse($version->isDeletable());
        $this->assertNotNull($version->unlocked_at);
        $this->assertSame($this->admin->getKey(), $version->unlocked_by);
        $this->assertSame($expectedReason, $version->unlock_reason);
        $this->assertContains('Kunci versi juknis dibuka sementara.', $this->securityLogMessages());

        $this->actingAs($this->admin)
            ->get(route('admin.juknis.show', $version))
            ->assertOk()
            ->assertSee('Kunci Dibuka Sementara')
            ->assertSee('Kunci Kembali')
            ->assertSee('Ada riwayat')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);

        // 7. Versi aktif tidak boleh dihapus walau sedang dibuka kuncinya
        $this->actingAs($this->admin)
            ->delete(route('admin.juknis.destroy', $version))
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('juknis_versions', ['id' => $version->getKey()]);

        // 8. Guard model melarang mengubah isi bersamaan dengan mengunci kembali
        try {
            $version->title = 'Perubahan Bersamaan Ilegal';
            $version->unlocked_at = null;
            $version->unlocked_by = null;
            $version->unlock_reason = null;
            $version->save();
            $this->fail('Seharusnya melempar LogicException saat mengubah isi sekaligus mengunci kembali.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
        $version->refresh();

        // 9. Saat kunci terbuka, aturan berriwayat tetap bisa diedit tanpa merusak hasil lama
        $updatedPayload = [
            'rule_code' => 'FMT-002',
            'title' => 'Jenis Font Times New Roman',
            'category' => 'format',
            'check_method' => 'docx_property',
            'target_section' => 'SELURUH-DOKUMEN',
            'rule_definition' => 'Seluruh teks laporan menggunakan jenis font Times New Roman secara konsisten.',
            'parameters_json' => json_encode(['property' => 'font_name', 'expected' => 'Times New Roman', 'literal_match' => true]),
            'failure_message' => 'Jenis font belum sesuai Times New Roman.',
            'suggestion_template' => 'Ubah font menjadi Times New Roman.',
            'severity' => 'high',
            'is_enabled' => '1',
            'sort_order' => 2,
        ];

        $this->actingAs($this->admin)
            ->put(route('admin.juknis.rules.update', [$version, $historyRule]), $updatedPayload)
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHas('status');

        $historyRule->refresh();
        $this->assertSame('Jenis Font Times New Roman', $historyRule->title);
        $this->assertSame('Times New Roman', $historyRule->parameters['expected'] ?? null);
        $this->assertSame('Hasil lama sebelum koreksi.', $ruleResult->fresh()->result_summary);

        // 10. Aturan berriwayat tidak bisa dihapus (HTTP maupun model), aturan tanpa riwayat tetap bisa
        $this->assertTrue($historyRule->isUsedInHistory());
        $this->actingAs($this->admin)
            ->delete(route('admin.juknis.rules.destroy', [$version, $historyRule]))
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('inspection_rules', ['id' => $historyRule->getKey()]);

        try {
            $historyRule->delete();
            $this->fail('Seharusnya melempar LogicException saat menghapus aturan berriwayat.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->actingAs($this->admin)
            ->delete(route('admin.juknis.rules.destroy', [$version, $unusedRule]))
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHas('status');
        $this->assertDatabaseMissing('inspection_rules', ['id' => $unusedRule->getKey()]);

        // 11. Kunci kembali dan pastikan pengeditan kembali ditolak
        $this->actingAs($this->admin)
            ->post(route('admin.juknis.lock', $version))
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHas('status');

        $version->refresh();
        $this->assertFalse($version->isUnlocked());
        $this->assertFalse($version->isEditable());
        $this->assertNull($version->unlocked_at);
        $this->assertNull($version->unlocked_by);
        $this->assertNull($version->unlock_reason);
        $this->assertContains('Versi juknis dikunci kembali.', $this->securityLogMessages());

        $this->actingAs($this->admin)
            ->put(route('admin.juknis.rules.update', [$version, $historyRule]), array_merge($updatedPayload, [
                'title' => 'Tidak Boleh Berubah Setelah Terkunci',
            ]))
            ->assertRedirect(route('admin.juknis.show', $version))
            ->assertSessionHas('error');
        $this->assertSame('Jenis Font Times New Roman', $historyRule->fresh()->title);
    }
}