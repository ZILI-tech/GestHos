<?php

namespace App\Services;

use App\Models\Dossier;
use App\Models\Hospitalisation;
use App\Models\Lit;
use Illuminate\Support\Facades\DB;

/**
 * Hospitalisation : attribution / libération des lits et conservation des séjours facturables.
 */
class HospitalisationService
{
    /** Installe le patient dans un lit (en libérant l'éventuel lit précédent) et ouvre un séjour. */
    public function installer(Dossier $dossier, Lit $lit): Hospitalisation
    {
        return DB::transaction(function () use ($dossier, $lit) {
            $this->liberer($dossier);

            $lit->update(['statut' => 'occupe', 'dossier_id' => $dossier->id, 'occupe_depuis' => now()]);

            // Tarif de la catégorie du lit au moment de l'entrée (catégorie par défaut si le lit n'en a pas)
            return Hospitalisation::create([
                'dossier_id' => $dossier->id,
                'lit_id' => $lit->id,
                'bloc_id' => $lit->bloc_id,
                'lit_numero' => $lit->numero,
                'debut_at' => now(),
                'tarif_nuitee' => (int) round($lit->tarifNuitee()),
            ]);
        });
    }

    /** Libère le lit occupé par le dossier (désinfection) et clôt le séjour en cours. */
    public function liberer(Dossier $dossier, string $statutLit = 'desinfection'): void
    {
        DB::transaction(function () use ($dossier, $statutLit) {
            Hospitalisation::where('dossier_id', $dossier->id)->whereNull('fin_at')->update(['fin_at' => now()]);

            Lit::where('dossier_id', $dossier->id)->update(['statut' => $statutLit, 'dossier_id' => null, 'occupe_depuis' => null]);
        });
        $dossier->unsetRelation('lit');
    }

    /**
     * Lignes de facture d'hospitalisation : une ligne par séjour (lit), au nombre de nuits, au tarif de la catégorie du
     * lit à l'entrée. Un épisode d'hospitalisation est facturé au minimum le nombre de nuitées réglé (1 par défaut).
     *
     * @return array<int, array{type:string, libelle:string, quantite:int, prix_unitaire:float}>
     */
    public function lignesFacture(Dossier $dossier): array
    {
        $sejours = Hospitalisation::with('bloc')->where('dossier_id', $dossier->id)->orderBy('debut_at')->get();

        // Données antérieures à l'historisation des séjours : lit occupé sans séjour enregistré
        if ($sejours->isEmpty()) {
            $lit = Lit::with('bloc')->where('dossier_id', $dossier->id)->whereNotNull('occupe_depuis')->first();
            if (! $lit) {
                return [];
            }
            $sejour = new Hospitalisation([
                'lit_numero' => $lit->numero, 'bloc_id' => $lit->bloc_id, 'debut_at' => $lit->occupe_depuis,
                'tarif_nuitee' => (int) round($lit->tarifNuitee()),
            ]);
            $sejours = collect([$sejour->setRelation('bloc', $lit->bloc)]);
        }

        $lignes = [];
        foreach ($sejours as $s) {
            $lignes[] = [
                'type' => 'hospitalisation',
                'libelle' => sprintf('Hospitalisation — lit %s%s (du %s%s)', $s->lit_numero, $s->bloc ? ', '.$s->bloc->nom : '',
                    $s->debut_at->format('d/m/Y H:i'), $s->fin_at ? ' au '.$s->fin_at->format('d/m/Y H:i') : ', en cours'),
                'quantite' => $s->nuits(),
                'prix_unitaire' => (float) $s->tarif_nuitee,
            ];
        }

        // Minimum de nuitées facturées par hospitalisation (réglage du Directeur, 1 par défaut)
        $minimum = max(0, (int) config('gesthos.hospitalisation_minimum_nuitees', 1));
        $nuits = array_sum(array_column($lignes, 'quantite'));
        if ($nuits < $minimum) {
            $lignes[0]['quantite'] += $minimum - $nuits;
        }

        return array_values(array_filter($lignes, fn ($l) => $l['quantite'] > 0));
    }
}
