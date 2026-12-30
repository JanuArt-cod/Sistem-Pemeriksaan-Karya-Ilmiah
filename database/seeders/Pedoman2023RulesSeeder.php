<?php

namespace Database\Seeders;

use App\Enums\InspectionRuleCategory;
use App\Enums\JuknisVersionStatus;
use App\Models\InspectionRule;
use App\Models\JuknisVersion;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class Pedoman2023RulesSeeder extends Seeder
{
    public const VERSION_NUMBER = 'PEDOMAN-2023-V1';

    public const SOURCE_FILENAME = 'PEDOMAN-LAPORAN-PRAKERIN-2023-SMK-BINA-INSAN-MANDIRI.pdf';

    public const STORAGE_DISK = 'private';

    public const DOCUMENT_PATH = 'juknis/'.self::SOURCE_FILENAME;

    public function run(): void
    {
        $validCategories = InspectionRuleCategory::values();
        $rules = $this->rules();

        foreach ($rules as $rule) {
            if (! in_array($rule['category'], $validCategories, true)) {
                throw new RuntimeException(
                    "Kategori '{$rule['category']}' pada aturan {$rule['rule_code']} tidak ada di InspectionRuleCategory."
                );
            }
        }

        $disk = Storage::disk(self::STORAGE_DISK);
        $hasPdf = $disk->exists(self::DOCUMENT_PATH);
        $fileSizeBytes = $hasPdf ? (int) $disk->size(self::DOCUMENT_PATH) : 0;
        $sha256 = $hasPdf
            ? (hash('sha256', (string) $disk->get(self::DOCUMENT_PATH)))
            : hash('sha256', 'PENDING-UPLOAD-'.self::VERSION_NUMBER);

        $uploaderId = User::query()->orderBy('id')->value('id');

        DB::transaction(function () use ($rules, $fileSizeBytes, $sha256, $uploaderId): void {
            /** @var JuknisVersion|null $version */
            $version = JuknisVersion::query()
                ->where('version_number', self::VERSION_NUMBER)
                ->first();

            if ($version !== null && ! $version->isEditable()) {
                $this->command?->warn(
                    'Versi '.self::VERSION_NUMBER.' sudah aktif/diarsipkan/dipakai pengajuan. Seeder tidak mengubah aturan yang sudah terkunci.'
                );

                return;
            }

            if ($version === null) {
                $version = JuknisVersion::query()->create([
                    'version_number' => self::VERSION_NUMBER,
                    'title' => 'Pedoman Penyusunan Laporan Praktik Kerja Lapang 2023 (OTKP & TKJ)',
                    'source_filename' => self::SOURCE_FILENAME,
                    'storage_disk' => self::STORAGE_DISK,
                    'document_path' => self::DOCUMENT_PATH,
                    'mime_type' => 'application/pdf',
                    'file_size_bytes' => $fileSizeBytes,
                    'sha256' => $sha256,
                    'status' => JuknisVersionStatus::Draft,
                    'notes' => 'Seeder aturan ril berdasarkan PEDOMAN-LAPORAN-PRAKERIN-2023-SMK-BINA-INSAN-MANDIRI.pdf. Standar nama font: "Times New Roman" (12 pt) dan BAB II subbab B menggabungkan Visi dan Misi.',
                    'uploaded_by' => $uploaderId,
                ]);
            } elseif ($fileSizeBytes > 0 && (int) $version->file_size_bytes === 0) {
                $version->update([
                    'file_size_bytes' => $fileSizeBytes,
                    'sha256' => $sha256,
                ]);
            }

            $sortOrder = 10;
            foreach ($rules as $rule) {
                InspectionRule::query()->updateOrCreate(
                    [
                        'juknis_version_id' => $version->getKey(),
                        'rule_code' => $rule['rule_code'],
                    ],
                    [
                        'title' => $rule['title'],
                        'category' => $rule['category'],
                        'check_method' => $rule['check_method'],
                        'target_section' => $rule['target_section'],
                        'rule_definition' => $rule['rule_definition'],
                        'parameters' => $rule['parameters'],
                        'failure_message' => $rule['failure_message'],
                        'suggestion_template' => $rule['suggestion_template'],
                        'severity' => $rule['severity'],
                        'is_enabled' => true,
                        'sort_order' => $sortOrder,
                    ]
                );

                $sortOrder += 10;
            }

            $this->command?->info(
                'Berhasil menyiapkan '.self::VERSION_NUMBER.' (status: draft) dengan '.count($rules).' aturan pemeriksaan.'
            );
        });

        if (! $hasPdf) {
            $this->command?->warn(
                'File PDF belum ditemukan di storage/app/private/'.self::DOCUMENT_PATH.'. Unggah PDF asli lewat tombol Edit pada versi draft atau salin file tersebut lalu jalankan ulang seeder sebelum mengaktifkan versi.'
            );
        }
    }

    /**
     * Daftar 104 aturan ril sesuai pedoman PKL 2023 SMK Bina Insan Mandiri.
     *
     * @return list<array{
     *     rule_code: string,
     *     title: string,
     *     category: string,
     *     check_method: string,
     *     target_section: string|null,
     *     rule_definition: string,
     *     parameters: array<string, mixed>|null,
     *     failure_message: string,
     *     suggestion_template: string,
     *     severity: string
     * }>
     */
    private function rules(): array
    {
        return [
            // =========================================================
            // A. FORMAT DOKUMEN (FMT-001 s.d. FMT-013) — 13 aturan
            // =========================================================
            $this->rule(
                'FMT-001', 'Ukuran Kertas A4', 'format', 'docx_property', 'SELURUH-DOKUMEN',
                'Ukuran halaman seluruh section dokumen harus A4 (210 × 297 mm).',
                ['property' => 'page_size', 'expected' => 'A4', 'width_mm' => 210, 'height_mm' => 297],
                'Ukuran kertas pada satu atau lebih section belum menggunakan A4 (210 × 297 mm).',
                'Atur Page Setup → Size menjadi A4 (210 × 297 mm) pada seluruh section dokumen.',
                'high'
            ),
            $this->rule(
                'FMT-002', 'Jenis Font Times New Roman', 'format', 'docx_property', 'SELURUH-DOKUMEN',
                'Seluruh teks laporan menggunakan jenis font "Times New Roman" secara konsisten.',
                ['property' => 'font_name', 'expected' => 'Times New Roman', 'literal_match' => true],
                'Jenis font yang terdeteksi pada dokumen belum sesuai ketentuan pedoman ("Times New Roman").',
                'Ubah jenis font seluruh teks menjadi "Times New Roman" secara konsisten.',
                'high'
            ),
            $this->rule(
                'FMT-003', 'Ukuran Font Isi 12 pt', 'format', 'docx_property', 'ISI-LAPORAN',
                'Teks isi laporan menggunakan ukuran font 12 pt (judul cover diatur terpisah oleh COV-007).',
                ['property' => 'font_size_pt', 'expected' => 12, 'exclude_sections' => ['COVER']],
                'Terdapat paragraf isi laporan yang tidak menggunakan ukuran font 12 pt.',
                'Ubah ukuran font teks isi laporan menjadi 12 pt secara konsisten.',
                'high'
            ),
            $this->rule(
                'FMT-004', 'Margin Atas 4 cm', 'format', 'docx_property', 'SELURUH-DOKUMEN',
                'Margin atas setiap section dokumen adalah 4 cm.',
                ['property' => 'margin_top_cm', 'expected' => 4],
                'Margin atas pada satu atau lebih section belum 4 cm.',
                'Atur Page Setup → Margins → Top menjadi 4 cm untuk seluruh section.',
                'high'
            ),
            $this->rule(
                'FMT-005', 'Margin Kiri 4 cm', 'format', 'docx_property', 'SELURUH-DOKUMEN',
                'Margin kiri setiap section dokumen adalah 4 cm.',
                ['property' => 'margin_left_cm', 'expected' => 4],
                'Margin kiri pada satu atau lebih section belum 4 cm.',
                'Atur Page Setup → Margins → Left menjadi 4 cm untuk seluruh section.',
                'high'
            ),
            $this->rule(
                'FMT-006', 'Margin Bawah 3 cm', 'format', 'docx_property', 'SELURUH-DOKUMEN',
                'Margin bawah setiap section dokumen adalah 3 cm.',
                ['property' => 'margin_bottom_cm', 'expected' => 3],
                'Margin bawah pada satu atau lebih section belum 3 cm.',
                'Atur Page Setup → Margins → Bottom menjadi 3 cm untuk seluruh section.',
                'high'
            ),
            $this->rule(
                'FMT-007', 'Margin Kanan 3 cm', 'format', 'docx_property', 'SELURUH-DOKUMEN',
                'Margin kanan setiap section dokumen adalah 3 cm.',
                ['property' => 'margin_right_cm', 'expected' => 3],
                'Margin kanan pada satu atau lebih section belum 3 cm.',
                'Atur Page Setup → Margins → Right menjadi 3 cm untuk seluruh section.',
                'high'
            ),
            $this->rule(
                'FMT-008', 'Spasi Baris Isi 1,5', 'format', 'docx_property', 'ISI-LAPORAN',
                'Spasi baris isi laporan adalah 1,5. Nama BAB dan judul tabel/gambar lebih dari dua baris diperbolehkan menggunakan spasi tunggal (single).',
                ['property' => 'line_spacing', 'expected' => 1.5, 'allow_single_for' => ['bab_heading_gt_2_lines', 'caption_gt_2_lines']],
                'Spasi baris pada paragraf isi belum menggunakan 1,5.',
                'Ubah Line Spacing paragraf isi menjadi 1,5 lines (spasi 1 hanya untuk judul BAB/tabel/gambar lebih dari 2 baris atau kutipan panjang).',
                'medium'
            ),
            $this->rule(
                'FMT-009', 'Indentasi Awal Paragraf (First Line)', 'format', 'docx_property', 'ISI-LAPORAN',
                'Awal paragraf dimulai pada ketukan keenam menggunakan pengaturan First Line indent.',
                ['property' => 'first_line_indent', 'expected_description' => 'ketukan keenam / first line indent'],
                'Indentasi awal paragraf (First Line) belum terpasang atau tidak konsisten.',
                'Gunakan pengaturan Paragraph → Indentation → Special: First line secara konsisten, bukan spasi manual.',
                'medium'
            ),
            $this->rule(
                'FMT-010', 'Format Judul BAB (Kapital Penuh, Bold, Center)', 'format', 'docx_property', 'JUDUL-BAB',
                'Judul BAB ditulis dengan huruf kapital penuh, cetak tebal (bold), dan rata tengah (center).',
                ['property' => 'bab_heading', 'uppercase' => true, 'bold' => true, 'alignment' => 'center'],
                'Format judul BAB belum memenuhi ketentuan kapital penuh, bold, dan rata tengah.',
                'Ubah judul BAB menjadi huruf kapital penuh, cetak tebal (Bold), dan perataan tengah (Center).',
                'high'
            ),
            $this->rule(
                'FMT-011', 'Format Judul Subbab (Kapitalisasi, Bold, Left)', 'format', 'docx_property', 'SUBBAB',
                'Judul subbab menggunakan kapitalisasi yang benar, cetak tebal (bold), dan rata kiri (left).',
                ['property' => 'subsection_heading', 'bold' => true, 'alignment' => 'left'],
                'Format judul subbab belum memenuhi ketentuan kapitalisasi, bold, dan rata kiri.',
                'Terapkan huruf tebal (Bold), perataan kiri (Left), dan kapitalisasi sesuai pedoman pada judul subbab.',
                'medium'
            ),
            $this->rule(
                'FMT-012', 'Cover Hard Cover Sesuai Jurusan (Cek Fisik)', 'format', 'manual', 'COVER',
                'Jilid menggunakan hard cover berwarna hijau tosca untuk OTKP dan kuning untuk TKJ. Tidak dapat diverifikasi dari file DOCX.',
                ['checklist' => 'Pastikan cetak fisik memakai hard cover: hijau tosca (OTKP) atau kuning (TKJ).'],
                'Ketentuan hard cover dan warna sampul fisik perlu diverifikasi secara manual.',
                'Saat pengumpulan cetak, pastikan hard cover berwarna hijau tosca untuk OTKP atau kuning untuk TKJ.',
                'info'
            ),
            $this->rule(
                'FMT-013', 'Kertas Fisik HVS Putih 70/80 Gram (Cek Fisik)', 'format', 'manual', 'SELURUH-DOKUMEN',
                'Laporan dicetak di kertas HVS putih 70/80 gram. Berat dan warna kertas fisik tidak tersimpan di file DOCX.',
                ['checklist' => 'Pastikan cetakan menggunakan kertas HVS putih 70 atau 80 gram.'],
                'Ketentuan jenis dan berat kertas HVS putih 70/80 gram perlu diverifikasi secara manual.',
                'Gunakan kertas HVS putih A4 70/80 gram saat pencetakan laporan.',
                'info'
            ),

            // =========================================================
            // B. STRUKTUR LAPORAN (STR-001 s.d. STR-017) — 17 aturan
            // =========================================================
            $this->rule('STR-001', 'Keberadaan Sampul / Cover', 'structure', 'text_pattern', 'COVER', 'Laporan wajib memiliki halaman sampul (cover) depan.', ['section' => 'COVER'], 'Bagian Sampul/Cover belum ditemukan pada dokumen.', 'Tambahkan halaman sampul depan sesuai contoh pedoman.', 'high'),
            $this->rule('STR-002', 'Keberadaan Halaman Judul', 'structure', 'text_pattern', 'HALAMAN-JUDUL', 'Laporan wajib memiliki halaman judul (cover dalam).', ['section' => 'HALAMAN-JUDUL'], 'Halaman Judul belum ditemukan.', 'Tambahkan halaman judul (cover dalam) setelah sampul depan.', 'high'),
            $this->rule('STR-003', 'Keberadaan Halaman Persetujuan', 'structure', 'text_pattern', 'LEMBAR-PERSETUJUAN', 'Laporan wajib memiliki lembar persetujuan pembimbing dan kaprog.', ['section' => 'LEMBAR-PERSETUJUAN'], 'Halaman Persetujuan belum ditemukan.', 'Tambahkan lembar persetujuan sesuai format pedoman.', 'high'),
            $this->rule('STR-004', 'Keberadaan Halaman Pengesahan', 'structure', 'text_pattern', 'LEMBAR-PENGESAHAN', 'Laporan wajib memiliki lembar pengesahan penguji dan kepala sekolah.', ['section' => 'LEMBAR-PENGESAHAN'], 'Halaman Pengesahan belum ditemukan.', 'Tambahkan lembar pengesahan sesuai format pedoman.', 'high'),
            $this->rule('STR-005', 'Keberadaan Riwayat Hidup', 'structure', 'text_pattern', 'RIWAYAT-HIDUP', 'Laporan wajib memuat bagian Riwayat Hidup penulis.', ['section' => 'RIWAYAT-HIDUP'], 'Bagian Riwayat Hidup belum ditemukan.', 'Tambahkan bagian Riwayat Hidup lengkap dengan biodata, riwayat pendidikan, dan foto 3×4.', 'medium'),
            $this->rule('STR-006', 'Keberadaan Identitas Sekolah', 'structure', 'text_pattern', 'IDENTITAS-SEKOLAH', 'Laporan wajib memuat halaman Identitas Sekolah.', ['section' => 'IDENTITAS-SEKOLAH'], 'Bagian Identitas Sekolah belum ditemukan.', 'Tambahkan halaman Identitas Sekolah lengkap sesuai pedoman.', 'medium'),
            $this->rule('STR-007', 'Keberadaan Identitas Tempat PKL', 'structure', 'text_pattern', 'IDENTITAS-TEMPAT-PKL', 'Laporan wajib memuat halaman Identitas Tempat PKL/Instansi.', ['section' => 'IDENTITAS-TEMPAT-PKL'], 'Bagian Identitas Tempat PKL belum ditemukan.', 'Tambahkan halaman Identitas Tempat PKL sesuai data resmi perusahaan/instansi.', 'medium'),
            $this->rule('STR-008', 'Keberadaan Kata Pengantar', 'structure', 'text_pattern', 'KATA-PENGANTAR', 'Laporan wajib memiliki bagian Kata Pengantar.', ['section' => 'KATA-PENGANTAR'], 'Bagian Kata Pengantar belum ditemukan.', 'Tambahkan Kata Pengantar yang memuat tujuan, manfaat, penutup, tempat, dan tanggal.', 'medium'),
            $this->rule('STR-009', 'Keberadaan Daftar Gambar', 'structure', 'text_pattern', 'DAFTAR-GAMBAR', 'Laporan memuat Daftar Gambar berurutan sesuai dokumen.', ['section' => 'DAFTAR-GAMBAR'], 'Bagian Daftar Gambar belum ditemukan.', 'Tambahkan Daftar Gambar beserta nomor halaman yang sesuai (bila laporan memuat gambar).', 'medium'),
            $this->rule('STR-010', 'Keberadaan Daftar Tabel', 'structure', 'text_pattern', 'DAFTAR-TABEL', 'Laporan memuat Daftar Tabel berurutan sesuai dokumen.', ['section' => 'DAFTAR-TABEL'], 'Bagian Daftar Tabel belum ditemukan.', 'Tambahkan Daftar Tabel beserta nomor halaman yang sesuai (bila laporan memuat tabel).', 'medium'),
            $this->rule('STR-011', 'Keberadaan Daftar Isi', 'structure', 'text_pattern', 'DAFTAR-ISI', 'Laporan wajib memiliki Daftar Isi.', ['section' => 'DAFTAR-ISI'], 'Bagian Daftar Isi belum ditemukan.', 'Tambahkan Daftar Isi yang memuat seluruh bagian dan nomor halaman secara akurat.', 'high'),
            $this->rule('STR-012', 'Keberadaan BAB I Pendahuluan', 'structure', 'text_pattern', 'BAB-I', 'Laporan wajib memiliki BAB I Pendahuluan.', ['section' => 'BAB-I'], 'BAB I Pendahuluan belum ditemukan.', 'Tambahkan BAB I PENDAHULUAN beserta subbab A–E.', 'high'),
            $this->rule('STR-013', 'Keberadaan BAB II Gambaran Umum Instansi', 'structure', 'text_pattern', 'BAB-II', 'Laporan wajib memiliki BAB II Gambaran Umum Instansi.', ['section' => 'BAB-II'], 'BAB II Gambaran Umum Instansi belum ditemukan.', 'Tambahkan BAB II dengan susunan A. Sejarah Singkat, B. Visi dan Misi, C. Struktur Organisasi, D. Tata Tertib dan Disiplin Kerja.', 'high'),
            $this->rule('STR-014', 'Keberadaan BAB III Pembahasan', 'structure', 'text_pattern', 'BAB-III', 'Laporan wajib memiliki BAB III Pembahasan.', ['section' => 'BAB-III'], 'BAB III Pembahasan belum ditemukan.', 'Tambahkan BAB III dengan subbab A–D sesuai kerangka pedoman.', 'high'),
            $this->rule('STR-015', 'Keberadaan BAB IV Penutup', 'structure', 'text_pattern', 'BAB-IV', 'Laporan wajib memiliki BAB IV Penutup.', ['section' => 'BAB-IV'], 'BAB IV Penutup belum ditemukan.', 'Tambahkan BAB IV PENUTUP berisi Kesimpulan dan Saran.', 'high'),
            $this->rule('STR-016', 'Keberadaan Daftar Pustaka', 'structure', 'text_pattern', 'DAFTAR-PUSTAKA', 'Laporan wajib memiliki Daftar Pustaka.', ['section' => 'DAFTAR-PUSTAKA'], 'Bagian Daftar Pustaka belum ditemukan.', 'Tambahkan Daftar Pustaka yang disusun alfabetis sesuai pedoman.', 'high'),
            $this->rule('STR-017', 'Keberadaan Lampiran', 'structure', 'text_pattern', 'LAMPIRAN', 'Laporan wajib memuat bagian Lampiran.', ['section' => 'LAMPIRAN'], 'Bagian Lampiran belum ditemukan.', 'Tambahkan bagian Lampiran berisi jurnal PKL, skema, dokumen, atau foto kegiatan.', 'medium'),

            // =========================================================
            // C. COVER, HALAMAN JUDUL & ADMINISTRASI (COV-001..009, ADM-001..006) — 15 aturan
            // =========================================================
            $this->rule('COV-001', 'Judul Laporan pada Cover', 'structure', 'text_pattern', 'COVER', 'Halaman cover harus memuat judul laporan PKL.', ['element' => 'title'], 'Judul laporan pada halaman cover belum terdeteksi.', 'Tuliskan judul laporan PKL secara lengkap dan jelas pada cover.', 'high'),
            $this->rule('COV-002', 'Tulisan "LAPORAN PKL" pada Cover', 'structure', 'text_pattern', 'COVER', 'Halaman cover wajib memuat tulisan "LAPORAN PKL".', ['keywords' => ['LAPORAN PKL']], 'Tulisan "LAPORAN PKL" belum ditemukan pada halaman cover.', 'Tambahkan tulisan "LAPORAN PKL" sesuai tata letak contoh cover pada pedoman.', 'high'),
            $this->rule('COV-003', 'Alasan Pengajuan Laporan pada Cover', 'structure', 'rubric', 'COVER', 'Cover mencantumkan alasan pengajuan laporan (contoh: disusun sebagai salah satu syarat/tugas akhir pelaksanaan PKL).', ['indicators' => ['diajukan', 'syarat', 'tugas akhir', 'praktik kerja']], 'Kalimat alasan pengajuan laporan pada cover belum ditemukan.', 'Tambahkan keterangan tujuan/alasan pengajuan laporan di bawah judul sesuai contoh pedoman.', 'medium'),
            $this->rule('COV-004', 'Nama Penyusun dan NIS pada Cover', 'structure', 'docx_property', 'COVER', 'Cover memuat nama penyusun dan NIS dengan huruf kapital penuh serta ukuran font 12 pt.', ['uppercase' => true, 'font_size_pt' => 12, 'elements' => ['nama', 'nis']], 'Nama penyusun dan/atau NIS pada cover belum lengkap atau belum sesuai format huruf kapital/ukuran 12 pt.', 'Pastikan nama lengkap penulis dan NIS tertulis dengan huruf kapital penuh dan ukuran font 12 pt.', 'high'),
            $this->rule('COV-005', 'Logo Sekolah pada Cover', 'structure', 'docx_property', 'COVER', 'Cover memuat gambar logo sekolah (keaslian logo tetap diverifikasi secara manual).', ['requires_image' => true], 'Gambar logo sekolah belum terdeteksi pada halaman cover.', 'Sisipkan logo resmi SMK Bina Insan Mandiri pada halaman cover sesuai contoh pedoman.', 'medium'),
            $this->rule('COV-006', 'Kompetensi Keahlian, Sekolah, Kota, Tahun', 'structure', 'text_pattern', 'COVER', 'Cover memuat kompetensi keahlian, nama sekolah, kota, dan tahun penyusunan.', ['elements' => ['kompetensi_keahlian', 'smk_bina_insan_mandiri', 'kota', 'tahun']], 'Identitas kompetensi keahlian, nama sekolah, kota, atau tahun pada cover belum lengkap.', 'Lengkapi bagian bawah cover dengan kompetensi keahlian, SMK Bina Insan Mandiri, kota, dan tahun.', 'high'),
            $this->rule('COV-007', 'Ukuran Font Judul Cover 14 pt', 'format', 'docx_property', 'COVER', 'Judul laporan pada cover menggunakan ukuran font 14 pt sesuai pedoman halaman 5.', ['property' => 'cover_title_font_size_pt', 'expected' => 14], 'Ukuran font judul pada halaman cover belum 14 pt.', 'Atur ukuran font judul laporan pada cover menjadi 14 pt.', 'medium'),
            $this->rule('COV-008', 'Penomoran Halaman Judul Romawi i', 'format', 'docx_property', 'HALAMAN-JUDUL', 'Cover depan tidak diberi nomor halaman; halaman judul diberi angka Romawi kecil "i" di tengah bawah; bagian awal Romawi kecil, isi Arab di kanan atas (awal BAB di tengah bawah).', ['cover_numbered' => false, 'title_page_number' => 'i', 'position' => 'bottom_center'], 'Pengaturan nomor halaman bagian cover/halaman judul (Romawi kecil "i") belum sesuai atau tidak terbaca pasti.', 'Gunakan Section Break: sembunyikan nomor di cover, mulai nomor "i" (tengah bawah) di halaman judul, dan gunakan angka Arab mulai BAB I.', 'medium'),
            $this->rule('COV-009', 'Warna Cover Sesuai Kompetensi Keahlian', 'format', 'manual', 'COVER', 'Warna hard cover fisik harus sesuai jurusan: hijau tosca (OTKP) dan kuning (TKJ).', ['otkp' => 'hijau tosca', 'tkj' => 'kuning'], 'Warna fisik sampul tidak dapat diverifikasi dari DOCX.', 'Pastikan warna sampul fisik hijau tosca untuk OTKP atau kuning untuk TKJ.', 'info'),

            $this->rule('ADM-001', 'Kelengkapan Lembar Persetujuan', 'structure', 'rubric', 'LEMBAR-PERSETUJUAN', 'Lembar persetujuan memuat judul, nama/NIS, jurusan, judul laporan, tahun pelajaran, tanggal, dan persetujuan pembimbing/kaprog.', ['elements' => ['nama', 'nis', 'jurusan', 'judul', 'tahun pelajaran', 'tanggal', 'pembimbing', 'kaprog']], 'Unsur pada lembar persetujuan belum lengkap.', 'Lengkapi nama, NIS, kompetensi keahlian, judul laporan, tahun pelajaran, tanggal, serta kolom pembimbing dan kaprog.', 'high'),
            $this->rule('ADM-002', 'Kelengkapan Lembar Pengesahan', 'structure', 'rubric', 'LEMBAR-PENGESAHAN', 'Lembar pengesahan memuat identitas laporan, tanggal, penguji, dan pengesahan kepala sekolah.', ['elements' => ['identitas', 'tanggal', 'penguji', 'kepala sekolah']], 'Unsur pada lembar pengesahan belum lengkap.', 'Lengkapi identitas laporan, tanggal pengesahan, kolom penguji, dan kepala sekolah sesuai contoh halaman 10.', 'high'),
            $this->rule('ADM-003', 'Kelengkapan Riwayat Hidup & Foto 3×4', 'manual_review', 'rubric', 'RIWAYAT-HIDUP', 'Riwayat hidup memuat biodata, riwayat pendidikan, dan foto berwarna 3×4 berseragam lengkap & almamater. Isi pribadi tidak diekstrak menjadi profil database.', ['elements' => ['biodata', 'pendidikan', 'foto_3x4'], 'privacy_no_extract' => true], 'Kelengkapan riwayat hidup dan foto 3×4 perlu diverifikasi secara manual.', 'Pastikan riwayat hidup memuat identitas, riwayat pendidikan, dan foto berwarna 3×4 dengan seragam lengkap dan almamater.', 'medium'),
            $this->rule('ADM-004', 'Kelengkapan Identitas Sekolah', 'structure', 'rubric', 'IDENTITAS-SEKOLAH', 'Identitas sekolah berisi nama, alamat, status, telepon, email, website, kepala sekolah beserta jajaran, dan kompetensi keahlian.', ['elements' => ['nama', 'alamat', 'status', 'telepon', 'email', 'website', 'kepala sekolah', 'kompetensi keahlian']], 'Unsur Identitas Sekolah belum lengkap.', 'Lengkapi nama sekolah, alamat, status, telepon, email, website, kepala sekolah beserta jajaran, dan kompetensi keahlian.', 'medium'),
            $this->rule('ADM-005', 'Kelengkapan Identitas Tempat PKL', 'structure', 'rubric', 'IDENTITAS-TEMPAT-PKL', 'Identitas tempat PKL berisi nama perusahaan/instansi, alamat, status, telepon, email, website, pimpinan beserta jajaran, dan bidang usaha.', ['elements' => ['nama', 'alamat', 'status', 'telepon', 'email', 'website', 'pimpinan', 'bidang usaha']], 'Unsur Identitas Tempat PKL belum lengkap.', 'Lengkapi nama instansi, alamat, status, kontak, website, pimpinan beserta jajaran, dan bidang usaha.', 'medium'),
            $this->rule('ADM-006', 'Kelengkapan Kata Pengantar', 'content', 'rubric', 'KATA-PENGANTAR', 'Kata pengantar memuat gambaran topik/lingkup/manfaat laporan, ucapan terima kasih (opsional), paragraf penutup, tempat, dan tanggal.', ['elements' => ['gambaran/manfaat', 'ucapan_terima_kasih', 'penutup', 'tempat_tanggal']], 'Unsur penting pada Kata Pengantar belum terdeteksi lengkap.', 'Pastikan Kata Pengantar memuat topik/lingkup/manfaat laporan, ucapan terima kasih bila diperlukan, paragraf penutup, serta tempat dan tanggal.', 'medium'),

            // =========================================================
            // D. BAB I — PENDAHULUAN (BAB1-001 s.d. BAB1-009) — 9 aturan
            // =========================================================
            $this->rule('BAB1-001', 'Latar Belakang: Dasar Pemikiran / Masalah', 'content', 'rubric', 'BAB-I', 'Subbab A memuat dasar pemikiran atau alasan pentingnya pelaksanaan PKL.', ['subsection' => 'BAB1-A', 'indicator' => 'dasar_pemikiran'], 'Indikator dasar pemikiran/masalah pelaksanaan PKL pada Latar Belakang belum terdeteksi.', 'Tambahkan uraian dasar pemikiran atau alasan perlunya kegiatan PKL.', 'medium'),
            $this->rule('BAB1-002', 'Latar Belakang: Alasan Pemilihan Industri', 'content', 'rubric', 'BAB-I', 'Subbab A memuat alasan pemilihan perusahaan atau instansi tempat PKL.', ['subsection' => 'BAB1-A', 'indicator' => 'alasan_industri'], 'Indikator alasan pemilihan perusahaan/instansi belum terdeteksi pada Latar Belakang.', 'Jelaskan alasan memilih instansi/perusahaan tempat PKL tersebut.', 'medium'),
            $this->rule('BAB1-003', 'Latar Belakang: Alasan Pemilihan Tema / Judul', 'content', 'rubric', 'BAB-I', 'Subbab A memuat alasan pemilihan tema atau judul laporan PKL.', ['subsection' => 'BAB1-A', 'indicator' => 'alasan_judul'], 'Indikator alasan pemilihan tema atau judul laporan belum terdeteksi.', 'Uraikan alasan mengapa topik/judul laporan ini dipilih berdasarkan kegiatan PKL.', 'medium'),
            $this->rule('BAB1-004', 'Latar Belakang: Harapan Kondisi Setelah PKL', 'content', 'rubric', 'BAB-I', 'Subbab A memuat harapan situasi atau kompetensi yang dicapai setelah PKL.', ['subsection' => 'BAB1-A', 'indicator' => 'harapan'], 'Indikator harapan kondisi setelah PKL belum terdeteksi.', 'Tambahkan kalimat mengenai harapan peningkatan keterampilan atau kesiapan kerja setelah PKL.', 'low'),
            $this->rule('BAB1-005', 'Waktu & Tempat: Tanggal Mulai dan Berakhir', 'content', 'rubric', 'BAB-I', 'Subbab B mencantumkan tanggal mulai dan berakhir pelaksanaan PKL.', ['subsection' => 'BAB1-B', 'indicator' => 'tanggal_pelaksanaan'], 'Rentang tanggal mulai dan berakhir PKL belum terdeteksi jelas.', 'Cantumkan tanggal mulai sampai berakhirnya kegiatan PKL secara lengkap.', 'high'),
            $this->rule('BAB1-006', 'Waktu & Tempat: Nama dan Alamat Perusahaan', 'content', 'rubric', 'BAB-I', 'Subbab B mencantumkan nama dan alamat lengkap tempat PKL.', ['subsection' => 'BAB1-B', 'indicator' => 'nama_alamat_instansi'], 'Nama dan/atau alamat perusahaan belum terdeteksi lengkap pada Subbab Waktu dan Tempat.', 'Lengkapi nama resmi serta alamat lengkap perusahaan/instansi tempat PKL.', 'high'),
            $this->rule('BAB1-007', 'Tujuan PKL', 'content', 'rubric', 'BAB-I', 'Subbab C menjelaskan maksud dan tujuan pelaksanaan kegiatan PKL.', ['subsection' => 'BAB1-C', 'indicator' => 'tujuan_pkl'], 'Uraian maksud dan tujuan PKL belum terdeteksi.', 'Tambahkan poin atau paragraf yang menjelaskan tujuan pelaksanaan PKL.', 'medium'),
            $this->rule('BAB1-008', 'Manfaat PKL bagi Siswa', 'content', 'rubric', 'BAB-I', 'Subbab D menjelaskan manfaat PKL bagi siswa (pengalaman kerja, disiplin, mandiri, kreatif, tanggung jawab).', ['subsection' => 'BAB1-D', 'indicator' => 'manfaat_siswa'], 'Uraian manfaat PKL bagi siswa belum terdeteksi.', 'Uraikan manfaat PKL bagi siswa seperti pengalaman kerja, kedisiplinan, kemandirian, kreativitas, dan tanggung jawab.', 'medium'),
            $this->rule('BAB1-009', 'Sistematika Penulisan', 'content', 'rubric', 'BAB-I', 'Subbab E memuat ringkasan isi setiap BAB (BAB I sampai BAB IV).', ['subsection' => 'BAB1-E', 'indicator' => 'sistematika_bab'], 'Ringkasan sistematika isi tiap BAB belum terdeteksi lengkap.', 'Sertakan uraian singkat isi BAB I, BAB II, BAB III, dan BAB IV pada subbab Sistematika Penulisan.', 'medium'),

            // =========================================================
            // E. BAB II — GAMBARAN UMUM INSTANSI (BAB2-001 s.d. BAB2-012) — 12 aturan
            // Struktur terkunci (D-029): A Sejarah Singkat; B Visi dan Misi; C Struktur Organisasi; D Tata Tertib & Disiplin Kerja
            // =========================================================
            $this->rule('BAB2-001', 'Sejarah: Nama Instansi & Tahun Berdiri', 'content', 'rubric', 'BAB-II', 'Subbab A mencantumkan nama instansi dan tahun berdiri (jika tersedia).', ['subsection' => 'BAB2-A', 'indicator' => 'nama_tahun_berdiri'], 'Informasi nama instansi dan/atau tahun berdiri belum terdeteksi pada Sejarah Singkat.', 'Cantumkan nama resmi instansi dan tahun berdirinya bila data tersebut tersedia.', 'medium'),
            $this->rule('BAB2-002', 'Sejarah: Lokasi & Gambaran Perusahaan', 'content', 'rubric', 'BAB-II', 'Subbab A menjelaskan lokasi dan gambaran umum perusahaan/instansi.', ['subsection' => 'BAB2-A', 'indicator' => 'lokasi_gambaran'], 'Uraian lokasi dan gambaran perusahaan belum terdeteksi.', 'Tambahkan deskripsi lokasi serta gambaran umum operasional perusahaan/instansi.', 'medium'),
            $this->rule('BAB2-003', 'Sejarah: Ruang Lingkup Produk / Bidang Usaha', 'content', 'rubric', 'BAB-II', 'Subbab A menjelaskan ruang lingkup produk, layanan, atau bidang usaha.', ['subsection' => 'BAB2-A', 'indicator' => 'ruang_lingkup_usaha'], 'Uraian ruang lingkup produk atau bidang usaha belum terdeteksi.', 'Jelaskan produk, layanan utama, atau bidang usaha tempat PKL.', 'medium'),
            $this->rule('BAB2-004', 'Sejarah: Keunggulan / Keterbatasan', 'content', 'rubric', 'BAB-II', 'Subbab A memuat keunggulan dan/atau keterbatasan instansi sebagai gambaran umum.', ['subsection' => 'BAB2-A', 'indicator' => 'keunggulan_keterbatasan'], 'Indikator keunggulan/keterbatasan instansi belum terdeteksi.', 'Tambahkan gambaran umum mengenai keunggulan atau tantangan/keterbatasan layanan instansi bila relevan.', 'low'),
            $this->rule('BAB2-005', 'Visi dan Misi: Uraian Visi (Subbab B)', 'content', 'rubric', 'BAB-II', 'Sesuai struktur final BAB II (B. Visi dan Misi), terdapat uraian Visi terbaru/akurat dari instansi.', ['subsection' => 'BAB2-B', 'merged_visi_misi' => true, 'indicator' => 'visi'], 'Uraian Visi belum terdeteksi pada subbab B. Visi dan Misi.', 'Masukkan Visi resmi instansi di dalam subbab B. Visi dan Misi (jangan dipisah ke subbab baru).', 'high'),
            $this->rule('BAB2-006', 'Visi dan Misi: Uraian Misi (Subbab B)', 'content', 'rubric', 'BAB-II', 'Sesuai struktur final BAB II (B. Visi dan Misi), terdapat uraian Misi terbaru/akurat dari instansi.', ['subsection' => 'BAB2-B', 'merged_visi_misi' => true, 'indicator' => 'misi'], 'Uraian Misi belum terdeteksi pada subbab B. Visi dan Misi.', 'Masukkan Misi resmi instansi di dalam subbab B. Visi dan Misi (satu subbab bersama Visi).', 'high'),
            $this->rule('BAB2-007', 'Struktur Organisasi: Bagan / Struktur (Subbab C)', 'structure', 'docx_property', 'BAB-II', 'Subbab C memuat bagan atau gambar struktur organisasi perusahaan.', ['subsection' => 'BAB2-C', 'indicator' => 'bagan_organisasi'], 'Bagan atau uraian struktur organisasi belum ditemukan pada subbab C.', 'Sisipkan bagan/gambar struktur organisasi instansi pada subbab C. Struktur Organisasi.', 'medium'),
            $this->rule('BAB2-008', 'Struktur Organisasi: Nama dan Jabatan', 'content', 'rubric', 'BAB-II', 'Subbab C menjelaskan nama dan jabatan dalam struktur organisasi (kebenaran fakta diverifikasi pembimbing).', ['subsection' => 'BAB2-C', 'indicator' => 'nama_jabatan'], 'Penjelasan nama dan jabatan pada struktur organisasi belum terdeteksi.', 'Lengkapi keterangan nama dan jabatan pada struktur organisasi sesuai data instansi.', 'medium'),
            $this->rule('BAB2-009', 'Tata Tertib: Aturan Umum Karyawan (Subbab D)', 'content', 'rubric', 'BAB-II', 'Subbab D menjelaskan aturan umum karyawan atau pekerja di tempat PKL.', ['subsection' => 'BAB2-D', 'indicator' => 'aturan_umum'], 'Uraian aturan umum pekerja belum terdeteksi pada subbab D.', 'Tambahkan penjelasan aturan umum/tata tertib yang berlaku di tempat PKL.', 'medium'),
            $this->rule('BAB2-010', 'Tata Tertib: Disiplin Waktu & Pekerjaan', 'content', 'rubric', 'BAB-II', 'Subbab D menjelaskan disiplin jam kerja/waktu dan pelaksanaan pekerjaan.', ['subsection' => 'BAB2-D', 'indicator' => 'disiplin_waktu_kerja'], 'Indikator disiplin waktu dan pekerjaan belum terdeteksi.', 'Jelaskan jam kerja, ketentuan kehadiran, dan standar kedisiplinan kerja.', 'medium'),
            $this->rule('BAB2-011', 'Tata Tertib: Aturan / Sanksi Pelanggaran', 'content', 'rubric', 'BAB-II', 'Subbab D menjelaskan aturan atau sanksi pelanggaran bila relevan.', ['subsection' => 'BAB2-D', 'indicator' => 'sanksi_pelanggaran'], 'Penjelasan mengenai konsekuensi/sanksi pelanggaran belum terdeteksi.', 'Cantumkan ketentuan sanksi pelanggaran tata tertib yang berlaku di instansi bila tersedia.', 'low'),
            $this->rule('BAB2-012', 'Tata Tertib: Budaya 5R', 'content', 'rubric', 'BAB-II', 'Subbab D menjelaskan penerapan budaya 5R: Ringkas, Rapi, Resik, Rawat, Rajin.', ['subsection' => 'BAB2-D', 'keywords' => ['5R', 'Ringkas', 'Rapi', 'Resik', 'Rawat', 'Rajin']], 'Uraian budaya 5R (Ringkas, Rapi, Resik, Rawat, Rajin) belum terdeteksi lengkap.', 'Sertakan penjelasan penerapan budaya kerja 5R (Ringkas, Rapi, Resik, Rawat, Rajin) di tempat PKL.', 'medium'),

            // =========================================================
            // F. BAB III — PEMBAHASAN (BAB3-001 s.d. BAB3-014) — 14 aturan
            // =========================================================
            $this->rule('BAB3-001', 'Landasan Teori Tersedia (Subbab A)', 'content', 'rubric', 'BAB-III', 'Subbab A. Landasan Teori tersedia pada BAB III.', ['subsection' => 'BAB3-A', 'indicator' => 'landasan_teori'], 'Subbab A. Landasan Teori belum ditemukan.', 'Tambahkan subbab A. Landasan Teori sebagai dasar pembahasan.', 'high'),
            $this->rule('BAB3-002', 'Teori / Istilah Terkait Judul Laporan', 'content', 'rubric', 'BAB-III', 'Landasan teori memuat konsep atau istilah yang relevan dengan judul laporan.', ['subsection' => 'BAB3-A', 'indicator' => 'relevansi_teori_judul'], 'Keterkaitan istilah/teori di Landasan Teori dengan judul laporan belum terlihat kuat.', 'Tambahkan definisi dan teori dasar yang berkaitan langsung dengan topik/judul laporan.', 'medium'),
            $this->rule('BAB3-003', 'Langkah / Skema Kerja Berurutan (Subbab B)', 'content', 'rubric', 'BAB-III', 'Subbab B menjelaskan tahapan atau skema kerja secara berurutan.', ['subsection' => 'BAB3-B', 'indicator' => 'langkah_kerja'], 'Tahapan/skema kerja secara berurutan belum terdeteksi.', 'Susun langkah kerja secara kronologis atau sertakan diagram alur/skema kerja.', 'high'),
            $this->rule('BAB3-004', 'Peralatan Kerja Dijelaskan (Subbab C)', 'content', 'rubric', 'BAB-III', 'Subbab C menjelaskan peralatan/perangkat yang digunakan saat PKL.', ['subsection' => 'BAB3-C', 'indicator' => 'peralatan'], 'Daftar atau penjelasan peralatan kerja belum terdeteksi.', 'Uraikan perangkat keras, perangkat lunak, atau alat kerja yang digunakan selama pelaksanaan pekerjaan.', 'medium'),
            $this->rule('BAB3-005', 'Bahan Kerja Dijelaskan (Subbab C)', 'content', 'rubric', 'BAB-III', 'Subbab C menjelaskan bahan kerja yang digunakan apabila relevan.', ['subsection' => 'BAB3-C', 'indicator' => 'bahan'], 'Uraian bahan kerja belum terdeteksi pada subbab C.', 'Tambahkan penjelasan bahan kerja/material/data pendukung yang digunakan bila relevan.', 'low'),
            $this->rule('BAB3-006', 'Temuan Saat Melakukan Pekerjaan (Subbab D)', 'content', 'rubric', 'BAB-III', 'Subbab D menjelaskan temuan penting selama melakukan pekerjaan PKL.', ['subsection' => 'BAB3-D', 'indicator' => 'temuan_pekerjaan'], 'Uraian temuan selama pekerjaan belum terdeteksi.', 'Jelaskan temuan teknis maupun non-teknis yang ditemui selama melaksanakan pekerjaan.', 'medium'),
            $this->rule('BAB3-007', 'Faktor Pendukung', 'content', 'rubric', 'BAB-III', 'Subbab D memuat faktor pendukung pelaksanaan pekerjaan.', ['subsection' => 'BAB3-D', 'indicator' => 'faktor_pendukung'], 'Indikator faktor pendukung belum terdeteksi.', 'Tambahkan uraian hal-hal yang mendukung kelancaran pekerjaan di tempat PKL.', 'medium'),
            $this->rule('BAB3-008', 'Faktor Penghambat / Kendala', 'content', 'rubric', 'BAB-III', 'Subbab D memuat faktor penghambat atau kendala selama pekerjaan.', ['subsection' => 'BAB-III-D', 'indicator' => 'faktor_penghambat'], 'Indikator faktor penghambat/kendala belum terdeteksi.', 'Tambahkan penjelasan kendala atau faktor penghambat yang dialami.', 'medium'),
            $this->rule('BAB3-009', 'Masalah yang Dihadapi', 'content', 'rubric', 'BAB-III', 'Subbab D memuat penjelasan masalah nyata yang dihadapi selama PKL.', ['subsection' => 'BAB3-D', 'indicator' => 'masalah'], 'Uraian masalah yang dihadapi belum terdeteksi.', 'Jelaskan masalah spesifik yang muncul saat mengerjakan tugas PKL.', 'medium'),
            $this->rule('BAB3-010', 'Saran Penyelesaian Masalah', 'content', 'rubric', 'BAB-III', 'Subbab D memuat saran atau langkah penyelesaian masalah yang dihadapi.', ['subsection' => 'BAB3-D', 'indicator' => 'solusi'], 'Uraian penyelesaian masalah/solusi belum terdeteksi.', 'Jelaskan solusi atau tindakan perbaikan yang dilakukan/disarankan atas masalah tersebut.', 'medium'),
            $this->rule('BAB3-011', 'Manfaat / Hasil yang Didapat', 'content', 'rubric', 'BAB-III', 'Subbab D menjelaskan manfaat atau hasil yang diperoleh dari pekerjaan tersebut.', ['subsection' => 'BAB3-D', 'indicator' => 'hasil_manfaat'], 'Uraian hasil atau manfaat pekerjaan belum terdeteksi.', 'Jelaskan hasil akhir pekerjaan beserta manfaatnya bagi instansi atau kompetensi siswa.', 'medium'),
            $this->rule('BAB3-012', 'Judul Pembahasan di Bawah BAB III', 'structure', 'text_pattern', 'BAB-III', 'BAB III mencantumkan judul pembahasan yang sesuai topik laporan.', ['section' => 'BAB-III', 'element' => 'heading_title'], 'Judul pembahasan di bawah BAB III belum terdeteksi.', 'Tuliskan judul pembahasan laporan tepat di bawah tulisan BAB III.', 'medium'),
            $this->rule('BAB3-013', 'Kesesuaian Pembahasan dengan Judul Laporan', 'manual_review', 'manual', 'BAB-III', 'Substansi pembahasan BAB III harus selaras dengan judul laporan; memerlukan penilaian substansi pembimbing.', ['checklist' => 'Periksa kesesuaian isi BAB III dengan judul laporan pada cover.'], 'Kesesuaian isi pembahasan dengan judul laporan memerlukan tinjauan manusia.', 'Pastikan seluruh teori, langkah kerja, dan temuan di BAB III menjawab judul laporan.', 'medium'),
            $this->rule('BAB3-014', 'BAB III Minimal 10 Halaman Pembahasan', 'manual_review', 'heuristic', 'BAB-III', 'Sesuai pedoman halaman 7, pembahasan BAB III minimal 10 halaman. Karena paginasi DOCX tidak stabil lintas perangkat, sistem tidak membuat vonis pasti tanpa verifikasi PDF final.', ['min_pages' => 10, 'reliability_note' => 'needs_human_review_if_unrendered'], 'Jumlah halaman BAB III (minimal 10 halaman) perlu dipastikan melalui tampilan cetak/PDF Word.', 'Periksa jumlah halaman BAB III di Microsoft Word atau hasil ekspor PDF agar minimal 10 halaman penuh.', 'medium'),

            // =========================================================
            // G. BAB IV — PENUTUP (BAB4-001 s.d. BAB4-006) — 6 aturan
            // =========================================================
            $this->rule('BAB4-001', 'Kesimpulan: Ringkasan Isi Laporan', 'content', 'rubric', 'BAB-IV', 'Subbab A. Kesimpulan memuat uraian ringkas keseluruhan laporan.', ['subsection' => 'BAB4-A', 'indicator' => 'ringkasan_laporan'], 'Indikator uraian ringkas laporan pada Kesimpulan belum terdeteksi.', 'Sertakan ringkasan hasil kegiatan PKL dan temuan utama pada subbab Kesimpulan.', 'high'),
            $this->rule('BAB4-002', 'Kesimpulan: Mengacu pada Pembahasan BAB III', 'manual_review', 'manual', 'BAB-IV', 'Kesimpulan harus mengacu pada pembahasan BAB III; kecocokan makna diverifikasi pembimbing.', ['subsection' => 'BAB4-A', 'checklist' => 'Pastikan setiap poin kesimpulan berakar dari pembahasan BAB III.'], 'Kesesuaian kesimpulan terhadap pembahasan BAB III perlu verifikasi substansi.', 'Selaraskan poin kesimpulan dengan hasil dan temuan yang telah dibahas di BAB III.', 'medium'),
            $this->rule('BAB4-003', 'Saran untuk Industri / Instansi', 'content', 'rubric', 'BAB-IV', 'Subbab B. Saran memuat saran konstruktif untuk perusahaan/instansi tempat PKL.', ['subsection' => 'BAB4-B', 'indicator' => 'saran_industri'], 'Saran untuk industri/instansi belum terdeteksi.', 'Tambahkan saran yang relevan dan sopan untuk instansi tempat PKL.', 'medium'),
            $this->rule('BAB4-004', 'Saran untuk Sekolah', 'content', 'rubric', 'BAB-IV', 'Subbab B. Saran memuat saran konstruktif untuk sekolah.', ['subsection' => 'BAB4-B', 'indicator' => 'saran_sekolah'], 'Saran untuk sekolah belum terdeteksi.', 'Tambahkan saran bagi sekolah untuk peningkatan persiapan/pelaksanaan PKL berikutnya.', 'medium'),
            $this->rule('BAB4-005', 'Saran Industri Tidak Mengatur Kebijakan Perusahaan', 'manual_review', 'manual', 'BAB-IV', 'Sesuai pedoman halaman 7, saran untuk industri tidak boleh memberi saran kebijakan atau peraturan perusahaan.', ['subsection' => 'BAB4-B', 'checklist' => 'Pastikan saran tidak mengintervensi kebijakan/peraturan internal perusahaan.'], 'Nada dan ruang lingkup saran untuk industri perlu diverifikasi agar tidak menyentuh kebijakan/peraturan perusahaan.', 'Fokuskan saran industri pada hal teknis/operasional yang sesuai pengalaman siswa, bukan aturan manajemen perusahaan.', 'medium'),
            $this->rule('BAB4-006', 'Relevansi Saran dengan Isi Laporan PKL', 'manual_review', 'manual', 'BAB-IV', 'Saran harus berkaitan langsung dengan isi laporan PKL; diverifikasi pembimbing.', ['subsection' => 'BAB4-B', 'checklist' => 'Pastikan saran relevan dengan kendala dan temuan dalam laporan.'], 'Relevansi saran terhadap isi laporan PKL perlu tinjauan substansi.', 'Pastikan setiap saran merujuk pada temuan, kendala, atau pengalaman nyata yang ditulis pada BAB I–III.', 'low'),

            // =========================================================
            // H. BAHASA, EJAAN, REFERENSI & LAMPIRAN (LNG-001..006, REF-001..007, APP-001) — 14 aturan
            // =========================================================
            $this->rule('LNG-001', 'Bahasa Indonesia Baku', 'language', 'dictionary', 'ISI-LAPORAN', 'Laporan menggunakan Bahasa Indonesia baku (pengecekan kamus lokal terbatas, bukan grammar checker penuh).', ['language' => 'id', 'mode' => 'standard_word_check'], 'Terdeteksi kata yang berpotensi tidak baku atau belum sesuai ejaan.', 'Perbaiki kata tidak baku sesuai KBBI dan EYD; abaikan nama diri/istilah teknis resmi.', 'low'),
            $this->rule('LNG-002', 'Kalimat Utuh', 'language', 'heuristic', 'ISI-LAPORAN', 'Kalimat disusun utuh dan mudah dipahami (indikator heuristik, bukan kepastian tata bahasa).', ['check' => 'sentence_completeness'], 'Terdapat kalimat yang berindikasi terlalu pendek/fragmentaris atau tidak utuh.', 'Pastikan setiap kalimat memiliki struktur subjek-predikat yang jelas dan tanda baca akhir.', 'low'),
            $this->rule('LNG-003', 'Penggunaan Kata Baik dan Benar', 'language', 'dictionary', 'ISI-LAPORAN', 'Pemeriksaan kata yang tidak dikenal kamus lokal (hindari mengoreksi nama diri atau singkatan teknis).', ['language' => 'id', 'ignore_terms' => ['OTKP', 'TKJ', 'PKL', 'Prakerin', 'SMK', '5R', 'DU/DI']], 'Terdeteksi potensi salah ketik atau kata tidak dikenal di kamus lokal.', 'Periksa kembali ejaan kata yang ditandai; abaikan apabila merupakan nama orang, instansi, atau istilah teknis resmi.', 'low'),
            $this->rule('LNG-004', 'Keterangan Kalimat Lengkap', 'language', 'rubric', 'ISI-LAPORAN', 'Uraian bagian laporan memuat keterangan yang memadai dan lengkap sesuai indikator bagian.', ['check' => 'detail_completeness'], 'Terdapat bagian penjelasan yang masih terlalu singkat untuk konteks laporan.', 'Lengkapi keterangan siapa, apa, kapan, di mana, atau bagaimana pada uraian kegiatan.', 'low'),
            $this->rule('LNG-005', 'Pemilihan Kata (Diksi) Tepat', 'language', 'heuristic', 'ISI-LAPORAN', 'Diksi yang digunakan formal dan tepat (pemeriksaan terbatas pada pola kata informal/ulang).', ['check' => 'word_choice'], 'Terdeteksi pola kata informal atau kurang formal dalam teks laporan.', 'Ganti kata percakapan/informal dengan padanan bahasa tulis formal yang lebih tepat.', 'low'),
            $this->rule('LNG-006', 'Huruf Kapital pada Judul BAB', 'language', 'docx_property', 'JUDUL-BAB', 'Judul BAB wajib menggunakan huruf kapital penuh (terkait FMT-010).', ['property' => 'uppercase_bab_title'], 'Terdapat judul BAB yang belum menggunakan huruf kapital penuh.', 'Ubah seluruh huruf judul BAB menjadi kapital penuh (mis. BAB I PENDAHULUAN).', 'high'),

            $this->rule('REF-001', 'Sumber Kutipan yang Diizinkan', 'reference', 'rubric', 'DAFTAR-PUSTAKA', 'Sumber kutipan dapat berasal dari buku, jurnal/majalah, surat kabar, ensiklopedia, website, dan sejenisnya.', ['allowed_sources' => ['buku', 'jurnal', 'majalah', 'surat kabar', 'ensiklopedia', 'website']], 'Belum terdeteksi variasi atau identitas sumber kutipan yang jelas.', 'Cantumkan sumber kutipan resmi seperti buku, jurnal, majalah, surat kabar, ensiklopedia, atau website tepercaya.', 'low'),
            $this->rule('REF-002', 'Format Kutipan Langsung Pendek (< 4 baris)', 'reference', 'text_pattern', 'ISI-LAPORAN', 'Kutipan langsung kurang dari 4 baris ditulis menggunakan tanda kutip (estimasi berbasis panjang teks Word).', ['quote_type' => 'short', 'max_lines_est' => 4], 'Terdapat pola kutipan pendek yang mungkin belum diapit tanda kutip.', 'Pastikan kutipan langsung kurang dari 4 baris menyatu dalam paragraf dan diapit tanda kutip ("...").', 'low'),
            $this->rule('REF-003', 'Format Kutipan Langsung Panjang (>= 4 baris)', 'reference', 'docx_property', 'ISI-LAPORAN', 'Kutipan langsung panjang ditulis sebagai alinea tersendiri, berspasi tunggal (1), dan menjorok ke dalam.', ['quote_type' => 'long', 'line_spacing' => 1.0, 'indented' => true], 'Pola kutipan langsung panjang belum memenuhi format alinea tersendiri, spasi 1, dan menjorok.', 'Pisahkan kutipan langsung panjang ke alinea tersendiri, atur spasi 1, dan beri indentasi masuk.', 'low'),
            $this->rule('REF-004', 'Unsur Kutipan Sumber Internet', 'reference', 'rubric', 'DAFTAR-PUSTAKA', 'Kutipan/referensi dari internet mencantumkan penulis, tahun, judul, alamat URL, dan tanggal akses.', ['elements' => ['penulis', 'tahun', 'judul', 'url', 'tanggal_akses']], 'Referensi sumber internet belum mencantumkan unsur lengkap (penulis, tahun, judul, URL, tanggal akses).', 'Lengkapi referensi website dengan penulis/instansi, tahun, judul artikel, alamat URL lengkap, dan tanggal akses.', 'medium'),
            $this->rule('REF-005', 'Kesesuaian Kutipan dengan Daftar Pustaka', 'reference', 'rubric', 'DAFTAR-PUSTAKA', 'Daftar pustaka berisi sumber yang benar-benar dibaca, dikutip, dan relevan dengan isi laporan.', ['check' => 'citation_bibliography_match'], 'Kesesuaian sumber kutipan di teks dengan Daftar Pustaka perlu dicek ulang.', 'Pastikan setiap sumber yang dikutip di BAB I–III tercantum di Daftar Pustaka dan sebaliknya.', 'medium'),
            $this->rule('REF-006', 'Urutan Alfabetis Daftar Pustaka', 'reference', 'text_pattern', 'DAFTAR-PUSTAKA', 'Daftar pustaka disusun berurutan secara alfabetis berdasarkan nama penulis/sumber.', ['check' => 'alphabetical_order'], 'Urutan entri Daftar Pustaka belum tersusun alfabetis.', 'Urutkan entri Daftar Pustaka secara alfabetis (A–Z) berdasarkan nama penulis pertama.', 'medium'),
            $this->rule('REF-007', 'Kelengkapan Elemen Bibliografi', 'reference', 'rubric', 'DAFTAR-PUSTAKA', 'Setiap entri daftar pustaka mencantumkan elemen bibliografi sesuai jenis sumbernya.', ['elements' => ['penulis', 'tahun', 'judul', 'penerbit_atau_url']], 'Terdapat entri Daftar Pustaka yang elemen bibliografinya tampak belum lengkap.', 'Lengkapi penulis, tahun terbit, judul sumber, kota/penerbit (atau URL & tanggal akses untuk sumber web).', 'medium'),

            $this->rule('APP-001', 'Lampiran Sebagai Materi Pelengkap', 'structure', 'rubric', 'LAMPIRAN', 'Lampiran memuat materi pelengkap yang berkaitan dengan laporan (jurnal Prakerin, grafik, skema, dokumen, atau foto).', ['allowed_items' => ['jurnal', 'grafik', 'skema', 'dokumen', 'foto']], 'Konten pelengkap pada bagian Lampiran belum terdeteksi jelas.', 'Sertakan lampiran relevan seperti jurnal PKL, grafik, skema, dokumen pendukung, atau foto kegiatan.', 'medium'),

            // =========================================================
            // I. INDIKASI AI — HEURISTIK TERBATAS (AI-001 s.d. AI-004) — 4 aturan
            // Bukan deteksi pasti/persentase dan bukan tuduhan.
            // =========================================================
            $this->rule(
                'AI-001', 'Heuristik Repetisi Frasa Antarparagraf', 'ai_indicator', 'heuristic', 'ISI-LAPORAN',
                'Mendeteksi pengulangan frasa (n-gram) identik di beberapa paragraf naratif. Bukan bukti penggunaan AI.',
                ['phrase_length' => 5, 'min_paragraphs' => 3, 'min_paragraph_words' => 12],
                'Terdeteksi pola pengulangan frasa identik pada beberapa paragraf berbeda.',
                'Tinjau kembali apakah pengulangan frasa berasal dari salin-tempel internal atau template standar; variasikan redaksi bila perlu.',
                'info'
            ),
            $this->rule(
                'AI-002', 'Heuristik Keseragaman Panjang Kalimat', 'ai_indicator', 'heuristic', 'ISI-LAPORAN',
                'Mendeteksi rentang dan deviasi panjang kalimat yang sangat sempit pada paragraf naratif. Bukan bukti penggunaan AI.',
                ['min_sentences' => 10, 'min_mean_words' => 10.0, 'max_std_dev_words' => 2.5, 'max_range_words' => 8],
                'Terdeteksi pola panjang kalimat yang cukup seragam pada paragraf naratif.',
                'Periksa variasi struktur kalimat di BAB I–IV; pola seragam juga dapat muncul wajar akibat penyuntingan ketat.',
                'info'
            ),
            $this->rule(
                'AI-003', 'Heuristik Frasa Transisi Generik', 'ai_indicator', 'heuristic', 'ISI-LAPORAN',
                'Mendeteksi kemunculan berulang frasa transisi/penutup generik bergaya template. Bukan bukti penggunaan AI.',
                ['min_total_occurrences' => 4, 'min_distinct_phrases' => 2, 'min_single_phrase_paragraphs' => 3],
                'Terdeteksi pengulangan frasa transisi generik yang melebihi ambang heuristik terbatas.',
                'Pastikan paragraf memuat rincian nyata kegiatan di tempat PKL, bukan sekadar kalimat pengantar yang terlalu umum.',
                'info'
            ),
            $this->rule(
                'AI-004', 'Heuristik Pengulangan Pembuka Paragraf', 'ai_indicator', 'heuristic', 'ISI-LAPORAN',
                'Mendeteksi kesamaan dua kata pembuka di beberapa paragraf naratif. Bukan bukti penggunaan AI.',
                ['min_repeated_openings' => 3, 'min_paragraph_words' => 15],
                'Terdeteksi beberapa paragraf naratif yang diawali dua kata yang sama.',
                'Variasikan kalimat pembuka antarparagraf agar alur baca lebih alami.',
                'info'
            ),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $parameters
     * @return array{
     *     rule_code: string,
     *     title: string,
     *     category: string,
     *     check_method: string,
     *     target_section: string|null,
     *     rule_definition: string,
     *     parameters: array<string, mixed>|null,
     *     failure_message: string,
     *     suggestion_template: string,
     *     severity: string
     * }
     */
    private function rule(
        string $ruleCode,
        string $title,
        string $category,
        string $checkMethod,
        ?string $targetSection,
        string $ruleDefinition,
        ?array $parameters,
        string $failureMessage,
        string $suggestionTemplate,
        string $severity,
    ): array {
        return [
            'rule_code' => $ruleCode,
            'title' => $title,
            'category' => $category,
            'check_method' => $checkMethod,
            'target_section' => $targetSection,
            'rule_definition' => $ruleDefinition,
            'parameters' => $parameters,
            'failure_message' => $failureMessage,
            'suggestion_template' => $suggestionTemplate,
            'severity' => $severity,
        ];
    }
}