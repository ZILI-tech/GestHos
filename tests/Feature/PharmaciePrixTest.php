<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Dossier;
use App\Models\MedicamentStock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pharmacie : le pharmacien voit les prix unitaires et les prix totaux de l'ordonnance.
 */
class PharmaciePrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_ordonnance_affiche_prix_unitaires_et_totaux(): void
    {
        $pharmacien = User::factory()->pharmacien()->create();
        $medecin = User::factory()->medecin()->create();
        $dossier = Dossier::create(['patient_id' => User::factory()->patient()->create()->id, 'code_acces' => 'PAT-PRIX01', 'pin' => '1234', 'statut' => StatutDossier::EnCours, 'medecin_id' => $medecin->id]);

        $amox = MedicamentStock::create(['nom_molecule' => 'Amoxicilline', 'forme_dosage' => 'Gélule 500mg', 'prix_unitaire' => 125, 'seuil_alerte_rupture' => 1]);
        $amox->lots()->create(['numero_lot' => 'L1', 'quantite_initiale' => 100, 'quantite' => 100, 'date_expiration' => now()->addYear()]);
        $amox->recalculerStock();
        $sirop = MedicamentStock::create(['nom_molecule' => 'Sirop toux', 'prix_unitaire' => 1750, 'seuil_alerte_rupture' => 1]);
        $sirop->lots()->create(['numero_lot' => 'S1', 'quantite_initiale' => 10, 'quantite' => 10, 'date_expiration' => now()->addYear()]);
        $sirop->recalculerStock();

        $ord = $dossier->ordonnances()->create(['medecin_id' => $medecin->id, 'statut' => 'en_attente']);
        $ord->lignes()->create(['medicament_stock_id' => $amox->id, 'quantite' => 12]);  // 12 × 125 = 1 500
        $ord->lignes()->create(['medicament_stock_id' => $sirop->id, 'quantite' => 2]);  // 2 × 1 750 = 3 500

        $this->assertEquals(5000, $ord->fresh('lignes.medicament')->montantPrescrit());

        $this->actingAs($pharmacien)->get(route('pharmacie.ordonnances.show', $ord))->assertOk()
            ->assertSee('P.U.')->assertSee('Prix total')
            ->assertSee('125')->assertSee('1 500')->assertSee('1 750')->assertSee('3 500')->assertSee('5 000');

        $this->actingAs($pharmacien)->get(route('pharmacie.ordonnances.index'))->assertOk()->assertSee('5 000');

        // Après délivrance partielle, le montant déjà délivré est affiché
        $this->actingAs($pharmacien)->post(route('pharmacie.ordonnances.delivrer', $ord), ['quantites' => [$ord->lignes[0]->id => 4, $ord->lignes[1]->id => 0]])->assertSessionHasNoErrors();
        $this->assertEquals(500, $ord->fresh('lignes.medicament')->montantDelivre());
        $this->actingAs($pharmacien)->get(route('pharmacie.ordonnances.show', $ord))->assertSee('Déjà délivré')->assertSee('4 500');
    }
}
