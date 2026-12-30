<?php

namespace App\Enums;

enum InspectionRuleCheckMethod: string
{
    case DocxProperty = 'docx_property';
    case TextPattern = 'text_pattern';
    case Dictionary = 'dictionary';
    case Rubric = 'rubric';
    case Heuristic = 'heuristic';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::DocxProperty => 'Properti DOCX',
            self::TextPattern => 'Pola Teks',
            self::Dictionary => 'Kamus Lokal',
            self::Rubric => 'Rubrik Indikator',
            self::Heuristic => 'Heuristik Terbatas',
            self::Manual => 'Verifikasi Manual',
        };
    }

    public function parameterHint(): string
    {
        return match ($this) {
            self::DocxProperty => 'Contoh: {"property": "font_name", "expected": "Times New Roman"}',
            self::TextPattern => 'Contoh: {"keywords": ["LATAR BELAKANG"], "match_mode": "any"}',
            self::Dictionary => 'Contoh: {"language": "id", "ignore_terms": ["OTKP", "TKJ"]}',
            self::Rubric => 'Contoh: {"indicators": ["tujuan", "manfaat"], "min_matches": 1}',
            self::Heuristic => 'Contoh: {"check": "repetition", "min_words": 25}',
            self::Manual => 'Contoh: {"checklist": "Pastikan warna cover sesuai kompetensi"}',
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