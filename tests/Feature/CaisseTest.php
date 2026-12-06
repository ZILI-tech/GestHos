<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\MedicamentStock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Module 6 — caisse : facture consolidée, tiers-payant, sessions et paiements multi-modes.
 */
class CaisseTest extends TestCase
{
    use RefreshDatabase;

    protected User $caissier;

    protected Dossier $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gesthos.tarif_consultation' => 5000]);

        $this->caissier = User::factory()->caissier()->create();
        $bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $medecin = User::factory()->medecin()->create(['bloc_id' => $bloc->id]);
        $patient = User::factory()->patient()->create(['assurance_nom' => 'INAM', 'taux_couverture' => 80]);

        $this->dossier = Dossier::create([
            'patient_id' => $patient->id, 'code_acces' => 'PAT-FACT01', 'pin' => '0000', 'statut' => StatutDossier::GueriLibere,
            'bloc_id' => $bloc->id, 'medecin_id' => $medecin->id, 'taken_at' => now()->subHour(), 'statut_medical_at' => now(),
        ]);
        $med = MedicamentStock::create(['nom_molecule' => 'Paracétamol', 'prix_unitaire' => 50, 'seuil_alerte_rupture' => 1]);
        $ord = $this->dossier->ordonnances()->create(['medecin_id' => $medecin->id, 'statut' => 'delivree']);
        $ord->lignes()->create(['medicament_stock_id' => $med->id, 'quantite' => 10, 'quantite_delivree' => 10]);
        $this->dossier->examens()->create(['medecin_id' => $medecin->id, 'type' => 'laboratoire', 'libelle' => 'NFS', 'prix' => 5000, 'statut' => 'publiee']);
    }

    public function test_la_facture_consolide_tous_les_frais_et_applique_le_tiers_payant(): void
    {
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier))->assertRedirect();

        $f = Facture::firstOrFail();
        // 5000 consultation + 10 × 50 médicaments + 5000 examen = 10 500
        $this->assertEquals(10500, (float) $f->total);
        $this->assertEquals(8400, (float) $f->part_assurance);   // 80 %
        $this->assertEquals(2100, (float) $f->reste_a_charge);   // ticket modérateur
        $this->assertSame('emise', $f->statut);
        $this->assertCount(3, $f->lignes);
        $this->assertMatchesRegularExpression('/^FAC-\d{4}-\d{6}$/', $f->numero);
    }

    public function test_l_encaissement_exige_une_session_ouverte_et_produit_un_recu(): void
    {
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier));
        $f = Facture::firstOrFail();

        // Sans session : refusé
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 2100, 'mode' => 'especes'])->assertSessionHasErrors('montant');

        // Ouverture de caisse
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 10000])->assertSessionHasNoErrors();
        // Double ouverture refusée
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0])->assertSessionHasErrors('fond_initial');

        // Paiement partiel mobile money puis solde en espèces
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 1000, 'mode' => 'mobile_money', 'reference' => 'TM-1'])->assertRedirect();
        $this->assertSame('partielle', $f->fresh()->statut);

        // Trop-perçu refusé
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 5000, 'mode' => 'especes'])->assertSessionHasErrors('montant');

        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 1100, 'mode' => 'especes'])->assertRedirect();
        $f->refresh();
        $this->assertSame('payee', $f->statut);
        $this->assertEquals(2100, (float) $f->montant_paye);
        $this->assertCount(2, $f->paiements);
        $this->assertMatchesRegularExpression('/^REC-\d{4}-\d{6}$/', $f->paiements->first()->numero_recu);

        // Le reçu est consultable
        $this->actingAs($this->caissier)->get(route('caisse.recus.show', $f->paiements->first()))->assertOk()->assertSee($f->numero);

        // Fermeture : espèces théoriques = 10 000 + 1 100 ; comptées 11 000 → écart -100
        $this->actingAs($this->caissier)->post(route('caisse.session.fermer'), ['montant_compte' => 11000])->assertRedirect();
        $session = $this->caissier->sessionsCaisse()->firstOrFail();
        $this->assertSame('fermee', $session->statut);
        $this->assertEquals(2100, (float) $session->total_encaisse);
        $this->assertEquals(-100, (float) $session->ecart);
    }

    public function test_une_facture_deja_encaissee_n_est_pas_regeneree(): void
    {
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier));
        $f = Facture::firstOrFail();
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0]);
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 500, 'mode' => 'carte']);

        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier));
        $this->assertSame(1, Facture::count());
        $this->assertEquals(500, (float) Facture::first()->montant_paye);
    }

    public function test_le_comptable_voit_la_consolidation_en_lecture_seule(): void
    {
        $comptable = User::factory()->comptable()->create();
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier));

        $this->actingAs($comptable)->get(route('compta.dashboard'))->assertOk();
        $this->actingAs($comptable)->get(route('compta.factures.index'))->assertOk()->assertSee(Facture::first()->numero);
        $this->actingAs($comptable)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0])->assertForbidden();
    }
}
