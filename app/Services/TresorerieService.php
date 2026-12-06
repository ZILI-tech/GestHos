<?php

namespace App\Services;

use App\Models\AvanceSalaire;
use App\Models\BulletinPaie;
use App\Models\Paiement;
use Illuminate\Support\Carbon;

/**
 * Trésorerie par moyen de paiement (comptabilité) : pour les espèces, le Mobile Money, la carte bancaire,
 * le chèque et le virement — encaissements des patients, décaissements (salaires annoncés, avances versées)
 * et solde, sur une période et en cumul.
 */
class TresorerieService
{
    /** Moyens toujours affichés, même sans mouvement. */
    public const PRINCIPAUX = ['especes', 'mobile_money', 'carte'];

    /**
     * @return array<string, array{mode:string, libelle:string, entrees:float, nb_entrees:int, salaires:float, avances:float, sorties:float, solde:float, solde_cumule:float}>
     */
    public function soldesParMode(?Carbon $debut = null, ?Carbon $fin = null): array
    {
        $periode = $this->mouvements($debut, $fin);
        $cumul = $this->mouvements(null, null);

        $lignes = [];
        // Espèces, Mobile Money et carte bancaire d'abord, puis les autres moyens
        $modes = array_merge(array_flip(self::PRINCIPAUX), Paiement::MODES);
        foreach ($modes as $mode => $libelle) {
            $libelle = Paiement::MODES[$mode] ?? $mode;
            $p = $periode[$mode] ?? ['entrees' => 0, 'nb' => 0, 'salaires' => 0, 'avances' => 0];
            $c = $cumul[$mode] ?? ['entrees' => 0, 'nb' => 0, 'salaires' => 0, 'avances' => 0];
            $sorties = $p['salaires'] + $p['avances'];
            if (! in_array($mode, self::PRINCIPAUX, true) && $p['entrees'] == 0 && $sorties == 0 && $c['entrees'] == 0 && ($c['salaires'] + $c['avances']) == 0) {
                continue;
            }
            $lignes[$mode] = [
                'mode' => $mode,
                'libelle' => $libelle,
                'entrees' => $p['entrees'],
                'nb_entrees' => $p['nb'],
                'salaires' => $p['salaires'],
                'avances' => $p['avances'],
                'sorties' => $sorties,
                'solde' => round($p['entrees'] - $sorties, 2),
                'solde_cumule' => round($c['entrees'] - $c['salaires'] - $c['avances'], 2),
            ];
        }

        return $lignes;
    }

    /** @return array<string, array{entrees:float, nb:int, salaires:float, avances:float}> */
    protected function mouvements(?Carbon $debut, ?Carbon $fin): array
    {
        $entrees = Paiement::query()
            ->when($debut, fn ($q) => $q->whereBetween('created_at', [$debut, $fin]))
            ->selectRaw('mode, SUM(montant) as total, COUNT(*) as nb')->groupBy('mode')->get();
        $salaires = BulletinPaie::where('statut', 'annonce')
            ->when($debut, fn ($q) => $q->whereBetween('annonce_at', [$debut, $fin]))
            ->selectRaw('mode_versement as mode, SUM(net_a_payer) as total')->groupBy('mode_versement')->get();
        $avances = AvanceSalaire::whereNotNull('versee_at')
            ->when($debut, fn ($q) => $q->whereBetween('versee_at', [$debut, $fin]))
            ->selectRaw('mode_versement as mode, SUM(montant) as total')->groupBy('mode_versement')->get();

        $m = [];
        foreach ($entrees as $r) {
            $m[$r->mode]['entrees'] = (float) $r->total;
            $m[$r->mode]['nb'] = (int) $r->nb;
        }
        foreach ($salaires as $r) {
            $m[$r->mode ?? 'virement']['salaires'] = (float) $r->total;
        }
        foreach ($avances as $r) {
            $m[$r->mode ?? 'especes']['avances'] = (float) $r->total;
        }

        return array_map(fn ($v) => $v + ['entrees' => 0.0, 'nb' => 0, 'salaires' => 0.0, 'avances' => 0.0], $m);
    }
}
