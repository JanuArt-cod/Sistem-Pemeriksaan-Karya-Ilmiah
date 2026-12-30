<?php

namespace App\Enums;

enum InspectionRuleCategory: string
{
    case Format = 'format';
    case Structure = 'structure';
    case Content = 'content';
    case Language = 'language';
    case Reference = 'reference';
    case AiIndicator = 'ai_indicator';
    case ManualReview = 'manual_review';

    public function label(): string
    {
        return match ($this) {
            self::Format => 'Format Dokumen',
            self::Structure => 'Struktur Laporan',
            self::Content => 'Substansi / Isi',
            self::Language => 'Bahasa & EYD',
            self::Reference => 'Kutipan & Referensi',
            self::AiIndicator => 'Indikasi AI (Heuristik)',
            self::ManualReview => 'Verifikasi Manual',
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