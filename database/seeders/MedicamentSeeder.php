<?php

namespace Database\Seeders;

use App\Models\MedicamentLot;
use App\Models\MedicamentStock;
use App\Models\MouvementStock;
use App\Models\User;
use Illuminate\Database\Seeder;

class MedicamentSeeder extends Seeder
{
    public function run(): void
    {
        $pharmacien = User::where('email', 'pharmacie@gesthos.tg')->first();

        $data = [
            ['code_barre' => '340093000001', 'nom_molecule' => 'Paracétamol', 'forme_dosage' => 'Comprimé 500 mg', 'categorie' => 'antalgique', 'seuil_alerte_rupture' => 50, 'prix_unitaire' => 50, 'lots' => [
                ['numero_lot' => 'PARA-2026A', 'quantite' => 120, 'date_expiration' => now()->addDays(20), 'fournisseur' => 'Pharma Togo', 'prix_achat' => 25],
                ['numero_lot' => 'PARA-2027B', 'quantite' => 800, 'date_expiration' => now()->addMonths(18), 'fournisseur' => 'Pharma Togo', 'prix_achat' => 25],
            ]],
            ['code_barre' => '340093000002', 'nom_molecule' => 'Amoxicilline', 'forme_dosage' => 'Gélule 500 mg', 'categorie' => 'antibiotique', 'seuil_alerte_rupture' => 40, 'prix_unitaire' => 150, 'lots' => [
                ['numero_lot' => 'AMOX-OLD', 'quantite' => 30, 'date_expiration' => now()->subDays(10), 'fournisseur' => 'MediSupply', 'prix_achat' => 70],
                ['numero_lot' => 'AMOX-2026', 'quantite' => 300, 'date_expiration' => now()->addMonths(8), 'fournisseur' => 'MediSupply', 'prix_achat' => 70],
            ]],
            ['code_barre' => '340093000003', 'nom_molecule' => 'Ibuprofène', 'forme_dosage' => 'Comprimé 400 mg', 'categorie' => 'anti-inflammatoire', 'seuil_alerte_rupture' => 40, 'prix_unitaire' => 80, 'lots' => [
                ['numero_lot' => 'IBU-45D', 'quantite' => 60, 'date_expiration' => now()->addDays(45), 'fournisseur' => 'Pharma Togo', 'prix_achat' => 40],
                ['numero_lot' => 'IBU-2027', 'quantite' => 400, 'date_expiration' => now()->addYears(2), 'fournisseur' => 'Pharma Togo', 'prix_achat' => 40],
            ]],
            ['code_barre' => '340093000004', 'nom_molecule' => 'Oméprazole', 'forme_dosage' => 'Gélule 20 mg', 'categorie' => 'gastro', 'seuil_alerte_rupture' => 30, 'prix_unitaire' => 200, 'lots' => [
                ['numero_lot' => 'OMEP-01', 'quantite' => 12, 'date_expiration' => now()->addMonths(6), 'fournisseur' => 'MediSupply', 'prix_achat' => 90],
            ]],
            ['code_barre' => '340093000005', 'nom_molecule' => 'Artéméther + Luméfantrine', 'forme_dosage' => 'Comprimé 80/480 mg', 'categorie' => 'antipaludique', 'seuil_alerte_rupture' => 60, 'prix_unitaire' => 250, 'lots' => [
                ['numero_lot' => 'ACT-2026', 'quantite' => 240, 'date_expiration' => now()->addMonths(14), 'fournisseur' => 'Global Fund', 'prix_achat' => 120],
            ]],
            ['code_barre' => '340093000006', 'nom_molecule' => 'Métronidazole', 'forme_dosage' => 'Comprimé 500 mg', 'categorie' => 'antibiotique', 'seuil_alerte_rupture' => 40, 'prix_unitaire' => 100, 'lots' => [
                ['numero_lot' => 'METRO-00', 'quantite' => 0, 'date_expiration' => now()->addMonths(2), 'fournisseur' => 'MediSupply', 'prix_achat' => 45],
            ]],
            ['code_barre' => '340093000007', 'nom_molecule' => 'Sérum salé isotonique', 'forme_dosage' => 'Poche 500 ml', 'categorie' => 'soluté', 'seuil_alerte_rupture' => 30, 'prix_unitaire' => 1200, 'lots' => [
                ['numero_lot' => 'NACL-2027', 'quantite' => 150, 'date_expiration' => now()->addMonths(20), 'fournisseur' => 'Pharma Togo', 'prix_achat' => 600],
            ]],
            ['code_barre' => '340093000008', 'nom_molecule' => 'Amlodipine', 'forme_dosage' => 'Comprimé 5 mg', 'categorie' => 'cardiologie', 'seuil_alerte_rupture' => 30, 'prix_unitaire' => 120, 'lots' => [
                ['numero_lot' => 'AMLO-2026', 'quantite' => 200, 'date_expiration' => now()->addMonths(12), 'fournisseur' => 'MediSupply', 'prix_achat' => 55],
            ]],
            ['code_barre' => '340093000009', 'nom_molecule' => 'Metformine', 'forme_dosage' => 'Comprimé 850 mg', 'categorie' => 'diabète', 'seuil_alerte_rupture' => 30, 'prix_unitaire' => 90, 'lots' => [
                ['numero_lot' => 'METF-2026', 'quantite' => 260, 'date_expiration' => now()->addMonths(10), 'fournisseur' => 'MediSupply', 'prix_achat' => 40],
            ]],
            ['code_barre' => '340093000010', 'nom_molecule' => 'Salbutamol', 'forme_dosage' => 'Aérosol 100 µg/dose', 'categorie' => 'pneumologie', 'seuil_alerte_rupture' => 10, 'prix_unitaire' => 3500, 'lots' => [
                ['numero_lot' => 'SALB-2026', 'quantite' => 25, 'date_expiration' => now()->addMonths(16), 'fournisseur' => 'Pharma Togo', 'prix_achat' => 1800],
            ]],
            ['code_barre' => '340093000011', 'nom_molecule' => 'Sels de réhydratation orale', 'forme_dosage' => 'Sachet', 'categorie' => 'pédiatrie', 'seuil_alerte_rupture' => 50, 'prix_unitaire' => 100, 'lots' => [
                ['numero_lot' => 'SRO-2027', 'quantite' => 500, 'date_expiration' => now()->addYears(2), 'fournisseur' => 'UNICEF', 'prix_achat' => 30],
            ]],
            ['code_barre' => '340093000012', 'nom_molecule' => 'Ocytocine', 'forme_dosage' => 'Ampoule 10 UI', 'categorie' => 'maternité', 'seuil_alerte_rupture' => 20, 'prix_unitaire' => 800, 'lots' => [
                ['numero_lot' => 'OCYT-2026', 'quantite' => 40, 'date_expiration' => now()->addMonths(9), 'fournisseur' => 'MediSupply', 'prix_achat' => 400],
            ]],
        ];

        foreach ($data as $d) {
            $lots = $d['lots'];
            unset($d['lots']);
            $med = MedicamentStock::updateOrCreate(['code_barre' => $d['code_barre']], $d + ['visibilite_medecin' => true]);

            if ($med->lots()->count() > 0) {
                continue;
            }
            foreach ($lots as $l) {
                $lot = MedicamentLot::create($l + ['medicament_stock_id' => $med->id, 'quantite_initiale' => $l['quantite']]);
                if ($l['quantite'] > 0) {
                    MouvementStock::create([
                        'medicament_stock_id' => $med->id, 'medicament_lot_id' => $lot->id, 'user_id' => $pharmacien?->id,
                        'type_mouvement' => 'entree', 'quantite' => $l['quantite'], 'motif' => 'Stock initial — lot '.$l['numero_lot'],
                    ]);
                }
            }
            $med->recalculerStock();
        }
    }
}
