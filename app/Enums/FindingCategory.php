<?php

namespace App\Enums;

enum FindingCategory: string
{
    case Format = 'format';
    case Structure = 'structure';
    case Content = 'content';
    case Language = 'language';
    case Reference = 'reference';
    case AiIndicator = 'ai_indicator';
    case ManualNote = 'manual_note';

    public function label(): string
    {
        return match ($this) {
            self::Format => 'Format Dokumen',
            self::Structure => 'Struktur Laporan',
            self::Content => 'Substansi / Isi',
            self::Language => 'Bahasa & EYD',
            self::Reference => 'Kutipan & Referensi',
            self::AiIndicator => 'Indikasi AI (Heuristik)',
            self::ManualNote => 'Catatan Manual',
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