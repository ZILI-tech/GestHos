<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\RendezVous;
use App\Models\User;
use App\Services\RappelRendezVousService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Rendez-vous de suivi : consultation du RDV dans le même dossier, absence constatée en fin de journée, 2
 * reprogrammations communiquées par le secrétariat (téléphone ou appli), puis arrêt du suivi et clôture.
 */
class RendezVousTest extends TestCase
{
    use RefreshDatabase;

    protected User $medecin;

    protected User $secretaire;

    protected User $patient;

    protected User $caissier;

    protected Dossier $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gesthos.tarif_consultation' => 5000, 'gesthos.tarif_consultation_suivi' => 3000]);
        $this->travelTo(Carbon::parse('2026-11-02 08:00'));
        $bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $this->medecin = User::factory()->medecin()->create(['name' => 'Ama Lawson', 'bloc_id' => $bloc->id]);
        $this->secretaire = User::factory()->secretaire()->create();
        $this->caissier = User::factory()->caissier()->create();
        $this->patient = User::factory()->patient()->create(['name' => 'Kossi Agbeko', 'telephone' => '+228 92 22 22 22']);
        $this->dossier = Dossier::create([
            'patient_id' => $this->patient->id, 'code_acces' => 'PAT-RDV001', 'pin' => '3333', 'statut' => StatutDossier::EnCours,
            'bloc_id' => $bloc->id, 'medecin_id' => $this->medecin->id, 'taken_at' => now()->subDay(), 'statut_medical_at' => now()->subDay(),
        ]);
        // Le médecin fixe le rendez-vous de suivi
        $this->actingAs($this->medecin)->patch(route('medecin.dossiers.statut', $this->dossier), [
            'statut' => 'gueri_suivi', 'compte_rendu' => 'Amélioration.', 'prochain_rdv' => '2026-11-09 10:00',
        ])->assertSessionHasNoErrors();
    }

    protected function rdv(): RendezVous
    {
        return RendezVous::where('dossier_id', $this->dossier->id)->orderByDesc('id')->firstOrFail();
    }

    public function test_le_patient_vient_au_rendez_vous_consultation_dans_le_meme_dossier(): void
    {
        $rdv = $this->rdv();
        $this->assertSame('prevu', $rdv->statut);
        $this->assertSame(0, $rdv->reprogrammation);

        // Trop tôt : pas encore le jour du RDV
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.rdv.honorer', [$this->dossier, $rdv]))->assertSessionHasErrors('rendez_vous');

        $this->travelTo(Carbon::parse('2026-11-09 09:50'));
        $this->actingAs($this->medecin)->get(route('medecin.dashboard'))->assertOk()->assertSee('Rendez-vous du jour')->assertSee('Kossi Agbeko')->assertSee('Patient présent');
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.rdv.honorer', [$this->dossier, $rdv]))->assertSessionHasNoErrors();
        $this->assertSame('honore', $rdv->fresh()->statut);
        $this->assertSame(StatutDossier::EnCours, $this->dossier->fresh()->statut);
        $this->assertSame(1, Dossier::count(), 'Même dossier');
        $this->assertSame('Consultation de suivi à facturer', $this->caissier->notifications()->latest()->first()->data['titre'] ?? $this->caissier->notifications()->get()->last()->data['titre']);

        // La caisse facture la consultation de suivi sur la facture du dossier
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier));
        $f = Facture::firstOrFail();
        $this->assertNotNull($f->lignes->firstWhere('type', 'suivi'));
        $this->assertEquals(5000 + 3000, (float) $f->total);

        // Pas d'absence constatée en fin de journée pour un RDV honoré
        $this->travelTo(Carbon::parse('2026-11-09 19:00'));
        app(RappelRendezVousService::class)->envoyer();
        $this->assertSame('honore', $rdv->fresh()->statut);
        $this->actingAs($this->medecin)->get(route('medecin.dossiers.show', $this->dossier))->assertOk()->assertSee('Rendez-vous de suivi')->assertSee('Honoré');
    }

    public function test_absences_deux_reprogrammations_puis_arret_du_suivi(): void
    {
        $service = app(RappelRendezVousService::class);

        // 1re absence : constatée en fin de journée, médecin notifié
        $this->travelTo(Carbon::parse('2026-11-09 17:00'));
        $service->envoyer();
        $this->assertSame('prevu', $this->rdv()->statut, 'Pas avant la fin de la journée');
        $this->travelTo(Carbon::parse('2026-11-09 18:05'));
        $service->envoyer();
        $rdv1 = $this->rdv();
        $this->assertSame('manque', $rdv1->statut);
        $notif = $this->medecin->notifications()->get()->firstWhere('data.titre', 'Patient absent au rendez-vous');
        $this->assertNotNull($notif);
        $this->assertStringContainsString('(1/2)', $notif->data['message']);

        // Reprogrammation 1/2 : secrétariat notifié avec les coordonnées
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.rdv.reprogrammer', [$this->dossier, $rdv1]), ['date' => '2026-11-16 09:00'])->assertSessionHasNoErrors();
        $rdv2 = $this->rdv();
        $this->assertSame(1, $rdv2->reprogrammation);
        $this->assertSame('reprogramme', $rdv1->fresh()->statut);
        $this->assertEquals('2026-11-16 09:00', $this->dossier->fresh()->prochain_rdv->format('Y-m-d H:i'));
        $ns = $this->secretaire->notifications()->firstOrFail();
        $this->assertSame('Nouveau rendez-vous à communiquer', $ns->data['titre']);
        $this->assertStringContainsString('+228 92 22 22 22', $ns->data['message']);

        // Le secrétariat appelle (lien tel:) ou notifie via l'appli
        $this->actingAs($this->secretaire)->get(route('secretariat.rendez-vous.index'))->assertOk()
            ->assertSee('Kossi Agbeko')->assertSee('tel:+22892222222', false)->assertSee('Notifier via l\'appli', false);
        $this->actingAs($this->secretaire)->post(route('secretariat.rendez-vous.communiquer', $rdv2), ['mode' => 'appli'])->assertSessionHasNoErrors();
        $this->assertNotNull($rdv2->fresh()->communique_at);
        $this->assertSame('Nouveau rendez-vous', $this->patient->notifications()->get()->firstWhere('data.titre', 'Nouveau rendez-vous')->data['titre']);

        // 2e absence → reprogrammation 2/2 (par téléphone)
        $this->travelTo(Carbon::parse('2026-11-16 18:30'));
        $service->envoyer();
        $this->assertSame('manque', $rdv2->fresh()->statut);
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.rdv.reprogrammer', [$this->dossier, $rdv2]), ['date' => '2026-11-23 09:00'])->assertSessionHasNoErrors();
        $rdv3 = $this->rdv();
        $this->assertSame(2, $rdv3->reprogrammation);
        $this->actingAs($this->secretaire)->post(route('secretariat.rendez-vous.communiquer', $rdv3), ['mode' => 'telephone'])->assertSessionHasNoErrors();
        $this->assertSame('telephone', $rdv3->fresh()->communique_mode);

        // 3e absence : suivi arrêté, plus de reprogrammation, clôture possible
        $this->travelTo(Carbon::parse('2026-11-23 18:30'));
        $service->envoyer();
        $this->assertTrue($rdv3->fresh()->suiviArrete());
        $this->assertSame('danger', $this->medecin->notifications()->get()->firstWhere('data.titre', 'Patient absent — suivi arrêté')->data['niveau']);
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.rdv.reprogrammer', [$this->dossier, $rdv3]), ['date' => '2026-11-30 09:00'])->assertSessionHasErrors('rendez_vous');
        $this->actingAs($this->medecin)->get(route('medecin.dossiers.show', $this->dossier))->assertSee('3 rendez-vous manqués')->assertSee('Clore le dossier');

        $this->actingAs($this->medecin)->post(route('medecin.dossiers.clore-suivi', $this->dossier))->assertRedirect(route('medecin.dashboard'));
        $d = $this->dossier->fresh();
        $this->assertSame(StatutDossier::Clos, $d->statut);
        $this->assertStringContainsString('3 rendez-vous', $d->compte_rendu);
        $this->assertNull($d->prochain_rdv);
    }

    public function test_cloture_refusee_avant_trois_absences(): void
    {
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.clore-suivi', $this->dossier))->assertSessionHasErrors('rendez_vous');
        $this->actingAs($this->secretaire)->post(route('secretariat.rendez-vous.communiquer', $this->rdv()), ['mode' => 'fax'])->assertSessionHasErrors('mode');
    }
}
