<?php

namespace App\Enums;

enum AdminNotificationType: string
{
    case NewSubmission = 'new_submission';
    case InspectionCompleted = 'inspection_completed';
    case InspectionFailed = 'inspection_failed';
    case PdfFailed = 'pdf_failed';
    case SubmissionApproved = 'submission_approved';
    case SubmissionReopened = 'submission_reopened';

    public function label(): string
    {
        return match ($this) {
            self::NewSubmission => 'Pengajuan Baru',
            self::InspectionCompleted => 'Pemeriksaan Selesai',
            self::InspectionFailed => 'Pemeriksaan Gagal',
            self::PdfFailed => 'PDF Gagal Dibuat',
            self::SubmissionApproved => 'Laporan Disetujui',
            self::SubmissionReopened => 'Pengajuan Dibuka Kembali',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::NewSubmission => 'bg-teal-100 text-teal-900 ring-teal-300',
            self::InspectionCompleted, self::SubmissionApproved => 'bg-emerald-100 text-emerald-900 ring-emerald-300',
            self::SubmissionReopened => 'bg-amber-100 text-amber-900 ring-amber-300',
            self::InspectionFailed, self::PdfFailed => 'bg-rose-100 text-rose-800 ring-rose-300',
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