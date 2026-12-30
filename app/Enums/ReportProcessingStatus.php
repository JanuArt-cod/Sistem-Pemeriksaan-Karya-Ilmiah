<?php

namespace App\Enums;

enum ReportProcessingStatus: string
{
    case Uploaded = 'uploaded';
    case Queued = 'queued';
    case Processing = 'processing';
    case PdfGenerating = 'pdf_generating';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded => 'Terunggah',
            self::Queued => 'Menunggu Antrean',
            self::Processing => 'Sedang Diperiksa',
            self::PdfGenerating => 'Menyusun PDF',
            self::Completed => 'Selesai',
            self::Failed => 'Gagal Diproses',
        };
    }

    public function studentHint(): string
    {
        return match ($this) {
            self::Uploaded => 'Dokumen berhasil diterima dan menunggu dijadwalkan ke pemeriksaan otomatis.',
            self::Queued => 'Dokumen sedang menunggu giliran pemeriksaan otomatis.',
            self::Processing => 'Dokumen sedang diperiksa sesuai pedoman laporan PKL.',
            self::PdfGenerating => 'Laporan hasil pemeriksaan dalam format PDF sedang disusun.',
            self::Completed => 'Pemeriksaan selesai dan laporan hasil pemeriksaan siap diunduh.',
            self::Failed => 'Pemeriksaan otomatis mengalami kendala teknis. Pembimbing sudah mendapat pemberitahuan; Anda tidak perlu mengunggah ulang.',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Uploaded => 'bg-slate-100 text-slate-800 ring-slate-300',
            self::Queued, self::Processing, self::PdfGenerating => 'bg-amber-100 text-amber-900 ring-amber-300',
            self::Completed => 'bg-emerald-100 text-emerald-900 ring-emerald-300',
            self::Failed => 'bg-rose-100 text-rose-800 ring-rose-300',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}