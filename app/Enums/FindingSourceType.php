<?php

namespace App\Enums;

enum FindingSourceType: string
{
    case RuleEngine = 'rule_engine';
    case Dictionary = 'dictionary';
    case ContentRubric = 'content_rubric';
    case AiHeuristic = 'ai_heuristic';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::RuleEngine => 'Mesin Aturan',
            self::Dictionary => 'Kamus Lokal',
            self::ContentRubric => 'Rubrik Substansi',
            self::AiHeuristic => 'Heuristik AI Terbatas',
            self::Admin => 'Catatan Pembimbing',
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