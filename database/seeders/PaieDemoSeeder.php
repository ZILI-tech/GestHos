<?php

namespace Database\Seeders;

use App\Models\HistoriqueSalaire;
use App\Models\ProfilSalarial;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Grille salariale de démonstration pour les comptes de démo (@gesthos.tg).
 * Sans effet sur les autres comptes et sur un employé dont le salaire est déjà fixé.
 *
 * php artisan db:seed --class=PaieDemoSeeder
 */
class PaieDemoSeeder extends Seeder
{
    public function run(): void
    {
        $directeur = User::where('email', 'chef@gesthos.tg')->first();

        $grille = [
            // email => [salaire, prime/jour de garde, niveau, statut, expérience, embauche, responsabilité, mode]
            'secretariat@gesthos.tg' => [135000, 3000, 'bac2', 'cdi', 4, '2022-03-01', 'aucune', 'mobile_money'],
            'medecin@gesthos.tg' => [520000, 12000, 'doctorat', 'cdi', 9, '2019-06-01', 'encadrement', 'virement'],
            'lawson@gesthos.tg' => [470000, 10000, 'doctorat', 'cdi', 6, '2021-01-15', 'aucune', 'virement'],
            'agbodjan@gesthos.tg' => [560000, 12000, 'specialisation', 'cdi', 11, '2017-09-01', 'chef_service', 'virement'],
            'dogbe@gesthos.tg' => [480000, 10000, 'doctorat', 'cdd', 5, '2023-02-01', 'aucune', 'virement'],
            'amegan@gesthos.tg' => [600000, 12000, 'specialisation', 'cdi', 14, '2016-04-01', 'chef_service', 'virement'],
            'pharmacie@gesthos.tg' => [380000, 6000, 'doctorat', 'cdi', 7, '2020-05-01', 'aucune', 'virement'],
            'labo@gesthos.tg' => [190000, 5000, 'licence', 'cdi', 5, '2021-07-01', 'aucune', 'mobile_money'],
            'caisse@gesthos.tg' => [140000, 3000, 'bac', 'cdi', 3, '2023-01-02', 'aucune', 'especes'],
            'compta@gesthos.tg' => [240000, 0, 'licence', 'cdi', 6, '2020-10-01', 'aucune', 'virement'],
        ];

        foreach ($grille as $email => [$salaire, $prime, $niveau, $statut, $exp, $embauche, $resp, $mode]) {
            $u = User::where('email', $email)->first();
            if (! $u || ProfilSalarial::where('user_id', $u->id)->exists()) {
                continue;
            }
            ProfilSalarial::create([
                'user_id' => $u->id, 'salaire_base' => $salaire, 'prime_garde_unitaire' => $prime, 'inclus_paie' => true,
                'niveau_etude' => $niveau, 'statut_emploi' => $statut, 'annees_experience' => $exp, 'date_embauche' => $embauche,
                'responsabilite' => $resp, 'temps_travail' => 100, 'mode_versement' => $mode, 'modifie_par' => $directeur?->id,
            ]);
            HistoriqueSalaire::create([
                'user_id' => $u->id, 'modifie_par' => $directeur?->id, 'motif' => 'Reprise initiale de la grille (démonstration)',
                'changements' => array_filter(['salaire_base' => [null, $salaire], 'prime_garde_unitaire' => $prime > 0 ? [null, $prime] : null]), 'source' => 'manuel', 'created_at' => now(),
            ]);
        }

        if ($directeur && ! ProfilSalarial::where('user_id', $directeur->id)->exists()) {
            ProfilSalarial::create(['user_id' => $directeur->id, 'salaire_base' => 0, 'inclus_paie' => false, 'responsabilite' => 'direction', 'statut_emploi' => 'cdi', 'temps_travail' => 100, 'mode_versement' => 'virement', 'modifie_par' => $directeur->id]);
        }
    }
}
