<?php

namespace App\Enums;

enum InspectionRunStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case GeneratingPdf = 'generating_pdf';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Menunggu Antrean',
            self::Processing => 'Sedang Diproses',
            self::GeneratingPdf => 'Menyusun PDF',
            self::Completed => 'Selesai',
            self::Failed => 'Gagal',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Queued => 'bg-slate-100 text-slate-800 ring-slate-300',
            self::Processing, self::GeneratingPdf => 'bg-amber-100 text-amber-900 ring-amber-300',
            self::Completed => 'bg-emerald-100 text-emerald-900 ring-emerald-300',
            self::Failed => 'bg-rose-100 text-rose-800 ring-rose-300',
        };
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed, self::Failed => true,
            default => false,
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