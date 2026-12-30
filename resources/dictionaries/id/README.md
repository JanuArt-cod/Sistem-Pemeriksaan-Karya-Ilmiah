# Kamus Bahasa Indonesia Lokal — SIRAPI (`resources/dictionaries/id/`)

Direktori ini menyimpan dataset kamus Bahasa Indonesia lokal yang digunakan oleh `App\Domain\Inspection\Dictionary\LocalTextDictionaryProvider` untuk pemeriksaan aturan bahasa (`LNG-001`, `LNG-003`, dan `LNG-005`) tanpa memanggil API eksternal.

## 1. Sumber Kamus Utama (`hunspell-id`)

- **Repositori sumber:** `https://github.com/shuLhan/hunspell-id` (branch `main`)
- **Base URL unduhan:** `https://raw.githubusercontent.com/shuLhan/hunspell-id/main/`
- **Tanggal unduh:** `2026-12-26`
- **Lisensi:** GNU Lesser General Public License Version 3 (`LGPL-3.0`) — rujuk teks lengkap pada `COPYING.hunspell-id` serta informasi pembuat/atribusi asli pada `README.hunspell-id`.
- **Statistik indeks lokal:** header file `id_ID.dic` mencantumkan `46905`; jumlah lemma yang diindeks `LocalTextDictionaryProvider` adalah `45.833` kata (valid UTF-8).

### Hash Integritas SHA-256 & Ukuran File

| File | Ukuran (byte) | SHA-256 |
|---|---:|---|
| `id_ID.dic` | `453706` | `42cf27a0ba5966eaf72846419200a0318ef4db42066947bd840b140604b3385c` |
| `id_ID.aff` | `15274` | `c625d5b237a489c452cf1f9c666600103e8093667dff89e7030a24217995dc79` |
| `COPYING.hunspell-id` | `7652` | `97628afebc60f026f5c2b25d7491c46a5c4ee61f693e7cfa07fbd2c03605979b` |
| `README.hunspell-id` | `4388` | `f1479dce8e2e53f729e44ec1b0f849f73c0222eeca0102e60fb2ce9693ba072a` |

## 2. Daftar Kurasi Internal SIRAPI

| File | Ukuran (byte) | Jumlah Entri | Fungsi |
|---|---:|---:|---|
| `non_standard_map.php` | `2925` | `87` | Pemetaan kata tidak baku / singkatan informal ke bentuk baku pasti untuk `LNG-001`. |
| `technical_terms.php` | `3311` | `287` | Daftar pengecualian istilah teknis TKJ/TJKT, OTKP/MPLB, dan singkatan umum laporan PKL agar tidak memicu *false positive*. |

## 3. Catatan Performa & Keterbatasan

- **Benchmark lokal (PHP CLI, `PHASE 7B.2`):** waktu muat `191,95 ms`, waktu *lookup* `0,19 ms`, tambahan memori `5,69 MB`, puncak memori `14,0 MB`.
- File `id_ID.aff` disertakan untuk kelengkapan distribusi dan audit upstream, tetapi belum diparsing penuh; `LocalTextDictionaryProvider` memakai pencocokan lemma `id_ID.dic` serta aturan imbuhan dasar/kata ulang berbasis PHP ringan agar aman pada batas memori *shared hosting*.
- Kamus ejaan lokal bukan *grammar checker* sempurna. Kata di luar kamus tetap berpotensi berupa nama diri, merek, atau istilah khusus tempat PKL sehingga dapat dikecualikan melalui parameter `ignore_terms`.
- Jangan memperbarui atau mengganti file `hunspell-id` tanpa mencatat ulang tanggal unduh, lisensi, dan hash SHA-256 pada dokumen ini.
-Metadata `sourceInfo()['license']` pada `LocalTextDictionaryProvider` merujuk ke berkas lisensi dan README di direktori ini (`COPYING.hunspell-id`, `README.hunspell-id`, dan `README.md`).