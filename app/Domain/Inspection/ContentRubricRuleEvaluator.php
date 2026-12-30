<?php

namespace App\Domain\Inspection;

use App\Enums\DocumentBlockType;
use App\Models\InspectionRule;

class ContentRubricRuleEvaluator
{
    /**
     * @var list<string>
     */
    public const SUPPORTED_RULE_CODES = [
        // BAB I - Pendahuluan (9)
        'BAB1-001',
        'BAB1-002',
        'BAB1-003',
        'BAB1-004',
        'BAB1-005',
        'BAB1-006',
        'BAB1-007',
        'BAB1-008',
        'BAB1-009',
        // BAB II - Gambaran Umum Instansi (12; B = Visi dan Misi digabung)
        'BAB2-001',
        'BAB2-002',
        'BAB2-003',
        'BAB2-004',
        'BAB2-005',
        'BAB2-006',
        'BAB2-007',
        'BAB2-008',
        'BAB2-009',
        'BAB2-010',
        'BAB2-011',
        'BAB2-012',
        // BAB III - Pembahasan (14)
        'BAB3-001',
        'BAB3-002',
        'BAB3-003',
        'BAB3-004',
        'BAB3-005',
        'BAB3-006',
        'BAB3-007',
        'BAB3-008',
        'BAB3-009',
        'BAB3-010',
        'BAB3-011',
        'BAB3-012',
        'BAB3-013',
        'BAB3-014',
        // BAB IV - Penutup (6)
        'BAB4-001',
        'BAB4-002',
        'BAB4-003',
        'BAB4-004',
        'BAB4-005',
        'BAB4-006',
    ];

    /**
     * @var list<string>
     */
    private const STOPWORDS = [
        'yang', 'dan', 'atau', 'dari', 'pada', 'dalam', 'untuk', 'dengan', 'sebagai',
        'adalah', 'merupakan', 'oleh', 'ini', 'itu', 'juga', 'serta', 'dapat', 'akan',
        'telah', 'sudah', 'karena', 'tidak', 'bukan', 'agar', 'supaya', 'saat', 'selama',
        'bagi', 'bahwa', 'antara', 'seperti', 'lebih', 'kurang', 'secara', 'tersebut',
        'hingga', 'sampai', 'setelah', 'sebelum', 'melalui', 'tentang', 'terhadap',
        'kepada', 'laporan', 'pkl', 'prakerin', 'praktik', 'kerja', 'lapangan', 'lapang',
        'smk', 'bina', 'insan', 'mandiri', 'tahun', 'pelajaran', 'siswa', 'penulis',
        'kami', 'saya', 'bab', 'subbab', 'judul', 'tema', 'pembahasan', 'umum', 'instansi',
        'perusahaan', 'di', 'ke', 'nya',
    ];

    /**
     * @var list<string>
     */
    private const COVER_BOILERPLATE_PATTERNS = [
        '/^laporan\s+(?:pkl|prakerin|praktik\s+kerja)/iu',
        '/^(?:diajukan|disusun)\s+(?:untuk|oleh|sebagai)/iu',
        '/^oleh\s*:?$/iu',
        '/^nama\s*:/iu',
        '/^nisn?\s*:/iu',
        '/^kelas\s*:/iu',
        '/^kompetensi\s+keahlian/iu',
        '/^program\s+keahlian/iu',
        '/^smk\s+/iu',
        '/^tahun\s+(?:pelajaran|ajaran)?\s*\d{4}/iu',
        '/^(?:kota|kab\.?|bogor|jakarta|bandung|bekasi|depok)\b.*\d{4}$/iu',
    ];

    public function supports(string $ruleCode): bool
    {
        return in_array(strtoupper(trim($ruleCode)), self::SUPPORTED_RULE_CODES, true);
    }

    public function evaluate(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $code = strtoupper(trim((string) $rule->rule_code));

        return match ($code) {
            // BAB I
            'BAB1-001' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-I',
                preferredLetter: 'A',
                titleKeywords: ['latar belakang'],
                defaultIndicators: ['dasar pemikiran', 'latar belakang', 'masalah', 'tuntutan', 'perkembangan', 'kebutuhan', 'dilaksanakan', 'diwajibkan', 'kurikulum', 'dunia kerja', 'dunia industri', 'pengalaman', 'kompetensi', 'keterampilan'],
                defaultMinMatches: 2,
                missingMessage: 'Dasar pemikiran atau alasan pelaksanaan PKL belum terdeteksi memadai pada Latar Belakang.',
                passMessage: 'Indikator dasar pemikiran pelaksanaan PKL terdeteksi pada Latar Belakang.',
                suggestion: 'Uraikan latar belakang/dasar pemikiran mengapa kegiatan PKL dilaksanakan.',
            ),
            'BAB1-002' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-I',
                preferredLetter: 'A',
                titleKeywords: ['latar belakang'],
                defaultIndicators: ['memilih', 'pemilihan', 'alasan', 'instansi ini', 'perusahaan ini', 'tempat pkl', 'sesuai dengan jurusan', 'sesuai kompetensi', 'bidang keahlian', 'relevan', 'kesempatan', 'bekerja sama', 'kerja sama'],
                defaultMinMatches: 1,
                missingMessage: 'Alasan pemilihan instansi/tempat PKL belum terdeteksi pada Latar Belakang.',
                passMessage: 'Indikator alasan pemilihan instansi/tempat PKL terdeteksi pada Latar Belakang.',
                suggestion: 'Tambahkan alasan mengapa perusahaan/instansi tersebut dipilih sebagai tempat PKL.',
            ),
            'BAB1-003' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-I',
                preferredLetter: 'A',
                titleKeywords: ['latar belakang'],
                defaultIndicators: ['judul', 'tema', 'topik', 'mengangkat', 'pembahasan ini', 'dipilih', 'menarik', 'fokus', 'berkaitan dengan', 'alasan memilih'],
                defaultMinMatches: 1,
                missingMessage: 'Alasan pemilihan tema atau judul laporan belum terdeteksi pada Latar Belakang.',
                passMessage: 'Indikator alasan pemilihan tema/judul laporan terdeteksi pada Latar Belakang.',
                suggestion: 'Jelaskan alasan penulis memilih tema atau judul laporan tersebut.',
            ),
            'BAB1-004' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-I',
                preferredLetter: 'A',
                titleKeywords: ['latar belakang'],
                defaultIndicators: ['harapan', 'diharapkan', 'berharap', 'setelah pkl', 'setelah melaksanakan', 'ke depan', 'kedepan', 'siap kerja', 'menjadi lebih', 'meningkatkan', 'bekal', 'mampu menerapkan', 'terampil', 'profesional'],
                defaultMinMatches: 1,
                missingMessage: 'Harapan kondisi atau capaian setelah PKL belum terdeteksi pada Latar Belakang.',
                passMessage: 'Indikator harapan capaian setelah PKL terdeteksi pada Latar Belakang.',
                suggestion: 'Tambahkan harapan mengenai kemampuan atau kesiapan kerja yang ingin dicapai setelah PKL.',
            ),
            'BAB1-005' => $this->evaluateBab1Schedule($rule, $context),
            'BAB1-006' => $this->evaluateBab1CompanyAndAddress($rule, $context),
            'BAB1-007' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-I',
                preferredLetter: 'C',
                titleKeywords: ['tujuan'],
                defaultIndicators: ['tujuan', 'bertujuan', 'maksud', 'menghasilkan', 'membentuk', 'meningkatkan', 'melatih', 'menerapkan', 'mengembangkan', 'mempersiapkan', 'memahami', 'mengetahui', 'memperoleh'],
                defaultMinMatches: 1,
                missingMessage: 'Uraian maksud dan tujuan pelaksanaan PKL belum terdeteksi memadai.',
                passMessage: 'Indikator maksud dan tujuan pelaksanaan PKL terdeteksi pada BAB I.',
                suggestion: 'Tambahkan subbab Tujuan PKL yang menjelaskan maksud dan sasaran kegiatan.',
                minWords: 10,
            ),
            'BAB1-008' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-I',
                preferredLetter: 'D',
                titleKeywords: ['manfaat'],
                defaultIndicators: ['manfaat', 'bermanfaat', 'siswa', 'peserta', 'penulis', 'pengalaman', 'disiplin', 'mandiri', 'kreatif', 'tanggung jawab', 'wawasan', 'keterampilan', 'keahlian', 'percaya diri'],
                defaultMinMatches: 2,
                missingMessage: 'Uraian manfaat PKL bagi siswa belum terdeteksi memadai.',
                passMessage: 'Indikator manfaat PKL bagi siswa terdeteksi pada BAB I.',
                suggestion: 'Uraikan manfaat PKL bagi siswa, misalnya pengalaman kerja, kedisiplinan, kemandirian, dan tanggung jawab.',
                minWords: 10,
            ),
            'BAB1-009' => $this->evaluateBab1Systematics($rule, $context),

            // BAB II
            'BAB2-001' => $this->evaluateBab2HistoryNameYear($rule, $context),
            'BAB2-002' => $this->evaluateBab2LocationAndProfile($rule, $context),
            'BAB2-003' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-II',
                preferredLetter: 'A',
                titleKeywords: ['sejarah'],
                defaultIndicators: ['produk', 'layanan', 'jasa', 'bidang usaha', 'memproduksi', 'menjual', 'menyediakan', 'distribusi', 'melayani', 'bergerak di bidang', 'kegiatan usaha', 'konsumen', 'pelanggan', 'operasional'],
                defaultMinMatches: 1,
                missingMessage: 'Ruang lingkup produk atau bidang usaha instansi belum terdeteksi pada Sejarah Singkat.',
                passMessage: 'Indikator ruang lingkup produk/bidang usaha instansi terdeteksi pada BAB II.',
                suggestion: 'Jelaskan bidang usaha, produk, atau layanan utama perusahaan/instansi tempat PKL.',
                factualNote: true,
            ),
            'BAB2-004' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-II',
                preferredLetter: 'A',
                titleKeywords: ['sejarah'],
                defaultIndicators: ['keunggulan', 'kelebihan', 'kekuatan', 'keterbatasan', 'kekurangan', 'kendala', 'tantangan', 'daya saing', 'berkualitas', 'terpercaya', 'tepercaya', 'unggul', 'fasilitas'],
                defaultMinMatches: 1,
                missingMessage: 'Gambaran keunggulan atau keterbatasan instansi belum terdeteksi secara eksplisit.',
                passMessage: 'Indikator keunggulan/keterbatasan instansi terdeteksi sebagai gambaran umum.',
                suggestion: 'Tambahkan gambaran umum keunggulan maupun keterbatasan instansi bila data tersedia.',
                reviewWhenMissing: true,
                factualNote: true,
            ),
            'BAB2-005' => $this->evaluateBab2VisionOrMission($rule, $context, 'visi'),
            'BAB2-006' => $this->evaluateBab2VisionOrMission($rule, $context, 'misi'),
            'BAB2-007' => $this->evaluateBab2OrgChart($rule, $context),
            'BAB2-008' => $this->evaluateBab2OrgNamesRoles($rule, $context),
            'BAB2-009' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-II',
                preferredLetter: 'D',
                titleKeywords: ['tata tertib', 'disiplin'],
                defaultIndicators: ['tata tertib', 'peraturan', 'aturan', 'ketentuan', 'wajib', 'dilarang', 'seragam', 'pakaian', 'id card', 'kartu identitas', 'karyawan', 'pegawai', 'pekerja', 'peserta'],
                defaultMinMatches: 2,
                missingMessage: 'Indikator aturan umum karyawan/peserta PKL belum terdeteksi memadai pada Tata Tertib.',
                passMessage: 'Indikator aturan umum karyawan/pekerja terdeteksi pada Tata Tertib BAB II.',
                suggestion: 'Jelaskan aturan umum yang berlaku bagi karyawan dan peserta PKL di instansi.',
                factualNote: true,
            ),
            'BAB2-010' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-II',
                preferredLetter: 'D',
                titleKeywords: ['tata tertib', 'disiplin'],
                defaultIndicators: ['disiplin', 'tepat waktu', 'jam kerja', 'masuk', 'pulang', 'istirahat', 'absensi', 'hadir', 'terlambat', 'izin', 'pekerjaan', 'target', 'sop', 'prosedur', 'tanggung jawab'],
                defaultMinMatches: 2,
                missingMessage: 'Indikator disiplin waktu dan pekerjaan belum terdeteksi memadai pada Tata Tertib.',
                passMessage: 'Indikator disiplin waktu dan pekerjaan terdeteksi pada Tata Tertib BAB II.',
                suggestion: 'Cantumkan ketentuan jam kerja, kehadiran, ketepatan waktu, dan disiplin pekerjaan.',
                factualNote: true,
            ),
            'BAB2-011' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-II',
                preferredLetter: 'D',
                titleKeywords: ['tata tertib', 'disiplin'],
                defaultIndicators: ['sanksi', 'teguran', 'peringatan', 'pelanggaran', 'surat peringatan', 'hukuman', 'skorsing', 'denda', 'konsekuensi', 'sp 1', 'sp1', 'sp2', 'sp3'],
                defaultMinMatches: 1,
                missingMessage: 'Ketentuan sanksi pelanggaran belum terdeteksi (periksa apakah relevan di instansi).',
                passMessage: 'Indikator ketentuan sanksi pelanggaran terdeteksi pada Tata Tertib BAB II.',
                suggestion: 'Tambahkan aturan sanksi pelanggaran bila diberlakukan oleh perusahaan/instansi.',
                reviewWhenMissing: true,
                factualNote: true,
            ),
            'BAB2-012' => $this->evaluateBab2FiveR($rule, $context),

            // BAB III
            'BAB3-001' => $this->evaluateBab3TheoryPresence($rule, $context),
            'BAB3-002' => $this->evaluateBab3TheoryTitleMatch($rule, $context),
            'BAB3-003' => $this->evaluateBab3SequentialSteps($rule, $context),
            'BAB3-004' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-III',
                preferredLetter: 'C',
                titleKeywords: ['peralatan', 'alat'],
                defaultIndicators: ['alat', 'peralatan', 'perangkat', 'tools', 'komputer', 'laptop', 'pc', 'printer', 'scanner', 'router', 'switch', 'obeng', 'tang', 'crimping', 'tester', 'multimeter', 'aplikasi', 'software', 'mesin', 'kamera', 'server', 'mikrotik', 'winbox', 'excel', 'word', 'stapler', 'perforator'],
                defaultMinMatches: 1,
                missingMessage: 'Uraian peralatan kerja yang digunakan belum terdeteksi pada BAB III.',
                passMessage: 'Indikator peralatan kerja terdeteksi pada BAB III.',
                suggestion: 'Rincikan peralatan atau perangkat kerja yang digunakan selama pelaksanaan PKL.',
            ),
            'BAB3-005' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-III',
                preferredLetter: 'C',
                titleKeywords: ['bahan', 'peralatan'],
                defaultIndicators: ['bahan', 'material', 'kertas', 'tinta', 'kabel', 'konektor', 'rj45', 'map', 'ordner', 'dokumen', 'formulir', 'lem', 'lakban', 'baut', 'komponen', 'suku cadang', 'sparepart', 'materi', 'arsip'],
                defaultMinMatches: 1,
                missingMessage: 'Uraian bahan kerja belum terdeteksi secara eksplisit (periksa relevansinya dengan pekerjaan).',
                passMessage: 'Indikator bahan kerja terdeteksi pada BAB III.',
                suggestion: 'Tambahkan daftar bahan kerja bila topik pekerjaan menggunakan material atau berkas habis pakai.',
                reviewWhenMissing: true,
            ),
            'BAB3-006' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-III',
                preferredLetter: 'D',
                titleKeywords: ['temuan'],
                defaultIndicators: ['temuan', 'ditemukan', 'menemukan', 'selama melakukan', 'saat praktik', 'saat bekerja', 'pengamatan', 'kondisi di lapangan', 'situasi', 'fakta', 'hasil pengamatan'],
                defaultMinMatches: 1,
                missingMessage: 'Uraian temuan selama melakukan pekerjaan belum terdeteksi pada BAB III.',
                passMessage: 'Indikator temuan pekerjaan terdeteksi pada BAB III.',
                suggestion: 'Jelaskan temuan penting yang dijumpai selama mengerjakan tugas di tempat PKL.',
            ),
            'BAB3-007' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-III',
                preferredLetter: 'D',
                titleKeywords: ['temuan', 'pendukung'],
                defaultIndicators: ['faktor pendukung', 'pendukung', 'mendukung', 'membantu', 'mempermudah', 'fasilitas memadai', 'bimbingan', 'arahan', 'dukungan', 'kondusif', 'kerja sama tim'],
                defaultMinMatches: 1,
                missingMessage: 'Uraian faktor pendukung pekerjaan belum terdeteksi pada BAB III.',
                passMessage: 'Indikator faktor pendukung pekerjaan terdeteksi pada BAB III.',
                suggestion: 'Tambahkan faktor pendukung yang memperlancar pekerjaan selama PKL.',
            ),
            'BAB3-008' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-III',
                preferredLetter: 'D',
                titleKeywords: ['temuan', 'penghambat'],
                defaultIndicators: ['faktor penghambat', 'penghambat', 'menghambat', 'kendala', 'hambatan', 'kesulitan', 'keterbatasan', 'lambat', 'terbatas', 'gangguan', 'tantangan', 'kurang memadai'],
                defaultMinMatches: 1,
                missingMessage: 'Uraian faktor penghambat atau kendala pekerjaan belum terdeteksi pada BAB III.',
                passMessage: 'Indikator faktor penghambat/kendala terdeteksi pada BAB III.',
                suggestion: 'Cantumkan faktor penghambat atau kendala nyata yang ditemui saat bekerja.',
            ),
            'BAB3-009' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-III',
                preferredLetter: 'D',
                titleKeywords: ['temuan', 'masalah'],
                defaultIndicators: ['masalah', 'permasalahan', 'trouble', 'error', 'rusak', 'kerusakan', 'gagal', 'tidak berfungsi', 'tidak terhubung', 'keluhan', 'duplikat', 'kendala teknis', 'gangguan'],
                defaultMinMatches: 1,
                missingMessage: 'Uraian masalah yang dihadapi selama pekerjaan belum terdeteksi pada BAB III.',
                passMessage: 'Indikator masalah yang dihadapi terdeteksi pada BAB III.',
                suggestion: 'Uraikan masalah spesifik yang dihadapi selama melaksanakan pekerjaan PKL.',
            ),
            'BAB3-010' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-III',
                preferredLetter: 'D',
                titleKeywords: ['temuan', 'solusi', 'penyelesaian'],
                defaultIndicators: ['solusi', 'penyelesaian', 'mengatasi', 'diatasi', 'perbaikan', 'memperbaiki', 'penanganan', 'tindakan', 'alternatif', 'saran penyelesaian', 'upaya', 'cara menyelesaikan'],
                defaultMinMatches: 1,
                missingMessage: 'Saran penyelesaian masalah atau solusi belum terdeteksi pada BAB III.',
                passMessage: 'Indikator solusi/penyelesaian masalah terdeteksi pada BAB III.',
                suggestion: 'Jelaskan langkah penyelesaian atau solusi untuk masalah yang dihadapi.',
            ),
            'BAB3-011' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-III',
                preferredLetter: 'D',
                titleKeywords: ['temuan', 'manfaat', 'hasil'],
                defaultIndicators: ['hasil', 'manfaat', 'pencapaian', 'diperoleh', 'didapat', 'menghasilkan', 'berhasil', 'meningkatkan', 'memahami', 'keterampilan', 'pengalaman', 'wawasan', 'dampak positif'],
                defaultMinMatches: 1,
                missingMessage: 'Uraian hasil atau manfaat pekerjaan belum terdeteksi pada BAB III.',
                passMessage: 'Indikator hasil/manfaat pekerjaan terdeteksi pada BAB III.',
                suggestion: 'Tambahkan uraian hasil akhir atau manfaat teknis yang didapat dari pekerjaan tersebut.',
            ),
            'BAB3-012' => $this->evaluateBab3TitleUnderHeading($rule, $context),
            'BAB3-013' => $this->evaluateBab3TopicRelevance($rule, $context),
            'BAB3-014' => $this->evaluateBab3MinPages($rule, $context),

            // BAB IV
            'BAB4-001' => $this->evaluateBab4Summary($rule, $context),
            'BAB4-002' => $this->evaluateBab4ConclusionRefersBab3($rule, $context),
            'BAB4-003' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-IV',
                preferredLetter: 'B',
                titleKeywords: ['saran'],
                defaultIndicators: ['perusahaan', 'instansi', 'industri', 'pihak perusahaan', 'pihak instansi', 'tempat pkl', 'dudi', 'iduka', 'kantor', 'pembimbing lapangan', 'pembimbing industri'],
                defaultMinMatches: 1,
                missingMessage: 'Saran untuk pihak perusahaan/instansi belum terdeteksi pada BAB IV.',
                passMessage: 'Indikator saran untuk pihak industri/instansi terdeteksi pada BAB IV.',
                suggestion: 'Tambahkan saran konstruktif yang ditujukan kepada perusahaan atau instansi tempat PKL.',
            ),
            'BAB4-004' => $this->evaluateRubricIndicators(
                $rule,
                $context,
                sectionCode: 'BAB-IV',
                preferredLetter: 'B',
                titleKeywords: ['saran'],
                defaultIndicators: ['sekolah', 'pihak sekolah', 'smk', 'guru', 'pembimbing sekolah', 'jurusan', 'program keahlian', 'adik kelas', 'peserta pkl'],
                defaultMinMatches: 1,
                missingMessage: 'Saran untuk pihak sekolah belum terdeteksi pada BAB IV.',
                passMessage: 'Indikator saran untuk pihak sekolah terdeteksi pada BAB IV.',
                suggestion: 'Tambahkan saran yang ditujukan bagi sekolah atau pembimbing sekolah.',
            ),
            'BAB4-005' => $this->evaluateBab4NoCompanyPolicySuggestion($rule, $context),
            'BAB4-006' => $this->evaluateBab4SuggestionRelevance($rule, $context),

            default => RuleEvaluationResult::notApplicable(
                "Aturan {$code} bukan cakupan evaluator rubrik substansi BAB I–IV.",
                ['reason' => 'not_supported_by_content_rubric_evaluator', 'rule_code' => $code]
            ),
        };
    }

    /**
     * @param  list<string>  $titleKeywords
     * @param  list<string>  $defaultIndicators
     */
    private function evaluateRubricIndicators(
        InspectionRule $rule,
        InspectionRuleEvaluatorContext $context,
        string $sectionCode,
        string $preferredLetter,
        array $titleKeywords,
        array $defaultIndicators,
        int $defaultMinMatches,
        string $missingMessage,
        string $passMessage,
        string $suggestion,
        int $minWords = 0,
        bool $reviewWhenMissing = false,
        bool $factualNote = false,
    ): RuleEvaluationResult {
        $scope = $this->resolveScope($context, $sectionCode, $preferredLetter, $titleKeywords);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                "Bagian {$sectionCode} tidak terdeteksi (ketiadaan bab ditangani aturan STR).",
                ['source_type' => 'content_rubric', 'section_code' => $sectionCode]
            );
        }

        $indicators = $this->customIndicatorsOrDefault($rule, $defaultIndicators);
        $minMatches = $this->customMinMatchesOrDefault($rule, $defaultMinMatches);
        $matched = $this->findMatchedKeywords($scope['text'], $indicators);
        $wordCount = $this->countWords($scope['text']);

        $evidence = [
            'source_type' => 'content_rubric',
            'section_code' => $sectionCode,
            'subsection_code' => $scope['subsection_code'],
            'scope_used' => $scope['scope_used'],
            'word_count' => $wordCount,
            'matched_indicators' => $matched,
            'min_matches_required' => $minMatches,
            'note' => 'Evaluasi berbasis indikator kata dan struktur, bukan penilaian semantik penuh.',
        ];

        if ($factualNote) {
            $evidence['factual_verification_required'] = true;
        }

        $meetsWords = $minWords <= 0 || $wordCount >= $minWords;
        if (count($matched) >= $minMatches && $meetsWords) {
            $summary = $factualNote
                ? $passMessage.' Kebenaran fakta tetap diverifikasi pembimbing.'
                : $passMessage;

            return RuleEvaluationResult::passed($summary, $evidence);
        }

        if ($reviewWhenMissing) {
            return RuleEvaluationResult::needsHumanReview($missingMessage, $evidence);
        }

        return RuleEvaluationResult::finding(
            $missingMessage,
            [
                $context->makeFinding(
                    rule: $rule,
                    message: $missingMessage,
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: $sectionCode,
                    subsectionCode: $scope['subsection_code'],
                    suggestion: $suggestion,
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab1Schedule(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-I', 'B', ['waktu', 'tempat']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-I tidak terdeteksi (ditangani STR-012).',
                ['source_type' => 'content_rubric']
            );
        }

        $text = $scope['text'];
        $monthPattern = '/\b(?:\d{1,2}\s+)?(?:januari|februari|maret|april|mei|juni|juli|agustus|september|oktober|november|desember)(?:\s+\d{4})?\b/iu';
        $numericDatePattern = '/\b\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}\b/';
        $monthMatches = preg_match_all($monthPattern, $text, $m1);
        $numMatches = preg_match_all($numericDatePattern, $text, $m2);
        $dateCount = (is_int($monthMatches) ? $monthMatches : 0) + (is_int($numMatches) ? $numMatches : 0);
        $hasRangeMarker = preg_match('/\b(mulai|sampai|hingga|berakhir|s\.?\s?d\.?|periode)\b/iu', $text) === 1;

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'date_mentions_count' => $dateCount,
            'has_range_marker' => $hasRangeMarker,
        ];

        if ($dateCount >= 2 || ($dateCount >= 1 && $hasRangeMarker)) {
            return RuleEvaluationResult::passed(
                'Penanda tanggal pelaksanaan (mulai/berakhir atau rentang waktu) terdeteksi pada BAB I.',
                $evidence
            );
        }

        $msg = $dateCount === 1
            ? 'Baru terdeteksi satu penanda tanggal; pastikan tanggal mulai dan tanggal berakhir PKL dicantumkan.'
            : 'Tanggal mulai dan berakhir pelaksanaan PKL belum terdeteksi pada subbab Waktu dan Tempat.';

        return RuleEvaluationResult::finding(
            $msg,
            [
                $context->makeFinding(
                    rule: $rule,
                    message: $msg,
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-I',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Cantumkan tanggal mulai dan tanggal selesai PKL secara jelas (contoh: 1 Juli 2026 s.d. 30 September 2026).',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab1CompanyAndAddress(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-I', 'B', ['waktu', 'tempat']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-I tidak terdeteksi (ditangani STR-012).',
                ['source_type' => 'content_rubric']
            );
        }

        $companyMatches = $this->findMatchedKeywords($scope['text'], ['pt', 'cv', 'ud', 'kantor', 'dinas', 'instansi', 'perusahaan', 'toko', 'bengkel', 'rsud', 'puskesmas', 'bank', 'hotel', 'sekolah', 'badan', 'lembaga']);
        $addressMatches = $this->findMatchedKeywords($scope['text'], ['alamat', 'jl.', 'jl ', 'jalan', 'desa', 'kelurahan', 'kecamatan', 'kota', 'kabupaten', 'provinsi', 'rt', 'rw', 'no.', 'kode pos', 'komplek', 'gedung', 'ruko']);

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'company_indicators' => $companyMatches,
            'address_indicators' => $addressMatches,
        ];

        if ($companyMatches !== [] && $addressMatches !== []) {
            return RuleEvaluationResult::passed(
                'Indikator nama perusahaan/instansi dan alamat tempat PKL terdeteksi pada BAB I.',
                $evidence
            );
        }

        $missing = [];
        if ($companyMatches === []) {
            $missing[] = 'nama perusahaan/instansi';
        }
        if ($addressMatches === []) {
            $missing[] = 'alamat lengkap';
        }

        $msg = 'Unsur tempat PKL belum lengkap: '.implode(' dan ', $missing).' belum terdeteksi.';

        return RuleEvaluationResult::finding(
            $msg,
            [
                $context->makeFinding(
                    rule: $rule,
                    message: $msg,
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-I',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Cantumkan nama resmi instansi/perusahaan beserta alamat lokasi PKL.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab1Systematics(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-I', 'E', ['sistematika']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-I tidak terdeteksi (ditangani STR-012).',
                ['source_type' => 'content_rubric']
            );
        }

        $text = $scope['text'];
        $found = [];
        $missing = [];

        foreach (['I', 'II', 'III', 'IV'] as $roman) {
            if (preg_match('/\bBAB\s+'.$roman.'\b/iu', $text) === 1) {
                $found[] = "BAB {$roman}";
            } else {
                $missing[] = "BAB {$roman}";
            }
        }

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'chapters_found' => $found,
            'chapters_missing' => $missing,
        ];

        if ($missing === []) {
            return RuleEvaluationResult::passed(
                'Sistematika Penulisan memuat ringkasan seluruh bab utama (BAB I–IV).',
                $evidence
            );
        }

        $msg = 'Sistematika Penulisan belum mencantumkan ringkasan untuk: '.implode(', ', $missing).'.';

        return RuleEvaluationResult::finding(
            $msg,
            [
                $context->makeFinding(
                    rule: $rule,
                    message: $msg,
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-I',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Ringkas isi pokok masing-masing bab mulai dari BAB I hingga BAB IV.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab2HistoryNameYear(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-II', 'A', ['sejarah']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-II tidak terdeteksi (ditangani STR-013).',
                ['source_type' => 'content_rubric']
            );
        }

        $hasName = $this->findMatchedKeywords($scope['text'], ['pt', 'cv', 'ud', 'perusahaan', 'instansi', 'dinas', 'kantor', 'lembaga', 'badan', 'rsud', 'puskesmas', 'toko', 'bank']) !== [];
        $hasYear = preg_match('/\b(?:18|19|20)\d{2}\b/', $scope['text']) === 1
            || $this->findMatchedKeywords($scope['text'], ['berdiri', 'didirikan', 'sejak']) !== [];

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'has_company_indicator' => $hasName,
            'has_founding_year_indicator' => $hasYear,
            'factual_verification_required' => true,
        ];

        if ($hasName && $hasYear) {
            return RuleEvaluationResult::passed(
                'Indikator nama instansi dan tahun berdiri terdeteksi pada Sejarah Singkat (fakta tetap diverifikasi pembimbing).',
                $evidence
            );
        }

        if ($hasName && ! $hasYear) {
            return RuleEvaluationResult::needsHumanReview(
                'Nama/profil instansi terdeteksi, namun tahun berdiri belum ditemukan; verifikasi apakah datanya tersedia dari instansi.',
                $evidence
            );
        }

        return RuleEvaluationResult::finding(
            'Nama instansi dan informasi awal berdirinya belum terdeteksi pada Sejarah Singkat.',
            [
                $context->makeFinding(
                    rule: $rule,
                    message: 'Lengkapi Sejarah Singkat dengan nama instansi dan tahun berdiri (bila data tersedia).',
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-II',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Sertakan nama resmi instansi serta waktu berdirinya berdasarkan profil instansi.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab2LocationAndProfile(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-II', 'A', ['sejarah']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-II tidak terdeteksi (ditangani STR-013).',
                ['source_type' => 'content_rubric']
            );
        }

        $locationMatches = $this->findMatchedKeywords($scope['text'], ['lokasi', 'beralamat', 'alamat', 'jalan', 'jl.', 'kota', 'kabupaten', 'kecamatan', 'desa', 'kelurahan', 'provinsi', 'bertempat']);
        $wordCount = $this->countWords($scope['text']);

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'location_indicators' => $locationMatches,
            'word_count' => $wordCount,
            'factual_verification_required' => true,
        ];

        if ($locationMatches !== [] && $wordCount >= 15) {
            return RuleEvaluationResult::passed(
                'Indikator lokasi dan gambaran umum instansi terdeteksi pada BAB II (fakta tetap diverifikasi pembimbing).',
                $evidence
            );
        }

        $msg = 'Uraian lokasi dan gambaran umum perusahaan pada Sejarah Singkat belum memadai.';

        return RuleEvaluationResult::finding(
            $msg,
            [
                $context->makeFinding(
                    rule: $rule,
                    message: $msg,
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-II',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Tambahkan lokasi/wilayah operasional beserta gambaran ringkas profil perusahaan.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab2VisionOrMission(InspectionRule $rule, InspectionRuleEvaluatorContext $context, string $kind): RuleEvaluationResult
    {
        $section = $context->structure->getSection('BAB-II');
        if ($section === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-II tidak terdeteksi (ditangani STR-013).',
                ['source_type' => 'content_rubric']
            );
        }

        $combinedSub = $this->findSubsectionByTitle($context, 'BAB-II', ['visi', 'misi']);
        $specificSub = $this->findSubsectionByTitle($context, 'BAB-II', [$kind]);
        $splitDetected = $this->hasSplitVisiMisiSubsections($context);

        $scope = $this->resolveScope($context, 'BAB-II', 'B', ['visi', 'misi', $kind]);
        if ($specificSub !== null && count($this->subsectionBlocks($specificSub)) > 0) {
            $scopeText = $this->concatBlocksText($this->subsectionBlocks($specificSub));
            $firstBlock = $this->subsectionBlocks($specificSub)[0];
            $scopeUsed = 'matched_subsection_'.$specificSub['letter'];
            $subCode = $specificSub['code'];
        } else {
            $scopeText = $scope['text'] ?? '';
            $firstBlock = $scope['first_block'] ?? null;
            $scopeUsed = $scope['scope_used'] ?? 'chapter_fallback';
            $subCode = $scope['subsection_code'] ?? ($combinedSub['code'] ?? null);
        }

        $hasKeyword = preg_match('/\b'.$kind.'\b/iu', $scopeText) === 1
            || ($specificSub !== null && stripos($specificSub['title'], $kind) !== false);
        $wordCount = $this->countWords($scopeText);

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scopeUsed,
            'keyword_detected' => $hasKeyword,
            'word_count' => $wordCount,
            'visi_misi_split_detected' => $splitDetected,
            'factual_verification_required' => true,
        ];

        if ($hasKeyword && $wordCount >= 5) {
            $msg = 'Uraian '.ucfirst($kind).' instansi terdeteksi pada BAB II (akurasi terbaru tetap diverifikasi pembimbing).';
            if ($splitDetected) {
                $msg .= ' Catatan struktur: Visi dan Misi disarankan digabung pada satu subbab B sesuai aturan aplikasi.';
            }

            return RuleEvaluationResult::passed($msg, $evidence);
        }

        $msg = 'Uraian '.ucfirst($kind).' instansi belum terdeteksi memadai pada subbab B. Visi dan Misi.';

        return RuleEvaluationResult::finding(
            $msg,
            [
                $context->makeFinding(
                    rule: $rule,
                    message: $msg,
                    evidence: $evidence,
                    block: $firstBlock,
                    sectionCode: 'BAB-II',
                    subsectionCode: $subCode,
                    suggestion: 'Cantumkan '.ucfirst($kind).' resmi terbaru instansi di bawah subbab B. Visi dan Misi.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab2OrgChart(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-II', 'C', ['struktur organisasi', 'struktur', 'organisasi'], includeMedia: true);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-II tidak terdeteksi (ditangani STR-013).',
                ['source_type' => 'content_rubric']
            );
        }

        $imageCount = 0;
        $tableCount = 0;
        foreach ($scope['blocks'] as $block) {
            if ($block['block_type'] === DocumentBlockType::Image->value) {
                $imageCount++;
            } elseif ($block['block_type'] === DocumentBlockType::Table->value) {
                $tableCount++;
            }
        }

        $textMatches = $this->findMatchedKeywords($scope['text'], ['struktur organisasi', 'bagan', 'direktur', 'manajer', 'kepala', 'divisi', 'bagian']);

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'images_found' => $imageCount,
            'tables_found' => $tableCount,
            'text_indicators' => $textMatches,
            'factual_verification_required' => true,
        ];

        if ($imageCount > 0 || $tableCount > 0) {
            return RuleEvaluationResult::passed(
                "Bagan/struktur organisasi terdeteksi (gambar: {$imageCount}, tabel: {$tableCount}). Keterbacaan dan keakuratan tetap diverifikasi pembimbing.",
                $evidence
            );
        }

        if ($textMatches !== []) {
            return RuleEvaluationResult::needsHumanReview(
                'Ditemukan teks terkait struktur organisasi, namun belum ada gambar/tabel bagan yang terdeteksi.',
                $evidence
            );
        }

        return RuleEvaluationResult::finding(
            'Struktur atau bagan organisasi belum terdeteksi pada BAB II.',
            [
                $context->makeFinding(
                    rule: $rule,
                    message: 'Tambahkan bagan/struktur organisasi instansi pada subbab C.',
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-II',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Sisipkan gambar atau tabel bagan struktur organisasi perusahaan yang jelas.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab2OrgNamesRoles(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-II', 'C', ['struktur organisasi', 'struktur', 'organisasi'], includeMedia: true);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-II tidak terdeteksi (ditangani STR-013).',
                ['source_type' => 'content_rubric']
            );
        }

        $roleMatches = $this->findMatchedKeywords($scope['text'], ['direktur', 'pimpinan', 'manajer', 'manager', 'kepala', 'ketua', 'wakil', 'sekretaris', 'bendahara', 'supervisor', 'koordinator', 'staff', 'staf', 'karyawan', 'teknisi', 'admin', 'divisi', 'bagian', 'hrd', 'keuangan', 'operasional', 'jabatan', 'tugas']);
        $hasNameLike = preg_match('/\b(?:[A-Z][a-z]+(?:\s+[A-Z][a-z]+)+|Bapak\s+[A-Z]|Ibu\s+[A-Z]|S\.Pd|S\.T\.?|S\.Kom|S\.E\.?|M\.M\.?)\b/u', $scope['text']) === 1;
        $hasImage = false;
        foreach ($scope['blocks'] as $block) {
            if ($block['block_type'] === DocumentBlockType::Image->value) {
                $hasImage = true;
                break;
            }
        }

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'role_indicators' => $roleMatches,
            'has_name_pattern' => $hasNameLike,
            'has_image_chart' => $hasImage,
            'factual_verification_required' => true,
        ];

        if ($roleMatches !== [] && $hasNameLike) {
            return RuleEvaluationResult::passed(
                'Indikator nama dan jabatan terdeteksi pada penjelasan Struktur Organisasi (kebenaran fakta tetap diverifikasi pembimbing).',
                $evidence
            );
        }

        if ($roleMatches !== [] || $hasImage) {
            return RuleEvaluationResult::needsHumanReview(
                'Jabatan atau gambar bagan terdeteksi, tetapi pasangan nama dan jabatan dalam teks perlu dicek pembimbing.',
                $evidence
            );
        }

        return RuleEvaluationResult::finding(
            'Penjelasan nama dan jabatan pada Struktur Organisasi belum terdeteksi.',
            [
                $context->makeFinding(
                    rule: $rule,
                    message: 'Cantumkan nama dan jabatan pejabat/staf pada uraian Struktur Organisasi.',
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-II',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Jelaskan susunan jabatan beserta nama pejabat terkait pada subbab Struktur Organisasi.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab2FiveR(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-II', 'D', ['tata tertib', 'disiplin', '5r']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-II tidak terdeteksi (ditangani STR-013).',
                ['source_type' => 'content_rubric']
            );
        }

        $elements = ['ringkas', 'rapi', 'resik', 'rawat', 'rajin'];
        $found = [];
        $missing = [];
        $lower = mb_strtolower($scope['text'], 'UTF-8');

        foreach ($elements as $item) {
            if (preg_match('/\b'.$item.'\b/iu', $lower) === 1) {
                $found[] = ucfirst($item);
            } else {
                $missing[] = ucfirst($item);
            }
        }

        $has5rMention = preg_match('/\b5\s?[rs]\b/iu', $lower) === 1;

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'has_5r_term' => $has5rMention,
            'elements_found' => $found,
            'elements_missing' => $missing,
        ];

        if ($missing === []) {
            return RuleEvaluationResult::passed(
                'Kelima unsur budaya 5R (Ringkas, Rapi, Resik, Rawat, Rajin) terdeteksi pada BAB II.',
                $evidence
            );
        }

        $msg = $found === []
            ? 'Budaya 5R (Ringkas, Rapi, Resik, Rawat, Rajin) belum terdeteksi pada Tata Tertib.'
            : 'Unsur budaya 5R belum lengkap; belum terdeteksi: '.implode(', ', $missing).'.';

        return RuleEvaluationResult::finding(
            $msg,
            [
                $context->makeFinding(
                    rule: $rule,
                    message: $msg,
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-II',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Cantumkan penjelasan budaya kerja 5R secara lengkap: Ringkas, Rapi, Resik, Rawat, dan Rajin.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab3TheoryPresence(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-III', 'A', ['landasan teori', 'teori', 'pengertian']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-III tidak terdeteksi (ditangani STR-014).',
                ['source_type' => 'content_rubric']
            );
        }

        $wordCount = $this->countWords($scope['text']);
        $hasTheoryKeyword = $this->findMatchedKeywords($scope['text'], ['landasan teori', 'teori', 'pengertian', 'definisi', 'adalah', 'merupakan', 'konsep', 'fungsi', 'menurut']) !== [];

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'word_count' => $wordCount,
            'has_theory_keyword' => $hasTheoryKeyword,
        ];

        if ($wordCount >= 15 && $hasTheoryKeyword) {
            return RuleEvaluationResult::passed(
                'Uraian Landasan Teori terdeteksi pada BAB III.',
                $evidence
            );
        }

        $msg = 'Uraian Landasan Teori pada BAB III belum tersedia atau masih terlalu singkat.';

        return RuleEvaluationResult::finding(
            $msg,
            [
                $context->makeFinding(
                    rule: $rule,
                    message: $msg,
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-III',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Tambahkan subbab A. Landasan Teori yang menjelaskan konsep atau istilah dasar sesuai topik laporan.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab3TheoryTitleMatch(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-III', 'A', ['landasan teori', 'teori', 'pengertian']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-III tidak terdeteksi (ditangani STR-014).',
                ['source_type' => 'content_rubric']
            );
        }

        $titleKeywords = $this->extractReportTitleKeywords($rule, $context);
        if ($titleKeywords === []) {
            return RuleEvaluationResult::needsHumanReview(
                'Judul laporan tidak dapat diekstrak secara pasti; kesesuaian istilah pada Landasan Teori perlu ditinjau pembimbing.',
                ['source_type' => 'content_rubric', 'title_keywords' => []]
            );
        }

        $matched = $this->findMatchedKeywords($scope['text'], $titleKeywords);
        $ratio = count($matched) / count($titleKeywords);

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'title_keywords' => $titleKeywords,
            'matched_keywords' => $matched,
            'overlap_ratio' => round($ratio, 2),
        ];

        if (count($matched) >= 2 || $ratio >= 0.4) {
            return RuleEvaluationResult::passed(
                'Istilah pada Landasan Teori memuat kata kunci yang sesuai dengan judul laporan.',
                $evidence
            );
        }

        if (count($matched) === 1) {
            return RuleEvaluationResult::needsHumanReview(
                'Hanya satu kata kunci judul yang terdeteksi di Landasan Teori; mohon verifikasi kecukupan materinya.',
                $evidence
            );
        }

        return RuleEvaluationResult::finding(
            'Kata kunci utama dari judul laporan belum terdeteksi pada Landasan Teori.',
            [
                $context->makeFinding(
                    rule: $rule,
                    message: 'Pastikan Landasan Teori membahas istilah/teori yang terkait langsung dengan judul laporan.',
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-III',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Tambahkan definisi/konsep teori untuk kata kunci utama pada judul: '.implode(', ', array_slice($titleKeywords, 0, 5)).'.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab3SequentialSteps(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-III', 'B', ['langkah', 'skema', 'proses', 'pelaksanaan', 'prosedur']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-III tidak terdeteksi (ditangani STR-014).',
                ['source_type' => 'content_rubric']
            );
        }

        $markers = $this->findMatchedKeywords($scope['text'], ['pertama', 'kedua', 'ketiga', 'selanjutnya', 'kemudian', 'lalu', 'setelah itu', 'berikutnya', 'terakhir', 'tahap', 'langkah', 'proses', 'skema', 'alur', 'prosedur']);
        $numberedLines = preg_match_all('/(?:^|\n)\s*\d+[.)]\s+\S+/u', $scope['text'], $m);
        $numberedCount = is_int($numberedLines) ? $numberedLines : 0;

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'sequential_markers' => $markers,
            'numbered_steps_count' => $numberedCount,
        ];

        if (count($markers) >= 2 || $numberedCount >= 2) {
            return RuleEvaluationResult::passed(
                'Tahapan pekerjaan berurutan terdeteksi pada subbab Langkah/Skema Kerja BAB III.',
                $evidence
            );
        }

        if (count($markers) === 1 || $numberedCount === 1) {
            return RuleEvaluationResult::needsHumanReview(
                'Hanya terdeteksi satu penanda urutan pekerjaan; pastikan tahapan kerja sudah tersusun lengkap.',
                $evidence
            );
        }

        return RuleEvaluationResult::finding(
            'Uraian tahapan atau langkah kerja berurutan belum terdeteksi pada BAB III.',
            [
                $context->makeFinding(
                    rule: $rule,
                    message: 'Tambahkan uraian langkah/skema kerja secara berurutan pada subbab B BAB III.',
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-III',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Jelaskan proses kerja secara berurutan (1, 2, 3 atau menggunakan kata penghubung urutan tahapan).',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab3TitleUnderHeading(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $section = $context->structure->getSection('BAB-III');
        if ($section === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-III tidak terdeteksi (ditangani STR-014).',
                ['source_type' => 'rule_engine']
            );
        }

        $headingText = trim((string) ($section['heading_text'] ?? ''));
        $stripped = trim((string) preg_replace('/^BAB\s+(?:III|3)\b[\s:.\-–—]*/iu', '', $headingText));
        $extraHeading = count($section['heading_blocks'] ?? []) > 1;

        $evidence = [
            'source_type' => 'rule_engine',
            'heading_text' => $headingText,
            'title_segment' => $stripped,
            'has_additional_heading_block' => $extraHeading,
        ];

        if ($stripped !== '' || $extraHeading) {
            return RuleEvaluationResult::passed(
                'Judul pembahasan di bawah penanda BAB III terdeteksi.',
                $evidence
            );
        }

        return RuleEvaluationResult::finding(
            'Judul pembahasan belum terdeteksi pada atau di bawah heading BAB III.',
            [
                $context->makeFinding(
                    rule: $rule,
                    message: 'Tambahkan judul pembahasan (mis. PEMBAHASAN) tepat di bawah BAB III.',
                    evidence: $evidence,
                    sectionCode: 'BAB-III',
                    suggestion: 'Lengkapi judul BAB III menjadi "BAB III PEMBAHASAN" atau tambahkan baris judul pembahasan di bawahnya.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab3TopicRelevance(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveChapterScope($context, 'BAB-III');
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-III tidak terdeteksi (ditangani STR-014).',
                ['source_type' => 'content_rubric']
            );
        }

        $titleKeywords = $this->extractReportTitleKeywords($rule, $context);
        $matched = $titleKeywords !== [] ? $this->findMatchedKeywords($scope['text'], $titleKeywords) : [];

        return RuleEvaluationResult::needsHumanReview(
            'Kesesuaian substansi pembahasan BAB III terhadap judul laporan perlu dikonfirmasi pembimbing.',
            [
                'source_type' => 'content_rubric',
                'title_keywords' => $titleKeywords,
                'matched_keywords' => $matched,
                'word_count' => $this->countWords($scope['text']),
                'note' => 'Tumpang tindih kata kunci hanya membantu peninjauan dan bukan penilaian relevansi penuh.',
            ]
        );
    }

    private function evaluateBab3MinPages(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveChapterScope($context, 'BAB-III');
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-III tidak terdeteksi (ditangani STR-014).',
                ['source_type' => 'rule_engine']
            );
        }

        $trustedPagination = ($this->params($rule)['trusted_pagination'] ?? false) === true;
        $minPages = max(1, (int) ($this->params($rule)['min_pages'] ?? 10));

        $pages = [];
        $allHavePageNumbers = $scope['blocks'] !== [];
        foreach ($scope['blocks'] as $block) {
            $page = $block['page_number'] ?? null;
            if (is_int($page) && $page > 0) {
                $pages[] = $page;
            } else {
                $allHavePageNumbers = false;
            }
        }

        $wordCount = $this->countWords($scope['text']);

        if ($trustedPagination && $allHavePageNumbers && $pages !== []) {
            $spanPages = (max($pages) - min($pages)) + 1;
            $evidence = [
                'source_type' => 'rule_engine',
                'trusted_pagination' => true,
                'start_page' => min($pages),
                'end_page' => max($pages),
                'page_span' => $spanPages,
                'min_pages_required' => $minPages,
                'word_count' => $wordCount,
            ];

            if ($spanPages >= $minPages) {
                return RuleEvaluationResult::passed(
                    "Jumlah halaman BAB III berdasarkan paginasi terverifikasi adalah {$spanPages} halaman (minimal {$minPages} halaman).",
                    $evidence
                );
            }

            return RuleEvaluationResult::finding(
                "Jumlah halaman BAB III terdeteksi {$spanPages} halaman (kurang dari syarat minimal {$minPages} halaman).",
                [
                    $context->makeFinding(
                        rule: $rule,
                        message: "BAB III baru mencakup {$spanPages} halaman; syarat minimal adalah {$minPages} halaman.",
                        evidence: $evidence,
                        sectionCode: 'BAB-III',
                        suggestion: "Perkaya rincian pembahasan, teori, langkah kerja, atau dokumentasi hingga mencapai minimal {$minPages} halaman.",
                    ),
                ],
                $evidence
            );
        }

        return RuleEvaluationResult::needsHumanReview(
            "Jumlah halaman BAB III (syarat minimal {$minPages} halaman) tidak dapat dipastikan dari file DOCX karena paginasi berbeda antarperangkat; mohon cek manual pada tampilan cetak/PDF.",
            [
                'source_type' => 'rule_engine',
                'trusted_pagination' => false,
                'min_pages_required' => $minPages,
                'word_count' => $wordCount,
                'blocks_with_page_number' => count($pages),
                'total_blocks_in_chapter' => count($scope['blocks']),
                'note' => 'Estimasi jumlah halaman dari teks tidak dipakai untuk vonis lulus/gagal karena gambar, tabel, dan tata letak Word memengaruhi hasil cetak.',
            ]
        );
    }

    private function evaluateBab4Summary(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-IV', 'A', ['kesimpulan', 'simpulan']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-IV tidak terdeteksi (ditangani STR-015).',
                ['source_type' => 'content_rubric']
            );
        }

        $wordCount = $this->countWords($scope['text']);
        $markers = $this->findMatchedKeywords($scope['text'], ['kesimpulan', 'simpulan', 'disimpulkan', 'dapat disimpulkan', 'secara umum', 'berdasarkan', 'selama pelaksanaan', 'berhasil']);

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'word_count' => $wordCount,
            'matched_indicators' => $markers,
        ];

        if (($wordCount >= 15 && $markers !== []) || $wordCount >= 25) {
            return RuleEvaluationResult::passed(
                'Uraian ringkasan/kesimpulan terdeteksi pada BAB IV.',
                $evidence
            );
        }

        return RuleEvaluationResult::finding(
            'Uraian Kesimpulan pada BAB IV belum tersedia atau masih terlalu singkat.',
            [
                $context->makeFinding(
                    rule: $rule,
                    message: 'Lengkapi subbab A. Kesimpulan dengan uraian ringkas laporan.',
                    evidence: $evidence,
                    block: $scope['first_block'],
                    sectionCode: 'BAB-IV',
                    subsectionCode: $scope['subsection_code'],
                    suggestion: 'Tulis ringkasan inti pelaksanaan PKL dan hasil pembahasan BAB III pada bagian Kesimpulan.',
                ),
            ],
            $evidence
        );
    }

    private function evaluateBab4ConclusionRefersBab3(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $conclusionScope = $this->resolveScope($context, 'BAB-IV', 'A', ['kesimpulan', 'simpulan']);
        if ($conclusionScope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-IV tidak terdeteksi (ditangani STR-015).',
                ['source_type' => 'content_rubric']
            );
        }

        $bab3Scope = $this->resolveChapterScope($context, 'BAB-III');
        $bab3Terms = $bab3Scope !== null ? $this->extractTopKeywords($bab3Scope['text'], 15) : [];
        $matched = $bab3Terms !== [] ? $this->findMatchedKeywords($conclusionScope['text'], $bab3Terms) : [];

        return RuleEvaluationResult::needsHumanReview(
            'Kesesuaian Kesimpulan BAB IV terhadap pembahasan BAB III perlu dikonfirmasi pembimbing.',
            [
                'source_type' => 'content_rubric',
                'bab3_top_keywords' => $bab3Terms,
                'matched_keywords' => $matched,
                'note' => 'Kecocokan kata kunci hanya menjadi petunjuk awal bagi pembimbing.',
            ]
        );
    }

    private function evaluateBab4NoCompanyPolicySuggestion(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $scope = $this->resolveScope($context, 'BAB-IV', 'B', ['saran']);
        if ($scope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-IV tidak terdeteksi (ditangani STR-015).',
                ['source_type' => 'content_rubric']
            );
        }

        $flaggedPhrases = $this->findMatchedKeywords($scope['text'], [
            'kebijakan perusahaan',
            'peraturan perusahaan',
            'regulasi',
            'mengubah peraturan',
            'ganti peraturan',
            'mengubah sop',
            'hapus aturan',
            'menaikkan gaji',
            'gaji karyawan',
            'jam kerja perusahaan',
            'sanksi perusahaan',
            'merombak struktur',
            'mengganti aturan',
        ]);

        $evidence = [
            'source_type' => 'content_rubric',
            'scope_used' => $scope['scope_used'],
            'flagged_policy_phrases' => $flaggedPhrases,
            'note' => 'Penilaian batasan etika saran memerlukan pertimbangan manusia.',
        ];

        $message = $flaggedPhrases !== []
            ? 'Terdeteksi frasa yang mungkin mengarah ke saran kebijakan/peraturan perusahaan ('.implode(', ', $flaggedPhrases).'); mohon ditinjau pembimbing.'
            : 'Tidak terdeteksi frasa kebijakan perusahaan eksplisit, namun kepantasan saran bagi instansi tetap perlu diverifikasi pembimbing.';

        return RuleEvaluationResult::needsHumanReview($message, $evidence);
    }

    private function evaluateBab4SuggestionRelevance(InspectionRule $rule, InspectionRuleEvaluatorContext $context): RuleEvaluationResult
    {
        $suggestionScope = $this->resolveScope($context, 'BAB-IV', 'B', ['saran']);
        if ($suggestionScope === null) {
            return RuleEvaluationResult::notApplicable(
                'Bagian BAB-IV tidak terdeteksi (ditangani STR-015).',
                ['source_type' => 'content_rubric']
            );
        }

        $bab3Scope = $this->resolveChapterScope($context, 'BAB-III');
        $bab3Terms = $bab3Scope !== null ? $this->extractTopKeywords($bab3Scope['text'], 15) : [];
        $matched = $bab3Terms !== [] ? $this->findMatchedKeywords($suggestionScope['text'], $bab3Terms) : [];

        return RuleEvaluationResult::needsHumanReview(
            'Relevansi saran BAB IV terhadap isi laporan PKL perlu diverifikasi pembimbing.',
            [
                'source_type' => 'content_rubric',
                'bab3_top_keywords' => $bab3Terms,
                'matched_keywords' => $matched,
                'note' => 'Daftar kata kunci hanya membantu peninjauan manusia.',
            ]
        );
    }

    /**
     * @param  list<string>  $titleKeywords
     * @return array{blocks: list<array<string, mixed>>, text: string, first_block: array<string, mixed>|null, subsection_code: ?string, scope_used: string}|null
     */
    private function resolveScope(
        InspectionRuleEvaluatorContext $context,
        string $sectionCode,
        string $preferredLetter,
        array $titleKeywords,
        bool $includeMedia = false,
    ): ?array {
        $section = $context->structure->getSection($sectionCode);
        if ($section === null) {
            return null;
        }

        $subsection = $this->findSubsectionByTitle($context, $sectionCode, $titleKeywords);
        if ($subsection !== null) {
            $blocks = $this->subsectionBlocks($subsection, $includeMedia);
            if ($blocks !== []) {
                return [
                    'blocks' => $blocks,
                    'text' => $this->concatBlocksText($blocks),
                    'first_block' => $blocks[0],
                    'subsection_code' => (string) ($subsection['code'] ?? null),
                    'scope_used' => 'subsection_title_match_'.($subsection['letter'] ?? ''),
                ];
            }
        }

        $preferred = $context->structure->getSubsection($sectionCode, $preferredLetter);
        if ($preferred !== null) {
            $blocks = $this->subsectionBlocks($preferred, $includeMedia);
            if ($blocks !== []) {
                return [
                    'blocks' => $blocks,
                    'text' => $this->concatBlocksText($blocks),
                    'first_block' => $blocks[0],
                    'subsection_code' => (string) ($preferred['code'] ?? null),
                    'scope_used' => 'subsection_letter_'.$preferredLetter,
                ];
            }
        }

        $chapterScope = $this->resolveChapterScope($context, $sectionCode, $includeMedia);
        if ($chapterScope === null) {
            return null;
        }

        $chapterScope['subsection_code'] = null;
        $chapterScope['scope_used'] = 'chapter_fallback';

        return $chapterScope;
    }

    /**
     * @return array{blocks: list<array<string, mixed>>, text: string, first_block: array<string, mixed>|null, subsection_code: ?string, scope_used: string}|null
     */
    private function resolveChapterScope(
        InspectionRuleEvaluatorContext $context,
        string $sectionCode,
        bool $includeMedia = false,
    ): ?array {
        $section = $context->structure->getSection($sectionCode);
        if ($section === null) {
            return null;
        }

        $skipOrders = [];
        foreach (['heading_block_order', 'title_block_order'] as $key) {
            if (isset($section[$key]) && is_int($section[$key])) {
                $skipOrders[$section[$key]] = true;
            }
        }
        foreach ($section['heading_blocks'] ?? [] as $hb) {
            $order = (int) ($hb['block_order'] ?? 0);
            if ($order > 0) {
                $skipOrders[$order] = true;
            }
        }

        $blocks = [];
        foreach ($section['blocks'] ?? [] as $block) {
            $order = (int) ($block['block_order'] ?? 0);
            if (isset($skipOrders[$order]) || $context->isTocBlock($block)) {
                continue;
            }

            $type = $block['block_type'];
            if ($type === DocumentBlockType::PageBreak->value || $type === DocumentBlockType::Heading->value) {
                continue;
            }

            if ($includeMedia && in_array($type, [DocumentBlockType::Image->value, DocumentBlockType::Table->value], true)) {
                $blocks[] = $block;
                continue;
            }

            if ($type === DocumentBlockType::Paragraph->value && trim((string) ($block['text_content'] ?? '')) !== '') {
                $blocks[] = $block;
            }
        }

        return [
            'blocks' => $blocks,
            'text' => $this->concatBlocksText($blocks),
            'first_block' => $blocks[0] ?? null,
            'subsection_code' => null,
            'scope_used' => 'chapter',
        ];
    }

    /**
     * @param  list<string>  $keywords
     * @return array<string, mixed>|null
     */
    private function findSubsectionByTitle(InspectionRuleEvaluatorContext $context, string $sectionCode, array $keywords): ?array
    {
        $section = $context->structure->getSection($sectionCode);
        if ($section === null) {
            return null;
        }

        foreach ($section['subsections'] ?? [] as $subsection) {
            $title = mb_strtolower((string) ($subsection['title'] ?? ''), 'UTF-8');
            foreach ($keywords as $keyword) {
                if ($title !== '' && str_contains($title, mb_strtolower($keyword, 'UTF-8'))) {
                    return $subsection;
                }
            }
        }

        return null;
    }

    private function hasSplitVisiMisiSubsections(InspectionRuleEvaluatorContext $context): bool
    {
        $section = $context->structure->getSection('BAB-II');
        if ($section === null) {
            return false;
        }

        $visiLetter = null;
        $misiLetter = null;
        foreach ($section['subsections'] ?? [] as $letter => $subsection) {
            $title = mb_strtolower((string) ($subsection['title'] ?? ''), 'UTF-8');
            if (str_contains($title, 'visi') && ! str_contains($title, 'misi')) {
                $visiLetter = $letter;
            } elseif (str_contains($title, 'misi') && ! str_contains($title, 'visi')) {
                $misiLetter = $letter;
            }
        }

        return $visiLetter !== null && $misiLetter !== null && $visiLetter !== $misiLetter;
    }

    /**
     * @param  array<string, mixed>  $subsection
     * @return list<array<string, mixed>>
     */
    private function subsectionBlocks(array $subsection, bool $includeMedia = false): array
    {
        $result = [];
        foreach ($subsection['blocks'] ?? [] as $block) {
            $type = $block['block_type'];
            if ($type === DocumentBlockType::PageBreak->value || $type === DocumentBlockType::Heading->value) {
                continue;
            }

            if ($includeMedia && in_array($type, [DocumentBlockType::Image->value, DocumentBlockType::Table->value], true)) {
                $result[] = $block;
                continue;
            }

            if ($type === DocumentBlockType::Paragraph->value && trim((string) ($block['text_content'] ?? '')) !== '') {
                $result[] = $block;
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function extractReportTitleKeywords(InspectionRule $rule, InspectionRuleEvaluatorContext $context): array
    {
        $overrideTitle = trim((string) ($this->params($rule)['report_title'] ?? ''));
        if ($overrideTitle !== '') {
            return $this->extractTopKeywords($overrideTitle, 10);
        }

        foreach (['COVER', 'HALAMAN-JUDUL'] as $sectionCode) {
            $section = $context->structure->getSection($sectionCode);
            if ($section === null) {
                continue;
            }

            $candidateLines = [];
            foreach ($section['blocks'] ?? [] as $block) {
                $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($block['text_content'] ?? '')));
                if ($text === '' || mb_strlen($text, 'UTF-8') < 10) {
                    continue;
                }

                $isBoilerplate = false;
                foreach (self::COVER_BOILERPLATE_PATTERNS as $pattern) {
                    if (preg_match($pattern, $text) === 1) {
                        $isBoilerplate = true;
                        break;
                    }
                }

                if (! $isBoilerplate) {
                    $candidateLines[] = $text;
                }
            }

            if ($candidateLines !== []) {
                return $this->extractTopKeywords(implode(' ', array_slice($candidateLines, 0, 3)), 10);
            }
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function extractTopKeywords(string $text, int $limit): array
    {
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text, 'UTF-8')) ?: [];
        $frequencies = [];

        foreach ($tokens as $token) {
            if (mb_strlen($token, 'UTF-8') < 4) {
                continue;
            }

            if (preg_match('/^\d+$/', $token) === 1) {
                continue;
            }

            if (in_array($token, self::STOPWORDS, true)) {
                continue;
            }

            $frequencies[$token] = ($frequencies[$token] ?? 0) + 1;
        }

        arsort($frequencies);

        return array_slice(array_keys($frequencies), 0, max(1, $limit));
    }

    /**
     * @param  list<string>  $keywords
     * @return list<string>
     */
    private function findMatchedKeywords(string $text, array $keywords): array
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $matched = [];

        foreach ($keywords as $keyword) {
            $needle = mb_strtolower(trim($keyword), 'UTF-8');
            if ($needle === '') {
                continue;
            }

            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/u', $lower) === 1) {
                $matched[] = $keyword;
            }
        }

        return array_values(array_unique($matched));
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    private function concatBlocksText(array $blocks): string
    {
        $parts = [];
        foreach ($blocks as $block) {
            $text = trim((string) ($block['text_content'] ?? ''));
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return implode("\n", $parts);
    }

    private function countWords(string $text): int
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return 0;
        }

        $parts = preg_split('/\s+/u', $trimmed);

        return is_array($parts) ? count(array_filter($parts, static fn (string $part): bool => $part !== '')) : 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function params(InspectionRule $rule): array
    {
        return is_array($rule->parameters) ? $rule->parameters : [];
    }

    /**
     * @param  list<string>  $default
     * @return list<string>
     */
    private function customIndicatorsOrDefault(InspectionRule $rule, array $default): array
    {
        $raw = $this->params($rule)['indicators'] ?? null;
        if (! is_array($raw) || $raw === []) {
            return $default;
        }

        $items = [];
        foreach ($raw as $item) {
            $value = trim((string) $item);
            if ($value !== '') {
                $items[] = $value;
            }
        }

        return $items !== [] ? $items : $default;
    }

    private function customMinMatchesOrDefault(InspectionRule $rule, int $default): int
    {
        $raw = $this->params($rule)['min_matches'] ?? null;
        if (is_int($raw) && $raw > 0) {
            return $raw;
        }

        return $default;
    }
}