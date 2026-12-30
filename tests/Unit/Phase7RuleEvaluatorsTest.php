<?php

namespace Tests\Unit;

use App\Domain\Inspection\AiIndicatorHeuristicEvaluator;
use App\Domain\Inspection\ContentRubricRuleEvaluator;
use App\Domain\Inspection\Dictionary\LocalTextDictionaryProvider;
use App\Domain\Inspection\InspectionRuleEngine;
use App\Domain\Inspection\InspectionRuleEvaluatorContext;
use App\Domain\Inspection\LanguageAndReferenceRuleEvaluator;
use App\Enums\InspectionRuleCategory;
use App\Enums\InspectionRuleCheckMethod;
use App\Enums\InspectionRuleResultStatus;
use App\Enums\InspectionRuleSeverity;
use App\Models\InspectionRule;
use Tests\TestCase;

class Phase7RuleEvaluatorsTest extends TestCase
{
    public function test_local_dictionary_provider_loads_hunspell_and_handles_technical_and_non_standard_terms(): void
    {
        $provider = new LocalTextDictionaryProvider();
        $source = $provider->sourceInfo();

        $this->assertTrue($provider->isAvailable());
        $this->assertTrue($source['is_full_wordlist']);
        $this->assertGreaterThan(40000, $source['word_count']);
        $this->assertGreaterThanOrEqual(200, $source['technical_terms_count']);
        $this->assertGreaterThanOrEqual(50, $source['non_standard_map_count']);

        $this->assertTrue($provider->contains('laporan'));
        $this->assertTrue($provider->contains('pelaksanaan'));
        $this->assertTrue($provider->contains('dilaksanakan'));
        $this->assertTrue($provider->contains('mengembangkan'));
        $this->assertTrue($provider->contains('laporan-laporan'));
        $this->assertFalse($provider->contains('kwtzxyz'));

        $this->assertTrue($provider->isTechnicalOrIgnored('MikroTik'));
        $this->assertTrue($provider->isTechnicalOrIgnored('winbox'));
        $this->assertTrue($provider->isTechnicalOrIgnored('vlan'));
        $this->assertTrue($provider->isTechnicalOrIgnored('snelhecter'));
        $this->assertTrue($provider->isTechnicalOrIgnored('ordner'));
        $this->assertTrue($provider->isTechnicalOrIgnored('SISMANDIRI', ['SISMANDIRI']));

        $this->assertSame('praktik', $provider->suggestStandardForm('Praktek,'));
        $this->assertSame('mengubah', $provider->suggestStandardForm('merubah'));
        $this->assertNull($provider->suggestStandardForm('rubah'));
    }

    public function test_lng_rules_detect_issues_and_avoid_false_positives_for_toc_privacy_and_terms(): void
    {
        $evaluator = new LanguageAndReferenceRuleEvaluator();

        $blocksWithIssues = [
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'RIWAYAT HIDUP'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Alamat: Jl. Rahasia Merdeka No. 99. Telepon: 081234567890. Kode: Zzqprivasi.'],
            ['block_order' => 3, 'block_type' => 'heading', 'text_content' => 'DAFTAR ISI'],
            ['block_order' => 4, 'block_type' => 'paragraph', 'text_content' => 'BAB I PENDAHULUAN .... 1'],
            ['block_order' => 5, 'block_type' => 'paragraph', 'text_content' => 'Zzqdaftarisi .... 2'],
            ['block_order' => 6, 'block_type' => 'page_break', 'text_content' => ''],
            ['block_order' => 7, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN'],
            ['block_order' => 8, 'block_type' => 'paragraph', 'text_content' => 'Siswa melaksanakan praktek di PT Contoh Nusantara pada tanggal 5 Januari 2026 selama tiga bulan disini dengan tujuan mengasah keterampilan jaringan MikroTik, Winbox, VLAN, kearsipan snelhecter, ordner, SISMANDIRI, https://contoh.id/uji, siswa@contoh.id, dan kwtzxyz.'],
            ['block_order' => 9, 'block_type' => 'heading', 'text_content' => 'BAB II GAMBARAN UMUM INSTANSI'],
            ['block_order' => 10, 'block_type' => 'paragraph', 'text_content' => 'Menurut Budi (2024), jaringan lokal sangat penting bagi kegiatan kantor.'],
            ['block_order' => 11, 'block_type' => 'heading', 'text_content' => 'BAB III PEMBAHASAN'],
            ['block_order' => 12, 'block_type' => 'paragraph', 'text_content' => 'Kegiatan dilakukan dengan baik untuk meningkatkan keterampilan kerja siswa.'],
            ['block_order' => 13, 'block_type' => 'heading', 'text_content' => 'BAB IV PENUTUP'],
            ['block_order' => 14, 'block_type' => 'paragraph', 'text_content' => 'Pelaksanaan kegiatan berjalan lancar sesuai harapan.'],
        ];

        $context = InspectionRuleEvaluatorContext::fromBlocks($blocksWithIssues);

        $lng001 = $evaluator->evaluate(
            $this->makeRule('LNG-001', InspectionRuleCategory::Language, InspectionRuleCheckMethod::Dictionary, InspectionRuleSeverity::Low, ['ignore_terms' => ['SISMANDIRI']]),
            $context
        );
        $lng001Json = (string) json_encode($lng001->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertSame(InspectionRuleResultStatus::Finding, $lng001->status);
        $this->assertStringContainsString('praktek', strtolower($lng001Json));
        $this->assertStringNotContainsString('SISMANDIRI', $lng001Json);
        $this->assertStringNotContainsString('snelhecter', strtolower($lng001Json));

        $lng002 = $evaluator->evaluate(
            $this->makeRule('LNG-002', InspectionRuleCategory::Language, InspectionRuleCheckMethod::Heuristic, InspectionRuleSeverity::Low),
            $context
        );
        $this->assertSame(InspectionRuleResultStatus::Passed, $lng002->status);

        $lng003 = $evaluator->evaluate(
            $this->makeRule('LNG-003', InspectionRuleCategory::Language, InspectionRuleCheckMethod::Dictionary, InspectionRuleSeverity::Low, ['ignore_terms' => ['SISMANDIRI']]),
            $context
        );
        $lng003Json = (string) json_encode($lng003->toArray(), JSON_UNESCAPED_UNICODE);
        $unknownWords = array_map('strtolower', array_keys($lng003->data['unknown_frequencies'] ?? []));
        $findingWords = array_map(
            fn (array $item): string => strtolower((string) ($item['evidence']['unknown_word'] ?? '')),
            $lng003->data['findings'] ?? []
        );
        $this->assertSame(InspectionRuleResultStatus::Finding, $lng003->status);
        $this->assertSame(['kwtzxyz'], $unknownWords);
        $this->assertSame(['kwtzxyz'], $findingWords);
        foreach (['mikrotik', 'winbox', 'vlan', 'snelhecter', 'ordner', 'nusantara', 'sismandiri'] as $ignored) {
            $this->assertNotContains($ignored, $unknownWords, "Istilah/nama '{$ignored}' tidak boleh ditandai sebagai kata tak dikenal di LNG-003.");
        }
        foreach (['zzqdaftarisi', 'zzqprivasi', 'rahasia merdeka', '081234567890', 'contoh.id'] as $leaked) {
            $this->assertStringNotContainsString($leaked, strtolower($lng003Json), "Data/teks '{$leaked}' tidak boleh bocor di hasil LNG-003.");
        }

        $lng004 = $evaluator->evaluate(
            $this->makeRule('LNG-004', InspectionRuleCategory::Language, InspectionRuleCheckMethod::Rubric, InspectionRuleSeverity::Medium),
            $context
        );
        $this->assertSame(InspectionRuleResultStatus::Passed, $lng004->status);

        $lng005 = $evaluator->evaluate(
            $this->makeRule('LNG-005', InspectionRuleCategory::Language, InspectionRuleCheckMethod::Heuristic, InspectionRuleSeverity::Low),
            $context
        );
        $this->assertSame(InspectionRuleResultStatus::Finding, $lng005->status);
        $this->assertStringContainsString('disini', strtolower((string) json_encode($lng005->toArray(), JSON_UNESCAPED_UNICODE)));

        $lng006 = $evaluator->evaluate(
            $this->makeRule('LNG-006', InspectionRuleCategory::Language, InspectionRuleCheckMethod::TextPattern, InspectionRuleSeverity::Medium),
            $context
        );
        $this->assertSame(InspectionRuleResultStatus::Passed, $lng006->status);

        // Uji teks formal bersih, kalimat berpola panjang/huruf kecil, dan judul BAB non-kapital
        $cleanContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Siswa melaksanakan praktik di PT Contoh Nusantara pada tanggal 5 Januari 2026 selama tiga bulan di sini dengan tujuan mengasah keterampilan jaringan MikroTik dan kearsipan snelhecter.'],
        ]);
        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($this->makeRule('LNG-001', InspectionRuleCategory::Language, InspectionRuleCheckMethod::Dictionary), $cleanContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($this->makeRule('LNG-003', InspectionRuleCategory::Language, InspectionRuleCheckMethod::Dictionary), $cleanContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($this->makeRule('LNG-005', InspectionRuleCategory::Language, InspectionRuleCheckMethod::Heuristic), $cleanContext)->status);

        $sentenceAndHeadingContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'Bab I Pendahuluan'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'kalimat ini sengaja diawali huruf kecil dan diperpanjang terus menerus tanpa satu pun tanda titik agar melewati batas empat puluh lima kata untuk memastikan indikator heuristik keutuhan kalimat menandai bagian ini sebagai perlu tinjauan pembimbing di sekolah menengah kejuruan pada program praktik kerja lapangan tahun ini'],
        ]);
        $this->assertSame(InspectionRuleResultStatus::NeedsHumanReview, $evaluator->evaluate($this->makeRule('LNG-002', InspectionRuleCategory::Language, InspectionRuleCheckMethod::Heuristic), $sentenceAndHeadingContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Finding, $evaluator->evaluate($this->makeRule('LNG-006', InspectionRuleCategory::Language, InspectionRuleCheckMethod::TextPattern), $sentenceAndHeadingContext)->status);
    }

    public function test_ref_and_app_rules_evaluate_bibliography_citations_and_appendix(): void
    {
        $evaluator = new LanguageAndReferenceRuleEvaluator();

        $unsortedContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB II GAMBARAN UMUM INSTANSI'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Menurut Budi (2024), jaringan lokal sangat penting bagi kegiatan kantor.'],
            ['block_order' => 3, 'block_type' => 'heading', 'text_content' => 'DAFTAR PUSTAKA'],
            ['block_order' => 4, 'block_type' => 'paragraph', 'text_content' => 'Zainal, Arif. 2023. Jaringan Dasar. Jakarta: Penerbit Contoh.'],
            ['block_order' => 5, 'block_type' => 'paragraph', 'text_content' => 'Budi, Santoso. 2024. Administrasi Modern. https://contoh.id/artikel diakses 10 Februari 2026.'],
            ['block_order' => 6, 'block_type' => 'heading', 'text_content' => 'LAMPIRAN'],
            ['block_order' => 7, 'block_type' => 'image', 'text_content' => 'Foto dokumentasi PKL'],
        ]);

        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($this->makeRule('REF-001', InspectionRuleCategory::Reference, InspectionRuleCheckMethod::TextPattern), $unsortedContext)->status);
        $this->assertSame(InspectionRuleResultStatus::NotApplicable, $evaluator->evaluate($this->makeRule('REF-002', InspectionRuleCategory::Reference, InspectionRuleCheckMethod::TextPattern), $unsortedContext)->status);
        $this->assertSame(InspectionRuleResultStatus::NotApplicable, $evaluator->evaluate($this->makeRule('REF-003', InspectionRuleCategory::Reference, InspectionRuleCheckMethod::TextPattern), $unsortedContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($this->makeRule('REF-004', InspectionRuleCategory::Reference, InspectionRuleCheckMethod::TextPattern), $unsortedContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($this->makeRule('REF-005', InspectionRuleCategory::Reference, InspectionRuleCheckMethod::TextPattern), $unsortedContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Finding, $evaluator->evaluate($this->makeRule('REF-006', InspectionRuleCategory::Reference, InspectionRuleCheckMethod::TextPattern), $unsortedContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($this->makeRule('REF-007', InspectionRuleCategory::Reference, InspectionRuleCheckMethod::TextPattern), $unsortedContext)->status);
        $this->assertSame(InspectionRuleResultStatus::NeedsHumanReview, $evaluator->evaluate($this->makeRule('APP-001', InspectionRuleCategory::ManualReview, InspectionRuleCheckMethod::Rubric), $unsortedContext)->status);

        // Uji urutan alfabetis rapi, URL tanpa tanggal akses, kutipan tanpa pustaka, dan lampiran kosong
        $edgeContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB II GAMBARAN UMUM INSTANSI'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Menurut Budi (2024) dan Andi (2025), sistem arsip digital mempercepat layanan.'],
            ['block_order' => 3, 'block_type' => 'heading', 'text_content' => 'DAFTAR PUSTAKA'],
            ['block_order' => 4, 'block_type' => 'paragraph', 'text_content' => 'Budi, Santoso. 2024. Administrasi Modern. https://contoh.id/artikel.'],
            ['block_order' => 5, 'block_type' => 'paragraph', 'text_content' => 'Zainal, Arif. 2023. Jaringan Dasar. Jakarta: Penerbit Contoh.'],
            ['block_order' => 6, 'block_type' => 'heading', 'text_content' => 'LAMPIRAN'],
        ]);

        $this->assertSame(InspectionRuleResultStatus::Finding, $evaluator->evaluate($this->makeRule('REF-004', InspectionRuleCategory::Reference, InspectionRuleCheckMethod::TextPattern), $edgeContext)->status);
        $this->assertSame(InspectionRuleResultStatus::NeedsHumanReview, $evaluator->evaluate($this->makeRule('REF-005', InspectionRuleCategory::Reference, InspectionRuleCheckMethod::TextPattern), $edgeContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Passed, $evaluator->evaluate($this->makeRule('REF-006', InspectionRuleCategory::Reference, InspectionRuleCheckMethod::TextPattern), $edgeContext)->status);
        $this->assertSame(InspectionRuleResultStatus::Finding, $evaluator->evaluate($this->makeRule('APP-001', InspectionRuleCategory::ManualReview, InspectionRuleCheckMethod::Rubric), $edgeContext)->status);
    }

    public function test_content_rubric_evaluator_covers_41_rules_with_d029_structure_and_empty_document(): void
    {
        $evaluator = new ContentRubricRuleEvaluator();
        $codes = ContentRubricRuleEvaluator::SUPPORTED_RULE_CODES;

        $this->assertCount(41, $codes);
        $this->assertContains('BAB1-001', $codes);
        $this->assertContains('BAB2-012', $codes);
        $this->assertContains('BAB3-014', $codes);
        $this->assertContains('BAB4-006', $codes);

        // Dokumen tanpa BAB I–IV tidak boleh menyebabkan error
        $emptyContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'paragraph', 'text_content' => 'LAPORAN PKL'],
        ]);
        foreach ($codes as $code) {
            $result = $evaluator->evaluate(
                $this->makeRule($code, InspectionRuleCategory::Content, InspectionRuleCheckMethod::Rubric),
                $emptyContext
            );
            $this->assertNotSame(InspectionRuleResultStatus::Error, $result->status, "Aturan {$code} tidak boleh error pada dokumen kosong.");
        }
        foreach (['BAB1-001', 'BAB2-001', 'BAB3-001', 'BAB4-001'] as $code) {
            $this->assertSame(
                InspectionRuleResultStatus::NotApplicable,
                $evaluator->evaluate($this->makeRule($code, InspectionRuleCategory::Content, InspectionRuleCheckMethod::Rubric), $emptyContext)->status,
                "Aturan {$code} seharusnya not_applicable saat bab tidak ada (ketiadaan bab ditangani STR-012 s.d. STR-015)."
            );
        }

        // Dokumen mengikuti struktur final D-029 pada BAB II dan penutup BAB IV
        $structuredContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB I PENDAHULUAN'],
            ['block_order' => 2, 'block_type' => 'heading', 'text_content' => 'A. Latar Belakang'],
            ['block_order' => 3, 'block_type' => 'paragraph', 'text_content' => 'Alasan pelaksanaan PKL ini adalah meningkatkan keterampilan siswa agar siap menghadapi dunia kerja melalui praktik langsung jaringan lokal.'],
            ['block_order' => 4, 'block_type' => 'heading', 'text_content' => 'B. Tujuan'],
            ['block_order' => 5, 'block_type' => 'paragraph', 'text_content' => 'Tujuan dan manfaat pelaksanaan PKL meliputi peningkatan kompetensi bagi siswa, sekolah, dan instansi.'],
            ['block_order' => 6, 'block_type' => 'heading', 'text_content' => 'C. Sistematika Pembahasan'],
            ['block_order' => 7, 'block_type' => 'paragraph', 'text_content' => 'Laporan terdiri atas BAB I pendahuluan, BAB II gambaran umum instansi, BAB III pembahasan, dan BAB IV penutup.'],
            ['block_order' => 8, 'block_type' => 'heading', 'text_content' => 'BAB II GAMBARAN UMUM INSTANSI'],
            ['block_order' => 9, 'block_type' => 'heading', 'text_content' => 'A. Sejarah Singkat Instansi'],
            ['block_order' => 10, 'block_type' => 'paragraph', 'text_content' => 'PT Contoh Nusantara berdiri sejak tahun 2015 berlokasi di Kota Bogor dan bergerak di bidang layanan jasa jaringan dengan keunggulan tim responsif.'],
            ['block_order' => 11, 'block_type' => 'heading', 'text_content' => 'B. Visi dan Misi'],
            ['block_order' => 12, 'block_type' => 'paragraph', 'text_content' => 'Visi menjadi penyedia layanan jaringan tepercaya. Misi memberikan layanan berkualitas dan cepat.'],
            ['block_order' => 13, 'block_type' => 'heading', 'text_content' => 'C. Struktur Organisasi'],
            ['block_order' => 14, 'block_type' => 'image', 'text_content' => 'Bagan struktur organisasi'],
            ['block_order' => 15, 'block_type' => 'paragraph', 'text_content' => 'Direktur dijabat oleh Budi Santoso dan Kepala Teknisi dijabat oleh Andi Wijaya.'],
            ['block_order' => 16, 'block_type' => 'heading', 'text_content' => 'D. Tata Tertib dan Disiplin Kerja'],
            ['block_order' => 17, 'block_type' => 'paragraph', 'text_content' => 'Karyawan wajib memakai seragam dan tepat waktu masuk jam kerja. Pelanggaran ringan diberi teguran. Budaya kerja 5R meliputi Ringkas, Rapi, Resik, Rawat, dan Rajin.'],
            ['block_order' => 18, 'block_type' => 'heading', 'text_content' => 'BAB III PEMBAHASAN'],
            ['block_order' => 19, 'block_type' => 'heading', 'text_content' => 'A. Landasan Teori'],
            ['block_order' => 20, 'block_type' => 'paragraph', 'text_content' => 'Landasan teori ini menjelaskan pengertian jaringan lokal dan fungsi router MikroTik untuk proses instalasi jaringan.'],
            ['block_order' => 21, 'block_type' => 'heading', 'text_content' => 'B. Pelaksanaan Kegiatan'],
            ['block_order' => 22, 'block_type' => 'paragraph', 'text_content' => 'Masalah koneksi gagal terhubung diatasi dengan solusi perbaikan konfigurasi sehingga hasil pekerjaan meningkatkan keterampilan siswa.'],
            ['block_order' => 23, 'block_type' => 'heading', 'text_content' => 'BAB IV PENUTUP'],
            ['block_order' => 24, 'block_type' => 'heading', 'text_content' => 'A. Kesimpulan'],
            ['block_order' => 25, 'block_type' => 'paragraph', 'text_content' => 'Berdasarkan pelaksanaan PKL dapat disimpulkan bahwa instalasi jaringan lokal MikroTik berhasil dilaksanakan dengan baik sesuai prosedur kerja.'],
            ['block_order' => 26, 'block_type' => 'heading', 'text_content' => 'B. Saran'],
            ['block_order' => 27, 'block_type' => 'paragraph', 'text_content' => 'Saran untuk perusahaan agar memelihara cadangan perangkat jaringan. Saran untuk sekolah agar memperbanyak jam praktik jaringan.'],
        ]);

        $byCode = [];
        foreach ($codes as $code) {
            $result = $evaluator->evaluate(
                $this->makeRule($code, InspectionRuleCategory::Content, InspectionRuleCheckMethod::Rubric),
                $structuredContext
            );
            $byCode[$code] = $result->status;
            $this->assertNotSame(InspectionRuleResultStatus::Error, $result->status, "Aturan {$code} tidak boleh error.");
        }

        // Seluruh rubrik BAB II (struktur D-029) lulus
        for ($i = 1; $i <= 12; $i++) {
            $code = sprintf('BAB2-%03d', $i);
            $this->assertSame(InspectionRuleResultStatus::Passed, $byCode[$code], "Aturan {$code} seharusnya passed pada struktur D-029 lengkap.");
        }

        // Item faktual/halaman BAB III dan penutup BAB IV diarahkan ke tinjauan pembimbing
        foreach (['BAB3-013', 'BAB3-014', 'BAB4-002', 'BAB4-005', 'BAB4-006'] as $reviewCode) {
            $this->assertSame(
                InspectionRuleResultStatus::NeedsHumanReview,
                $byCode[$reviewCode],
                "Aturan {$reviewCode} seharusnya needs_human_review."
            );
        }
    }

    public function test_ai_indicator_evaluator_is_isolated_non_accusatory_and_excluded_from_default_pdf(): void
    {
        $evaluator = new AiIndicatorHeuristicEvaluator();
        $engine = new InspectionRuleEngine();

        // Bagian pribadi/template dikecualikan agar tidak memicu false positive
        $excludedContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'KATA PENGANTAR'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Secara keseluruhan, laporan praktik kerja lapangan ini sangat membantu mempercepat proses penyelesaian pekerjaan administrasi setiap hari.'],
            ['block_order' => 3, 'block_type' => 'paragraph', 'text_content' => 'Secara keseluruhan, laporan praktik kerja lapangan ini sangat membantu mempercepat proses penyelesaian pekerjaan administrasi setiap hari.'],
            ['block_order' => 4, 'block_type' => 'paragraph', 'text_content' => 'Secara keseluruhan, laporan praktik kerja lapangan ini sangat membantu mempercepat proses penyelesaian pekerjaan administrasi setiap hari.'],
        ]);

        foreach (AiIndicatorHeuristicEvaluator::SUPPORTED_RULE_CODES as $code) {
            $res = $evaluator->evaluate(
                $this->makeRule($code, InspectionRuleCategory::AiIndicator, InspectionRuleCheckMethod::Heuristic, InspectionRuleSeverity::Info),
                $excludedContext
            );
            $this->assertSame(InspectionRuleResultStatus::NotApplicable, $res->status);
        }

        // Teks berpola di BAB III tetap berstatus needs_human_review, info, dan terpisah dari findings_count
        $patternedContext = InspectionRuleEvaluatorContext::fromBlocks([
            ['block_order' => 1, 'block_type' => 'heading', 'text_content' => 'BAB III PEMBAHASAN'],
            ['block_order' => 2, 'block_type' => 'paragraph', 'text_content' => 'Selain itu, jaringan lokal ini sangat membantu mempercepat proses penyelesaian pekerjaan administrasi kantor setiap hari. Setiap komputer terhubung dengan kabel rapi agar proses berbagi berkas berjalan lancar setiap waktu. Secara keseluruhan, penataan perangkat keras tersebut membuat ruang kerja terlihat sangat rapi dan teratur.'],
            ['block_order' => 3, 'block_type' => 'paragraph', 'text_content' => 'Selain itu, tim teknisi selalu rutin mempercepat proses penyelesaian pekerjaan administrasi melalui pemeliharaan perangkat. Dalam konteks ini, pengecekan koneksi jaringan dilakukan secara terjadwal demi menjaga kestabilan layanan kantor. Hal ini menunjukkan bahwa perencanaan teknis yang matang mampu mengurangi gangguan kerja pada perusahaan.'],
            ['block_order' => 4, 'block_type' => 'paragraph', 'text_content' => 'Selain itu, siswa belajar cara cepat mempercepat proses penyelesaian pekerjaan administrasi bersama pembimbing lapangan. Di sisi lain, dokumentasi kegiatan harian dicatat dengan tertib supaya mudah diperiksa oleh guru. Berperan penting dalam proses belajar, evaluasi rutin membantu siswa memahami alur kerja secara jelas.'],
            ['block_order' => 5, 'block_type' => 'paragraph', 'text_content' => 'Secara keseluruhan, pengalaman kerja selama praktik memberi gambaran nyata tentang alur layanan teknologi kantor.'],
        ]);

        $aiRules = array_map(
            fn (string $code): InspectionRule => $this->makeRule($code, InspectionRuleCategory::AiIndicator, InspectionRuleCheckMethod::Heuristic, InspectionRuleSeverity::Info),
            AiIndicatorHeuristicEvaluator::SUPPORTED_RULE_CODES
        );

        $out = $engine->evaluateContext($patternedContext, $aiRules);
        $serialized = (string) json_encode($out, JSON_UNESCAPED_UNICODE);

        $this->assertSame(0, $out['summary']['findings_count']);
        $this->assertSame(0, array_sum($out['summary']['severity_counts']));
        $this->assertSame(4, $out['summary']['ai_indicator_summary']['flagged_rules_count']);
        $this->assertFalse($out['summary']['ai_indicator_summary']['include_in_pdf_default']);
        $this->assertDoesNotMatchRegularExpression('/%|probabilitas|persentase|skor kepastian|terbukti menggunakan ai|pasti menggunakan ai/iu', $serialized);

        foreach ($out['results'] as $entry) {
            $result = $entry['result'];
            $this->assertSame(InspectionRuleResultStatus::NeedsHumanReview, $result->status);
            $this->assertTrue($result->data['is_ai_indicator']);
            $this->assertFalse($result->data['include_in_pdf_default']);
            $this->assertNotEmpty($result->data['indicators']);
            $this->assertSame('info', $result->data['indicators'][0]['severity']);
            $this->assertSame('ai_indicator', $result->data['indicators'][0]['category']);
        }
    }

    /**
     * @param  array<string, mixed>|null  $parameters
     */
    private function makeRule(
        string $ruleCode,
        InspectionRuleCategory $category,
        InspectionRuleCheckMethod $checkMethod,
        InspectionRuleSeverity $severity = InspectionRuleSeverity::Medium,
        ?array $parameters = null,
    ): InspectionRule {
        return new InspectionRule([
            'rule_code' => $ruleCode,
            'title' => "Uji {$ruleCode}",
            'category' => $category,
            'check_method' => $checkMethod,
            'target_section' => 'ALL',
            'rule_definition' => "Definisi uji {$ruleCode}",
            'parameters' => $parameters,
            'failure_message' => "Temuan uji {$ruleCode}",
            'suggestion_template' => "Saran uji {$ruleCode}",
            'severity' => $severity,
            'is_enabled' => true,
            'sort_order' => 1,
        ]);
    }
}