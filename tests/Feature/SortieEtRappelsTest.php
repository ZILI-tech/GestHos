<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\ObservationMedicale;
use App\Models\User;
use App\Services\RappelRendezVousService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Rappels de rendez-vous, observations datées, dossier de sortie avec toute la facturation et remise bloquée tant que
 * le patient n'a pas tout réglé.
 */
class SortieEtRappelsTest extends TestCase
{
    use RefreshDatabase;

    protected User $medecin;

    protected User $patient;

    protected User $caissier;

    protected User $secretaire;

    protected Dossier $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gesthos.tarif_consultation' => 5000]);
        $bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $this->medecin = User::factory()->medecin()->create(['name' => 'Ama Lawson', 'bloc_id' => $bloc->id]);
        $this->patient = User::factory()->patient()->create(['name' => 'Kossi Agbeko']);
        $this->caissier = User::factory()->caissier()->create();
        $this->secretaire = User::factory()->secretaire()->create();
        $this->dossier = Dossier::create([
            'patient_id' => $this->patient->id, 'code_acces' => 'PAT-SORT01', 'pin' => '2222', 'statut' => StatutDossier::GueriSuivi,
            'bloc_id' => $bloc->id, 'medecin_id' => $this->medecin->id, 'taken_at' => now()->subDay(), 'statut_medical_at' => now(),
            'compte_rendu' => 'Évolution favorable.',
        ]);
    }

    public function test_rappels_du_rendez_vous_le_jour_j_et_une_heure_avant(): void
    {
        $this->travelTo(Carbon::parse('2026-11-10 06:00'));
        $this->dossier->update(['prochain_rdv' => Carbon::parse('2026-11-10 10:30')]);
        $service = app(RappelRendezVousService::class);

        // La veille / trop tôt : rien
        $this->assertSame(0, $service->envoyer());

        // Jour J à 7 h : médecin et patient alertés
        $this->travelTo(Carbon::parse('2026-11-10 07:05'));
        $this->assertSame(1, $service->envoyer());
        $this->assertSame('Rendez-vous aujourd\'hui', $this->patient->notifications()->firstOrFail()->data['titre']);
        $this->assertStringContainsString('10:30', $this->medecin->notifications()->firstOrFail()->data['message']);
        $this->assertStringContainsString('Kossi Agbeko', $this->medecin->notifications()->firstOrFail()->data['message']);
        $this->assertSame(0, $service->envoyer(), 'Pas de doublon');

        // Une heure avant : nouvelle alerte (niveau avertissement)
        $this->travelTo(Carbon::parse('2026-11-10 09:35'));
        $this->assertSame(1, $service->envoyer());
        $this->assertSame(2, $this->patient->notifications()->count());
        $this->assertSame(2, $this->medecin->notifications()->count());
        $n = $this->medecin->notifications()->get()->firstWhere('data.titre', 'Rendez-vous dans 1 heure');
        $this->assertSame('warning', $n->data['niveau']);
        $this->assertSame(0, $service->envoyer());

        // Le médecin fixe un nouveau rendez-vous : les rappels repartent à zéro
        $this->dossier->update(['prochain_rdv' => Carbon::parse('2026-11-17 09:00')]);
        $this->assertNull($this->dossier->fresh()->rdv_rappel_jour_at);
        $this->travelTo(Carbon::parse('2026-11-17 07:00'));
        $this->assertSame(1, $service->envoyer());
        $this->assertSame(3, $this->patient->notifications()->count());
    }

    public function test_les_rappels_partent_aussi_pendant_l_utilisation_de_l_appli(): void
    {
        $this->travelTo(Carbon::parse('2026-11-10 08:00'));
        $this->dossier->update(['prochain_rdv' => Carbon::parse('2026-11-10 08:45')]);
        $this->actingAs($this->secretaire)->getJson(route('notifications.flux'))->assertOk();
        $this->assertSame(2, $this->patient->notifications()->count(), 'Jour J + 1 h avant envoyés par l\'interrogation des notifications');
        $this->artisan('gesthos:rappels-rdv')->assertSuccessful();
    }

    public function test_observations_datees_au_fil_du_suivi(): void
    {
        $this->actingAs($this->medecin)->patch(route('medecin.dossiers.observations', $this->dossier), [
            'date_observation' => '2026-10-10 09:00', 'observations' => 'Toux sèche, sibilants.', 'diagnostic' => 'Asthme', 'code_cim' => 'CA23',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->medecin)->patch(route('medecin.dossiers.observations', $this->dossier), [
            'date_observation' => '2026-10-17 10:00', 'observations' => 'Nette amélioration.', 'diagnostic' => 'Asthme contrôlé',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, ObservationMedicale::count());
        $this->assertSame('Asthme contrôlé', $this->dossier->fresh()->diagnostic, 'Le dossier reprend la plus récente');

        // Correction d'une entrée par son auteur ; un autre médecin ne peut pas
        $premiere = ObservationMedicale::orderBy('date_observation')->first();
        $this->actingAs($this->medecin)->patch(route('medecin.dossiers.observations', $this->dossier), [
            'observation_id' => $premiere->id, 'date_observation' => '2026-10-10 09:00', 'observations' => 'Toux sèche, sibilants bilatéraux.', 'diagnostic' => 'Asthme',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, ObservationMedicale::count());
        $this->assertSame('Toux sèche, sibilants bilatéraux.', $premiere->fresh()->observations);
        $this->assertSame('Asthme contrôlé', $this->dossier->fresh()->diagnostic);

        $this->actingAs($this->medecin)->patch(route('medecin.dossiers.observations', $this->dossier), ['date_observation' => '2026-10-18 10:00'])->assertSessionHasErrors('observations');

        $this->actingAs($this->medecin)->get(route('medecin.dossiers.show', $this->dossier))->assertOk()
            ->assertSee('Suivi chronologique')->assertSee('Nette amélioration.')->assertSee('observationsDatees', false);
        $this->actingAs($this->medecin)->get(route('medecin.dossiers.imprimer', $this->dossier))->assertOk()
            ->assertSee('suivi chronologique')->assertSee('10/10/2026 09:00')->assertSee('17/10/2026 10:00');
    }

    public function test_remise_refusee_tant_que_la_facturation_n_est_pas_soldee(): void
    {
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.deverrouiller', $this->dossier), ['code' => '2222']);

        // Rien de facturé : bandeau + refus
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.show', $this->dossier))->assertOk()
            ->assertSee('Remise impossible : facturation non soldée')->assertSee('Actes pas encore facturés');
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.remettre', $this->dossier))->assertSessionHasErrors('facturation');

        // Facture partiellement payée : toujours refusé
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier));
        $f = Facture::firstOrFail();
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0]);
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 2000, 'mode' => 'especes']);
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.show', $this->dossier))->assertSee($f->numero)->assertSee('reste 3 000');
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.remettre', $this->dossier))->assertSessionHasErrors('facturation');

        // Le dossier de sortie montre toute la facturation (lignes, historique, reste)
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.imprimer', $this->dossier))->assertOk()
            ->assertSee('Facture '.$f->numero)->assertSee('Historique (horodaté)')->assertSee('Situation non soldée')->assertSee('Consultation médicale');
        $this->actingAs($this->medecin)->get(route('medecin.dossiers.imprimer', $this->dossier))->assertOk()->assertSee('Facture '.$f->numero);

        // Soldé : remise acceptée
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 3000, 'mode' => 'especes']);
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.imprimer', $this->dossier))->assertSee('Toutes les factures sont soldées');
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.remettre', $this->dossier))->assertSessionHasNoErrors()->assertRedirect(route('secretariat.dashboard'));
    }

    public function test_le_bouton_de_fermeture_de_caisse_est_visible(): void
    {
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 1000]);
        $this->actingAs($this->caissier)->get(route('caisse.dashboard'))->assertOk()->assertSee('Fermer la caisse')->assertSee('Fermeture de caisse (fin de service)');
    }
}
