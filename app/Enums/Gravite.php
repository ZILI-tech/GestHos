<?php

namespace App\Enums;

enum Gravite: string
{
    case Faible = 'faible';
    case Moyenne = 'moyenne';
    case Elevee = 'elevee';
    case Critique = 'critique';

    public function label(): string
    {
        return match ($this) {
            self::Faible => 'Faible',
            self::Moyenne => 'Moyenne',
            self::Elevee => 'Élevée',
            self::Critique => 'Critique (urgence vitale)',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Faible => 'emerald',
            self::Moyenne => 'amber',
            self::Elevee => 'orange',
            self::Critique => 'red',
        };
    }

    /** Poids utilisé pour prioriser la file d'attente (plus haut = plus urgent). */
    public function weight(): int
    {
        return match ($this) {
            self::Faible => 1,
            self::Moyenne => 2,
            self::Elevee => 3,
            self::Critique => 4,
        };
    }

    public static function fromScore(int $score): self
    {
        return match (true) {
            $score >= 75 => self::Critique,
            $score >= 50 => self::Elevee,
            $score >= 25 => self::Moyenne,
            default => self::Faible,
        };
    }
}
