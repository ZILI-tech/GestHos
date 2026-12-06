<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\Hospitalisation;
use App\Models\Lit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Caisse : tiers-payant saisi à la facture (nom + part), suivi payé / soldé / reste, nuitées d'hospitalisation.
 */
class CaisseAssuranceTest extends TestCase
{
    use RefreshDatabase;

    protected User $caissier;

    protected Dossier $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gesthos.tarif_consultation' => 10000, 'gesthos.tarif_nuitee' => 15000]);
        $this->caissier = User::factory()->caissier()->create();
        $bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $medecin = User::factory()->medecin()->create(['bloc_id' => $bloc->id]);
        $patient = User::factory()->patient()->create(['name' => 'Afi Kodjo', 'assurance_nom' => null, 'taux_couverture' => 0]);
        $this->dossier = Dossier::create([
            'patient_id' => $patient->id, 'code_acces' => 'PAT-ASSU01', 'pin' => '1111', 'statut' => StatutDossier::GueriLibere,
            'bloc_id' => $bloc->id, 'medecin_id' => $medecin->id, 'taken_at' => now()->subHour(), 'statut_medical_at' => now(),
        ]);
    }

    protected function facture(): Facture
    {
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier))->assertRedirect();

        return Facture::firstOrFail();
    }

    public function test_la_caisse_renseigne_le_nom_et_la_part_de_l_assurance_en_pourcentage_ou_en_montant(): void
    {
        $f = $this->facture();
        $this->assertEquals(10000, (float) $f->reste_a_charge, 'Sans assurance, le patient paie tout.');

        // Pourcentage
        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $f), [
            'assurance_nom' => 'INAM', 'numero_assurance' => 'INAM-123', 'assurance_mode' => 'taux', 'assurance_valeur' => 80, 'memoriser' => 1,
        ])->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertSame('INAM', $f->assurance_nom);
        $this->assertEquals(8000, (float) $f->part_assurance);
        $this->assertEquals(2000, (float) $f->reste_a_charge);
        $this->assertSame('INAM', $this->dossier->patient->fresh()->assurance_nom, 'Mémorisé sur la fiche patient.');
        $this->assertSame(80, $this->dossier->patient->fresh()->taux_couverture);

        // Montant fixe
        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $f), [
            'assurance_nom' => 'Mutuelle Santé Plus', 'assurance_mode' => 'montant', 'assurance_valeur' => 6500,
        ])->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertEquals(6500, (float) $f->part_assurance);
        $this->assertEquals(3500, (float) $f->reste_a_charge);
        $this->assertSame('montant', $f->assurance_mode);

        // La saisie de la caisse survit à une régénération de la facture
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier));
        $this->assertEquals(6500, (float) $f->fresh()->part_assurance);

        // Taux > 100 % refusé
        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $f), ['assurance_nom' => 'X', 'assurance_mode' => 'taux', 'assurance_valeur' => 120])
            ->assertSessionHasErrors('assurance_valeur');

        $this->actingAs($this->caissier)->get(route('caisse.factures.show', $f))->assertOk()
            ->assertSee('Mutuelle Santé Plus')->assertSee('Assurance / tiers-payant')->assertSee('Suivi du paiement');
    }

    public function test_la_part_assurance_ne_peut_pas_rendre_le_deja_paye_superieur_au_du(): void
    {
        $f = $this->facture();
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0]);
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 5000, 'mode' => 'especes']);

        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $f), ['assurance_nom' => 'INAM', 'assurance_mode' => 'taux', 'assurance_valeur' => 80])
            ->assertSessionHasErrors('assurance_valeur');
        $this->assertEquals(10000, (float) $f->fresh()->reste_a_charge);

        // 50 % : le reste à charge (5 000) est exactement couvert → facture soldée
        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $f), ['assurance_nom' => 'INAM', 'assurance_mode' => 'taux', 'assurance_valeur' => 50])
            ->assertSessionHasNoErrors();
        $this->assertSame('payee', $f->fresh()->statut);
        $this->assertSame('Soldée', $f->fresh()->statutLabel());
    }

    public function test_suivi_des_paiements_paye_solde_reste(): void
    {
        $f = $this->facture();
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0]);
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 4000, 'mode' => 'mobile_money']);

        $this->actingAs($this->caissier)->get(route('caisse.suivi'))->assertOk()
            ->assertSee('Afi Kodjo')->assertSee('4 000')->assertSee('6 000')->assertSee('Partiel');

        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 6000, 'mode' => 'especes']);
        $this->actingAs($this->caissier)->get(route('caisse.suivi'))->assertOk()->assertDontSee('Afi Kodjo');
        $this->actingAs($this->caissier)->get(route('caisse.suivi', ['etat' => 'soldes']))->assertOk()->assertSee('Afi Kodjo')->assertSee('Soldé');

        // La comptabilité consulte le même suivi
        $this->actingAs(User::factory()->comptable()->create())->get(route('compta.suivi', ['etat' => 'tous']))->assertOk()->assertSee('Afi Kodjo');
    }

    public function test_les_nuitees_restent_facturees_apres_la_liberation_du_lit(): void
    {
        $lit = Lit::create(['bloc_id' => $this->dossier->bloc_id, 'numero' => 'MED-01', 'statut' => 'libre']);
        $this->dossier->update(['statut' => StatutDossier::EnCours]);
        $this->travelTo(now()->subDays(3)->setTime(20, 0));
        $this->actingAs($this->dossier->medecin)->post(route('medecin.dossiers.lit', $this->dossier), ['lit_id' => $lit->id])->assertSessionHasNoErrors();
        $this->travelBack();

        $this->assertSame('occupe', $lit->fresh()->statut);
        $this->assertSame(1, Hospitalisation::count());

        // Sortie : tant que les nuitées ne sont pas facturées et payées, le secrétariat ne peut pas remettre le dossier
        $this->dossier->update(['statut' => StatutDossier::GueriLibere]);
        $secretaire = User::factory()->secretaire()->create();
        $this->actingAs($secretaire)->post(route('secretariat.dossiers.deverrouiller', $this->dossier), ['code' => '1111']);
        $this->actingAs($secretaire)->post(route('secretariat.dossiers.remettre', $this->dossier))->assertSessionHasErrors('facturation');
        $this->assertSame('occupe', $lit->fresh()->statut);

        // La caisse facture le séjour en cours (3 nuitées) et encaisse
        $f = $this->facture();
        $ligne = $f->lignes->firstWhere('type', 'hospitalisation');
        $this->assertNotNull($ligne);
        $this->assertSame(3, $ligne->quantite);
        $this->assertEquals(45000, (float) $ligne->montant);
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0]);
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => $f->resteDu(), 'mode' => 'especes'])->assertSessionHasNoErrors();

        // Remise : le lit est libéré, le séjour clos ; les nuitées restent sur la facture
        $this->actingAs($secretaire)->post(route('secretariat.dossiers.remettre', $this->dossier))->assertRedirect(route('secretariat.dashboard'));
        $this->assertSame('desinfection', $lit->fresh()->statut);
        $this->assertNotNull(Hospitalisation::first()->fin_at);
        $f = $this->facture();
        $this->assertSame(3, $f->lignes->firstWhere('type', 'hospitalisation')->quantite);
        $this->assertEquals(10000 + 45000, (float) $f->total);
    }
}
