<?php

namespace Database\Seeders;

use App\Models\Bloc;
use Illuminate\Database\Seeder;

class BlocSeeder extends Seeder
{
    public function run(): void
    {
        $blocs = [
            ['nom' => 'Urgences', 'code' => 'URG', 'type' => 'urgences', 'capacite' => 20, 'etage' => 'RDC', 'couleur' => 'red', 'description' => 'Accueil des urgences vitales et traumatologiques, 24h/24.', 'lits' => 8],
            ['nom' => 'Médecine générale', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 25, 'etage' => '1', 'couleur' => 'blue', 'description' => 'Consultations générales, suivi et bilans.', 'lits' => 6],
            ['nom' => 'Pédiatrie', 'code' => 'PED', 'type' => 'pediatrie', 'capacite' => 15, 'etage' => '1', 'couleur' => 'cyan', 'description' => 'Nourrissons, enfants et adolescents.', 'lits' => 6],
            ['nom' => 'Maternité', 'code' => 'MAT', 'type' => 'maternite', 'capacite' => 12, 'etage' => '2', 'couleur' => 'rose', 'description' => 'Gynécologie, obstétrique et suites de couches.', 'lits' => 8],
            ['nom' => 'Cardiologie', 'code' => 'CAR', 'type' => 'cardiologie', 'capacite' => 10, 'etage' => '2', 'couleur' => 'violet', 'description' => 'Pathologies cardiovasculaires, ECG, surveillance.', 'lits' => 4],
            ['nom' => 'Chirurgie & Traumatologie', 'code' => 'CHI', 'type' => 'traumatologie', 'capacite' => 12, 'etage' => '3', 'couleur' => 'amber', 'description' => 'Bloc opératoire, orthopédie et traumatologie.', 'lits' => 6],
        ];

        foreach ($blocs as $data) {
            $nbLits = $data['lits'];
            unset($data['lits']);
            $bloc = Bloc::updateOrCreate(['code' => $data['code']], $data + ['actif' => true]);

            if ($bloc->lits()->count() === 0) {
                for ($i = 1; $i <= $nbLits; $i++) {
                    $bloc->lits()->create([
                        'numero' => $bloc->code.'-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                        'chambre' => $bloc->code.'-'.ceil($i / 2),
                        'statut' => 'libre',
                    ]);
                }
            }
        }
    }
}
