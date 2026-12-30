<?php

namespace App\Enums;

enum PdfReportStatus: string
{
    case Generating = 'generating';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Generating => 'Sedang Disusun',
            self::Completed => 'Selesai',
            self::Failed => 'Gagal',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Generating => 'bg-amber-100 text-amber-900 ring-amber-300',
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