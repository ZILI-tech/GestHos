<?php

namespace Tests\Feature;

use App\Models\Facture;
use App\Models\MedicamentLot;
use App\Models\MedicamentStock;
use App\Models\MouvementStock;
use App\Models\Paiement;
use App\Models\User;
use App\Models\VenteComptoir;
use App\Services\TresorerieService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vente au comptoir de la pharmacie (sans ordonnance) : préparation avec sortie FEFO, encaissement à la caisse sur une
 * facture sans dossier, remise des médicaments, annulation avec retour en stock, contrôle des allergies du client.
 */
class VenteComptoirTest extends TestCase
{
    use RefreshDatabase;

    protected User $pharmacien;

    protected User $caissier;

    protected MedicamentStock $paracetamol;

    protected MedicamentStock $ibuprofene;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pharmacien = User::factory()->pharmacien()->create(['name' => 'Dede Koudjo']);
        $this->caissier = User::factory()->caissier()->create();
        $this->paracetamol = MedicamentStock::create(['nom_molecule' => 'Paracétamol', 'forme_dosage' => '500 mg', 'prix_unitaire' => 50]);
        MedicamentLot::create(['medicament_stock_id' => $this->paracetamol->id, 'numero_lot' => 'PARA-PROCHE', 'quantite_initiale' => 10, 'quantite' => 10, 'date_expiration' => today()->addMonth()]);
        MedicamentLot::create(['medicament_stock_id' => $this->paracetamol->id, 'numero_lot' => 'PARA-LOIN', 'quantite_initiale' => 100, 'quantite' => 100, 'date_expiration' => today()->addYear()]);
        MedicamentLot::create(['medicament_stock_id' => $this->paracetamol->id, 'numero_lot' => 'PARA-PERIME', 'quantite_initiale' => 30, 'quantite' => 30, 'date_expiration' => today()->subDay()]);
        $this->paracetamol->recalculerStock();
        $this->ibuprofene = MedicamentStock::create(['nom_molecule' => 'Ibuprofène', 'forme_dosage' => '400 mg', 'prix_unitaire' => 120]);
        MedicamentLot::create(['medicament_stock_id' => $this->ibuprofene->id, 'numero_lot' => 'IBU-1', 'quantite_initiale' => 20, 'quantite' => 20, 'date_expiration' => today()->addYear()]);
        $this->ibuprofene->recalculerStock();
    }

    protected function vendre(array $donnees = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->pharmacien)->post(route('pharmacie.ventes.store'), $donnees + [
            'client_nom' => 'Yao Mensah', 'client_telephone' => '+228 90 11 22 33',
            'lignes' => [['medicament_stock_id' => $this->paracetamol->id, 'quantite' => 16], ['medicament_stock_id' => $this->ibuprofene->id, 'quantite' => 10]],
        ]);
    }

    public function test_vente_preparee_encaissee_puis_remise(): void
    {
        $this->actingAs($this->pharmacien)->get(route('pharmacie.ventes.create'))->assertOk()->assertSee('Paracétamol')->assertDontSee('PARA-PERIME');

        $this->vendre()->assertSessionHasNoErrors();
        $vente = VenteComptoir::firstOrFail();
        $facture = $vente->facture;

        // Préparation : facture sans dossier, prix au franc, sortie FEFO (lot proche d'abord, périmé jamais)
        $this->assertSame('a_payer', $vente->statut);
        $this->assertNull($facture->dossier_id);
        $this->assertTrue($facture->estComptoir());
        $this->assertSame('Yao Mensah', $facture->nomClient());
        $this->assertEquals(16 * 50 + 10 * 120, (float) $facture->total);
        $this->assertEquals((float) $facture->total, (float) $facture->reste_a_charge);
        $this->assertSame(2, $facture->lignes()->count());
        $this->assertSame(0, MedicamentLot::where('numero_lot', 'PARA-PROCHE')->value('quantite'));
        $this->assertSame(94, MedicamentLot::where('numero_lot', 'PARA-LOIN')->value('quantite'));
        $this->assertSame(30, MedicamentLot::where('numero_lot', 'PARA-PERIME')->value('quantite'));
        $this->assertSame(3, MouvementStock::where('vente_comptoir_id', $vente->id)->where('type_mouvement', 'sortie')->count());
        $this->assertSame('Vente au comptoir à encaisser', $this->caissier->notifications()->firstOrFail()->data['titre']);
        $this->assertDatabaseHas('journal_activites', ['action' => 'pharmacie.vente_comptoir']);

        // Remise impossible avant paiement
        $this->actingAs($this->pharmacien)->post(route('pharmacie.ventes.remettre', $vente))->assertSessionHasErrors('vente');

        // Caisse : la vente apparaît, pas de tiers-payant
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 10000]);
        $this->actingAs($this->caissier)->get(route('caisse.dashboard'))->assertOk()->assertSee('Ventes de la pharmacie à encaisser')->assertSee('Yao Mensah');
        $this->actingAs($this->caissier)->get(route('caisse.factures.show', $facture))->assertOk()->assertSee('Vente au comptoir')->assertDontSee('Appliquer le tiers-payant');
        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $facture), ['assurance_choix' => 'autre', 'assurance_nom' => 'INAM', 'assurance_mode' => 'montant', 'assurance_valeur' => 500])
            ->assertSessionHasErrors('assurance_valeur');

        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $facture), ['montant' => 2000, 'mode' => 'especes'])->assertSessionHasNoErrors();
        $paiement = Paiement::firstOrFail();
        $this->assertSame('payee', $vente->fresh()->statut);
        $this->assertSame('payee', $facture->fresh()->statut);
        $this->assertSame('Vente payée — médicaments à remettre', $this->pharmacien->notifications()->firstOrFail()->data['titre']);
        $this->actingAs($this->caissier)->get(route('caisse.recus.show', $paiement))->assertOk()->assertSee('Client')->assertSee('Yao Mensah')->assertSee($vente->numero);

        // Pharmacie : le client attend, puis repart avec ses médicaments
        $this->actingAs($this->pharmacien)->get(route('pharmacie.dashboard'))->assertOk()->assertSee('Yao Mensah');
        $this->actingAs($this->pharmacien)->post(route('pharmacie.ventes.remettre', $vente))->assertSessionHasNoErrors();
        $this->assertSame('remise', $vente->fresh()->statut);
        $this->assertSame($this->pharmacien->id, $vente->fresh()->remise_par);

        // Comptabilité et trésorerie
        $comptable = User::factory()->comptable()->create();
        $this->actingAs($comptable)->get(route('compta.factures.index'))->assertOk()->assertSee('Yao Mensah')->assertSee('Pharmacie (comptoir)');
        $this->assertEquals(2000, app(TresorerieService::class)->soldesParMode()['especes']['entrees']);
    }

    public function test_vente_annulee_avant_paiement_remet_les_medicaments_dans_leurs_lots(): void
    {
        $this->vendre()->assertSessionHasNoErrors();
        $vente = VenteComptoir::firstOrFail();

        $this->actingAs($this->pharmacien)->post(route('pharmacie.ventes.annuler', $vente), ['motif' => 'Client reparti'])->assertSessionHasNoErrors();

        $this->assertSame('annulee', $vente->fresh()->statut);
        $this->assertSame('annulee', $vente->facture->fresh()->statut);
        $this->assertSame(10, MedicamentLot::where('numero_lot', 'PARA-PROCHE')->value('quantite'));
        $this->assertSame(100, MedicamentLot::where('numero_lot', 'PARA-LOIN')->value('quantite'));
        $this->assertSame(20, MedicamentLot::where('numero_lot', 'IBU-1')->value('quantite'));
        $this->assertSame(140, $this->paracetamol->fresh()->qte_stock_centrale, 'Stock central recalculé sur tous les lots, comme avant la vente');
        $this->assertSame(3, MouvementStock::where('vente_comptoir_id', $vente->id)->where('type_mouvement', 'retour')->count());
    }

    public function test_une_vente_payee_ne_peut_plus_etre_annulee(): void
    {
        $this->vendre()->assertSessionHasNoErrors();
        $vente = VenteComptoir::firstOrFail();
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0]);
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $vente->facture), ['montant' => 1000, 'mode' => 'mobile_money', 'reference' => 'TMONEY-1']);

        $this->assertSame('a_payer', $vente->fresh()->statut, 'Paiement partiel : la vente attend le solde');
        $this->actingAs($this->pharmacien)->post(route('pharmacie.ventes.annuler', $vente))->assertSessionHasErrors('vente');
        $this->assertSame(94, MedicamentLot::where('numero_lot', 'PARA-LOIN')->value('quantite'));
    }

    public function test_allergie_signalee_par_le_client_et_stock_insuffisant(): void
    {
        // Aspirine déclarée : l'ibuprofène (même famille) demande une confirmation
        $this->vendre(['allergies' => 'aspirine'])->assertSessionHasErrors('allergie');
        $this->assertSame(0, VenteComptoir::count());
        $this->assertSame(20, $this->ibuprofene->fresh()->qte_stock_centrale);

        $this->vendre(['allergies' => 'aspirine', 'confirmer_allergie' => '1'])->assertSessionHasNoErrors();
        $vente = VenteComptoir::firstOrFail();
        $this->assertSame('aspirine', $vente->allergies);
        $this->assertStringContainsString('anti-inflammatoires', $vente->alertes_allergie[0]);

        // Plus que le stock utilisable (lot périmé exclu) : refusée, rien ne sort
        $this->actingAs($this->pharmacien)->post(route('pharmacie.ventes.store'), [
            'client_nom' => 'Ama', 'lignes' => [['medicament_stock_id' => $this->ibuprofene->id, 'quantite' => 11]],
        ])->assertSessionHasErrors('lignes');
        $this->assertSame(1, VenteComptoir::count());
        $this->assertSame(1, Facture::count());
    }

    public function test_les_pages_de_la_pharmacie_et_le_menu(): void
    {
        $this->vendre()->assertSessionHasNoErrors();
        $vente = VenteComptoir::firstOrFail();
        $this->actingAs($this->pharmacien)->get(route('pharmacie.ventes.index'))->assertOk()->assertSee('Yao Mensah')->assertSee('À encaisser à la caisse');
        $this->actingAs($this->pharmacien)->get(route('pharmacie.ventes.show', $vente))->assertOk()->assertSee('PARA-PROCHE')->assertSee('Annuler la vente');
        $this->actingAs($this->pharmacien)->get(route('pharmacie.mouvements.index'))->assertOk()->assertSee($vente->numero);
        $this->actingAs($this->caissier)->get(route('pharmacie.ventes.index'))->assertForbidden();
    }
}
