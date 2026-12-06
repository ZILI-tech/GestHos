<?php

namespace App\Support;

/**
 * Écriture d'un montant en toutes lettres (français), pour les documents officiels
 * (demande d'avance sur salaire, bulletins) : 250 000 → « deux cent cinquante mille ».
 */
class MontantEnLettres
{
    protected const UNITES = ['zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix', 'onze', 'douze',
        'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf'];

    protected const DIZAINES = [2 => 'vingt', 3 => 'trente', 4 => 'quarante', 5 => 'cinquante', 6 => 'soixante', 7 => 'soixante', 8 => 'quatre-vingt', 9 => 'quatre-vingt'];

    public static function convertir(int|float $montant, ?string $devise = null): string
    {
        $n = (int) round($montant);
        $texte = self::nombre($n);
        if ($devise === 'FCFA' || $devise === 'F CFA') {
            $texte .= ' francs CFA';
        } elseif ($devise) {
            $texte .= ' '.$devise;
        }

        return $texte;
    }

    public static function nombre(int $n): string
    {
        if ($n === 0) {
            return 'zéro';
        }
        if ($n < 0) {
            return 'moins '.self::nombre(-$n);
        }

        $parties = [];
        $milliards = intdiv($n, 1000000000);
        $n %= 1000000000;
        $millions = intdiv($n, 1000000);
        $n %= 1000000;
        $milliers = intdiv($n, 1000);
        $reste = $n % 1000;

        if ($milliards) {
            $parties[] = self::centaines($milliards).' milliard'.($milliards > 1 ? 's' : '');
        }
        if ($millions) {
            $parties[] = self::centaines($millions).' million'.($millions > 1 ? 's' : '');
        }
        if ($milliers) {
            // « mille » est invariable et ne prend pas « un » devant ; « cent » et « vingt » ne s'accordent pas devant « mille »
            $parties[] = $milliers === 1 ? 'mille' : self::centaines($milliers, true).' mille';
        }
        if ($reste) {
            $parties[] = self::centaines($reste);
        }

        return implode(' ', $parties);
    }

    protected static function centaines(int $n, bool $devantMille = false): string
    {
        $c = intdiv($n, 100);
        $r = $n % 100;
        $texte = '';
        if ($c) {
            $texte = $c === 1 ? 'cent' : self::UNITES[$c].' cent'.($r === 0 && ! $devantMille ? 's' : '');
        }
        if ($r) {
            $texte .= ($texte ? ' ' : '').self::dizaines($r, $devantMille);
        }

        return $texte;
    }

    protected static function dizaines(int $n, bool $devantMille = false): string
    {
        if ($n < 20) {
            return self::UNITES[$n];
        }
        $d = intdiv($n, 10);
        $u = $n % 10;

        if ($d === 7 || $d === 9) {
            if ($d === 7 && $u === 1) {
                return 'soixante et onze';
            }

            return self::DIZAINES[$d].'-'.self::UNITES[10 + $u];
        }
        if ($u === 0) {
            return $d === 8 ? ($devantMille ? 'quatre-vingt' : 'quatre-vingts') : self::DIZAINES[$d];
        }
        if ($u === 1 && $d !== 8) {
            return self::DIZAINES[$d].' et un';
        }

        return self::DIZAINES[$d].'-'.self::UNITES[$u];
    }
}
