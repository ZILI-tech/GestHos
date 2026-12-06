<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\JournalActivite;
use App\Models\MedicamentStock;
use App\Models\Paiement;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Services\FacturationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Montants au franc entier : une part d'assurance en pourcentage ne laisse plus de centimes (cas « Ali Moussa » :
 * 45 % de 5 050 F = 2 272,50 F, d'où un reste de 0,50 F affiché « 1 F » mais impossible à encaisser).
 */
class ArrondiFrancTest extends TestCase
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
        $patient = User::factory()->patient()->create(['name' => 'Ali Moussa', 'assurance_nom' => null, 'taux_couverture' => 0]);
        $this->dossier = Dossier::create([
            'patient_id' => $patient->id, 'code_acces' => 'PAT-ALI001', 'pin' => '3333', 'statut' => StatutDossier::GueriLibere,
            'bloc_id' => $bloc->id, 'medecin_id' => $medecin->id, 'taken_at' => now()->subHour(), 'statut_medical_at' => now(),
        ]);
        // Consultation 5 000 + 1 paracétamol à 50 F = 5 050 F
        $para = MedicamentStock::create(['nom_molecule' => 'Paracétamol', 'forme_dosage' => 'Comprimé 500 mg', 'qte_stock_centrale' => 100, 'prix_unitaire' => 50]);
        $ord = $this->dossier->ordonnances()->create(['medecin_id' => $medecin->id, 'statut' => 'delivree']);
        $ord->lignes()->create(['medicament_stock_id' => $para->id, 'quantite' => 1, 'quantite_delivree' => 1]);
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0]);
    }

    protected function facture(): Facture
    {
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier))->assertRedirect();

        return Facture::firstOrFail();
    }

    public function test_la_part_d_assurance_est_arrondie_au_franc_et_le_reste_se_solde(): void
    {
        $f = $this->facture();
        $this->assertEquals(5050, (float) $f->total);

        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $f), ['assurance_nom' => 'INAM', 'assurance_mode' => 'taux', 'assurance_valeur' => 45])
            ->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertEquals(2273, (float) $f->part_assurance, '2 272,50 arrondi au franc supérieur');
        $this->assertEquals(2777, (float) $f->reste_a_charge);

        // Le patient règle 2 777 F en deux fois : la facture est soldée, sans reste fantôme
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 2000, 'mode' => 'especes'])->assertSessionHasNoErrors();
        $this->actingAs($this->caissier)->get(route('caisse.factures.show', $f))->assertOk()->assertSee('value="777"', false);
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 777, 'mode' => 'especes'])->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertSame('payee', $f->statut);
        $this->assertEquals(0, $f->resteDu());

        // Montant fixe à centimes : arrondi lui aussi
        $f2 = Facture::create(['numero' => 'FAC-TEST-1', 'dossier_id' => $this->dossier->id, 'total' => 1000, 'part_assurance' => 0, 'reste_a_charge' => 1000, 'montant_paye' => 0, 'statut' => 'emise']);
        app(FacturationService::class)->appliquerAssurance($f2, 'Mutuelle', null, 'montant', 333.6, $this->caissier);
        $this->assertEquals(334, (float) $f2->fresh()->part_assurance);
        $this->assertEquals(666, (float) $f2->fresh()->reste_a_charge);
    }

    public function test_les_paiements_se_saisissent_en_francs_entiers(): void
    {
        $f = $this->facture();
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => '100.50', 'mode' => 'especes'])
            ->assertSessionHasErrors(['montant' => 'Le montant se saisit en francs entiers (sans centimes).']);
        $this->assertSame(0, Paiement::count());
    }

    public function test_une_facture_ancienne_a_centimes_est_debloquee_par_la_migration(): void
    {
        // Facture émise avant l'arrondi : part 2 272,50, reste 2 777,50 ; le patient a payé 2 777 → reste 0,50 bloqué
        $f = $this->facture();
        $f->update(['assurance_nom' => 'INAM', 'assurance_mode' => 'taux', 'taux_couverture' => 45, 'part_assurance' => 2272.50, 'reste_a_charge' => 2777.50]);
        Paiement::create(['numero_recu' => Paiement::prochainNumero(), 'facture_id' => $f->id, 'session_caisse_id' => SessionCaisse::firstOrFail()->id,
            'caissier_id' => $this->caissier->id, 'montant' => 2777, 'mode' => 'mobile_money']);
        $f->update(['montant_paye' => 2777, 'statut' => 'partielle']);
        $f->refresh();
        $this->assertSame('partielle', $f->statut);
        $this->assertEquals(0.5, $f->resteDu());
        $datePaiement = Paiement::firstOrFail()->created_at;

        // Correction des factures existantes (migration 2026_10_14_000002)
        $this->travel(5)->minutes();
        (require database_path('migrations/2026_10_14_000002_arrondir_factures_au_franc.php'))->up();

        $f->refresh();
        $this->assertSame('payee', $f->statut);
        $this->assertEquals(2273, (float) $f->part_assurance);
        $this->assertEquals(2777, (float) $f->reste_a_charge);
        $this->assertEquals(0, $f->resteDu());
        $this->assertEquals($datePaiement->toDateTimeString(), $f->payee_at->toDateTimeString(), 'Soldée à la date du dernier paiement.');
        $journal = JournalActivite::where('action', 'facture.arrondi')->firstOrFail();
        $this->assertStringContainsString('reste dû 0,50 → 0', $journal->description);
        $this->assertStringContainsString('soldée', $journal->description);

        // Une facture déjà au franc n'est pas touchée
        $this->assertFalse(app(FacturationService::class)->arrondirAuFranc($f));
        $this->assertSame(1, JournalActivite::where('action', 'facture.arrondi')->count());
    }

    public function test_un_encaissement_sur_une_facture_a_centimes_la_corrige_d_abord(): void
    {
        $f = $this->facture();
        $f->update(['assurance_nom' => 'INAM', 'assurance_mode' => 'taux', 'taux_couverture' => 45, 'part_assurance' => 2272.50, 'reste_a_charge' => 2777.50]);

        // Reste 2 777,50 : le caissier encaisse 2 777 F, la facture est d'abord ramenée au franc puis soldée
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 2777, 'mode' => 'especes'])->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertSame('payee', $f->statut);
        $this->assertEquals(2777, (float) $f->montant_paye);
        $this->assertSame(1, JournalActivite::where('action', 'facture.arrondi')->count());
    }
}
