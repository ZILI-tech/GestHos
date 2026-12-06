<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Dossier;
use App\Models\MedicamentLot;
use App\Models\MedicamentStock;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Module 5 — pharmacie : règle FEFO, exclusion des périmés, traçabilité, délivrance d'ordonnance.
 */
class PharmacieStockTest extends TestCase
{
    use RefreshDatabase;

    protected MedicamentStock $med;

    protected User $pharmacien;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pharmacien = User::factory()->pharmacien()->create();
        $this->med = MedicamentStock::create(['nom_molecule' => 'Amoxicilline', 'forme_dosage' => '500 mg', 'seuil_alerte_rupture' => 10, 'prix_unitaire' => 150]);
        // Lot périmé (doit être ignoré), lot proche (servi en premier), lot lointain
        MedicamentLot::create(['medicament_stock_id' => $this->med->id, 'numero_lot' => 'PERIME', 'quantite_initiale' => 20, 'quantite' => 20, 'date_expiration' => today()->subDay()]);
        MedicamentLot::create(['medicament_stock_id' => $this->med->id, 'numero_lot' => 'PROCHE', 'quantite_initiale' => 5, 'quantite' => 5, 'date_expiration' => today()->addDays(30)]);
        MedicamentLot::create(['medicament_stock_id' => $this->med->id, 'numero_lot' => 'LOIN', 'quantite_initiale' => 50, 'quantite' => 50, 'date_expiration' => today()->addYear()]);
        $this->med->recalculerStock();
    }

    public function test_la_sortie_fefo_prend_d_abord_le_lot_qui_perime_le_plus_tot_et_ignore_les_perimes(): void
    {
        $service = app(StockService::class);
        $service->sortirFefo($this->med, 8, 'Test', null, $this->pharmacien);

        $this->assertSame(20, MedicamentLot::where('numero_lot', 'PERIME')->value('quantite'), 'Le lot périmé ne doit jamais être servi.');
        $this->assertSame(0, MedicamentLot::where('numero_lot', 'PROCHE')->value('quantite'));
        $this->assertSame(47, MedicamentLot::where('numero_lot', 'LOIN')->value('quantite'));
        $this->assertSame(67, $this->med->fresh()->qte_stock_centrale);
        $this->assertSame(2, $this->med->mouvements()->where('type_mouvement', 'sortie')->count(), 'Un mouvement par lot touché.');
    }

    public function test_la_sortie_echoue_si_le_stock_utilisable_est_insuffisant(): void
    {
        $this->expectException(RuntimeException::class);
        app(StockService::class)->sortirFefo($this->med, 56, 'Trop', null, $this->pharmacien); // 55 utilisables (5 + 50)
    }

    public function test_le_retrait_d_un_lot_perime_est_trace(): void
    {
        $lot = MedicamentLot::where('numero_lot', 'PERIME')->firstOrFail();
        $this->actingAs($this->pharmacien)->post(route('pharmacie.lots.perime', $lot))->assertSessionHasNoErrors();

        $this->assertSame(0, $lot->fresh()->quantite);
        $this->assertTrue($this->med->mouvements()->where('type_mouvement', 'perime')->exists());
        $this->assertSame(55, $this->med->fresh()->qte_stock_centrale);
    }

    public function test_la_reception_d_un_lot_augmente_le_stock(): void
    {
        $this->actingAs($this->pharmacien)->post(route('pharmacie.lots.store', $this->med), [
            'numero_lot' => 'NEW-01', 'quantite' => 100, 'date_expiration' => today()->addMonths(6)->toDateString(), 'fournisseur' => 'Test',
        ])->assertSessionHasNoErrors();

        $this->assertSame(175, $this->med->fresh()->qte_stock_centrale);
        $this->assertTrue($this->med->mouvements()->where('type_mouvement', 'entree')->where('quantite', 100)->exists());
    }

    public function test_la_delivrance_partielle_laisse_l_ordonnance_ouverte(): void
    {
        $patient = User::factory()->patient()->create();
        $medecin = User::factory()->medecin()->create();
        $dossier = Dossier::create(['patient_id' => $patient->id, 'code_acces' => 'PAT-ORD001', 'pin' => '0000', 'statut' => StatutDossier::EnCours, 'medecin_id' => $medecin->id]);
        $ord = $dossier->ordonnances()->create(['medecin_id' => $medecin->id]);
        $ligne = $ord->lignes()->create(['medicament_stock_id' => $this->med->id, 'quantite' => 10]);

        $this->actingAs($this->pharmacien)->post(route('pharmacie.ordonnances.delivrer', $ord), ['quantites' => [$ligne->id => 4]])->assertSessionHasNoErrors();
        $this->assertSame('partielle', $ord->fresh()->statut);
        $this->assertSame(4, $ligne->fresh()->quantite_delivree);

        $this->actingAs($this->pharmacien)->post(route('pharmacie.ordonnances.delivrer', $ord), ['quantites' => [$ligne->id => 99]])->assertSessionHasNoErrors();
        $this->assertSame('delivree', $ord->fresh()->statut);
        $this->assertSame(10, $ligne->fresh()->quantite_delivree, 'La délivrance est plafonnée au reste à délivrer.');
        $this->assertSame(65, $this->med->fresh()->qte_stock_centrale, 'Stock : 55 utilisables + 20 périmés = 75 avant, 65 après 10 sorties.');
    }

    public function test_le_tableau_de_bord_pharmacie_affiche_les_alertes(): void
    {
        $this->actingAs($this->pharmacien)->get(route('pharmacie.dashboard'))
            ->assertOk()
            ->assertSee('PERIME')
            ->assertSee('PROCHE');
    }
}
