<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\DemandeExamen;
use App\Models\Dossier;
use App\Models\JournalActivite;
use App\Models\MedicamentStock;
use App\Models\User;
use App\Notifications\EvenementDossier;
use Database\Seeders\BlocSeeder;
use Database\Seeders\MedicamentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Parcours complet du cahier des charges (§3 et §12) :
 * pré-enregistrement → admission → orientation → prise en charge → prescription / examen → statut → remise du dossier.
 */
class ParcoursPatientTest extends TestCase
{
    use RefreshDatabase;

    protected User $patient;

    protected User $secretaire;

    protected User $medecin;

    protected User $pharmacien;

    protected User $laborantin;

    protected Bloc $urgences;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BlocSeeder::class, MedicamentSeeder::class]);
        $this->urgences = Bloc::where('code', 'URG')->firstOrFail();

        $this->patient = User::factory()->patient()->create(['date_naissance' => '1980-01-01', 'sexe' => 'M']);
        $this->secretaire = User::factory()->secretaire()->create();
        $this->medecin = User::factory()->medecin()->create(['bloc_id' => $this->urgences->id]);
        $this->pharmacien = User::factory()->pharmacien()->create();
        $this->laborantin = User::factory()->laborantin()->create();
    }

    public function test_le_parcours_complet_du_patient_fonctionne_de_bout_en_bout(): void
    {
        Notification::fake();

        // Étape 1 — Pré-enregistrement en ligne : symptômes → dossier + code + PIN
        $this->actingAs($this->patient)
            ->post(route('patient.symptomes.store'), [
                'description' => 'Douleur thoracique oppressante depuis une heure avec essoufflement et sueurs',
                'gravite' => 'elevee',
                'source' => 'dictee',
            ])->assertRedirect();

        $dossier = Dossier::firstOrFail();
        $this->assertSame(StatutDossier::PreEnregistre, $dossier->statut);
        $this->assertMatchesRegularExpression('/^PAT-[A-Z0-9]{6}$/', $dossier->code_acces);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $dossier->pin);
        $this->assertNotNull($dossier->score_ia, 'Le triage IA doit être pré-calculé.');
        $this->assertSame('urgences', $dossier->blocSuggere?->type, 'Une douleur thoracique doit suggérer les urgences.');

        // Le patient voit son pass
        $this->actingAs($this->patient)->get(route('patient.dashboard'))->assertOk()->assertSee($dossier->code_acces);
        $this->actingAs($this->patient)->get(route('patient.dossiers.pass', $dossier))->assertOk()->assertSee($dossier->pin);

        // Étape 3 — Secrétariat : recherche par code puis ouverture du dossier
        $this->actingAs($this->secretaire)
            ->post(route('secretariat.admission.rechercher'), ['code' => strtolower($dossier->code_acces)])
            ->assertRedirect(route('secretariat.dossiers.show', $dossier));

        $this->actingAs($this->secretaire)
            ->post(route('secretariat.dossiers.admettre', $dossier), ['pin' => $dossier->pin])
            ->assertSessionHasNoErrors();
        $this->assertSame(StatutDossier::Admis, $dossier->fresh()->statut);

        // Mauvais PIN refusé
        $autre = Dossier::create(['patient_id' => User::factory()->patient()->create()->id, 'code_acces' => 'PAT-TEST01', 'pin' => '1234', 'statut' => StatutDossier::PreEnregistre]);
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.admettre', $autre), ['pin' => '0000'])->assertSessionHasErrors('pin');

        // Étape 4-5 — Orientation validée, bloc notifié
        $this->actingAs($this->secretaire)
            ->post(route('secretariat.dossiers.orienter', $dossier), ['bloc_id' => $this->urgences->id])
            ->assertRedirect(route('secretariat.dashboard'));
        $dossier->refresh();
        $this->assertSame(StatutDossier::Oriente, $dossier->statut);
        $this->assertSame($this->urgences->id, $dossier->bloc_id);
        Notification::assertSentTo($this->medecin, EvenementDossier::class);

        // Étape 6 — Le médecin voit le patient dans sa file et le prend en charge
        $this->actingAs($this->medecin)->get(route('medecin.dashboard'))->assertOk()->assertSee($this->patient->name);
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.prendre', $dossier))->assertRedirect(route('medecin.dossiers.show', $dossier));
        $dossier->refresh();
        $this->assertSame(StatutDossier::EnCours, $dossier->statut);
        $this->assertSame($this->medecin->id, $dossier->medecin_id);

        // Observations + constantes
        $this->actingAs($this->medecin)->patch(route('medecin.dossiers.observations', $dossier), [
            'observations' => 'Patient algique, TA élevée.', 'diagnostic' => 'Syndrome coronarien aigu suspecté', 'code_cim' => 'BA41',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.constantes', $dossier), ['tension_systolique' => 160, 'tension_diastolique' => 95, 'pouls' => 110])->assertSessionHasNoErrors();
        $this->assertCount(1, $dossier->constantes()->get());

        // Ordonnance → pharmacie notifiée ; examen → labo notifié
        $para = MedicamentStock::where('nom_molecule', 'Paracétamol')->firstOrFail();
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.ordonnance', $dossier), [
            'lignes' => [['medicament_stock_id' => $para->id, 'quantite' => 6, 'posologie' => '1 cp × 3/j']],
        ])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->pharmacien, EvenementDossier::class);

        $this->actingAs($this->medecin)->post(route('medecin.dossiers.examen', $dossier), [
            'type' => 'radiologie', 'libelle' => 'ECG', 'priorite' => 'urgente',
        ])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->laborantin, EvenementDossier::class);
        $examen = DemandeExamen::firstOrFail();
        $this->assertEquals(7000, (float) $examen->prix, 'Le tarif du catalogue doit être appliqué.');

        // Le laboratoire publie le compte-rendu
        $this->actingAs($this->laborantin)->post(route('labo.demandes.publier', $examen), ['resultat' => 'Rythme sinusal, pas de sus-décalage ST.'])->assertRedirect(route('labo.dashboard'));
        $this->assertSame('publiee', $examen->fresh()->statut);

        // Statut final obligatoire : le compte-rendu est requis
        $this->actingAs($this->medecin)->patch(route('medecin.dossiers.statut', $dossier), ['statut' => 'gueri_libere'])->assertSessionHasErrors('compte_rendu');
        // Guéri en suivi exige un rendez-vous
        $this->actingAs($this->medecin)->patch(route('medecin.dossiers.statut', $dossier), ['statut' => 'gueri_suivi', 'compte_rendu' => 'Stabilisé.'])->assertSessionHasErrors('prochain_rdv');
        $this->actingAs($this->medecin)->patch(route('medecin.dossiers.statut', $dossier), [
            'statut' => 'gueri_suivi', 'compte_rendu' => 'Douleur résolue, bilan cardiologique à compléter.', 'prochain_rdv' => now()->addDays(7)->format('Y-m-d H:i'),
        ])->assertSessionHasNoErrors();
        $this->assertSame(StatutDossier::GueriSuivi, $dossier->fresh()->statut);

        // Étape 7/9 — Remise refusée tant que le patient n'a pas réglé ; la caisse facture et encaisse, puis remise (reste actif, suivi)
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.remettre', $dossier))->assertSessionHasErrors('facturation');
        $caissier = \App\Models\User::factory()->caissier()->create();
        $this->actingAs($caissier)->post(route('caisse.facturer', $dossier))->assertRedirect();
        $facture = \App\Models\Facture::where('dossier_id', $dossier->id)->firstOrFail();
        $this->actingAs($caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0]);
        $this->actingAs($caissier)->post(route('caisse.paiements.store', $facture), ['montant' => $facture->resteDu(), 'mode' => 'especes'])->assertSessionHasNoErrors();
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.remettre', $dossier))->assertRedirect(route('secretariat.dashboard'));
        $this->assertSame(StatutDossier::GueriSuivi, $dossier->fresh()->statut, 'Un patient guéri en suivi garde un dossier actif.');

        // Le patient consulte son dossier de sortie (compte-rendu, ordonnance, RDV)
        $this->actingAs($this->patient)->get(route('patient.dossiers.show', $dossier))
            ->assertOk()->assertSee('Douleur résolue')->assertSee('Paracétamol')->assertSee('ECG');

        // Journal immuable : événements enregistrés et rattachés au bloc / médecin
        $this->assertTrue(JournalActivite::where('dossier_id', $dossier->id)->where('action', 'dossier.oriente')->exists());
        $this->assertTrue(JournalActivite::where('dossier_id', $dossier->id)->where('action', 'statut.gueri_suivi')->where('bloc_id', $this->urgences->id)->exists());
    }

    public function test_un_patient_ne_peut_pas_voir_le_dossier_d_un_autre(): void
    {
        $autre = User::factory()->patient()->create();
        $dossier = Dossier::create(['patient_id' => $autre->id, 'code_acces' => 'PAT-AUTRE1', 'pin' => '1111', 'statut' => StatutDossier::PreEnregistre]);

        $this->actingAs($this->patient)->get(route('patient.dossiers.show', $dossier))->assertForbidden();
    }

    public function test_le_journal_est_immuable(): void
    {
        $entree = JournalActivite::create(['action' => 'test.creation', 'description' => 'Test', 'created_at' => now()]);

        $this->expectException(\LogicException::class);
        $entree->update(['description' => 'Modifié']);
    }

    public function test_l_admission_directe_cree_le_patient_et_le_dossier(): void
    {
        $this->actingAs($this->secretaire)->post(route('secretariat.admission.directe.store'), [
            'name' => 'Patient Inconnu', 'telephone' => '+228 99 99 99 99', 'motif' => 'Chute avec fracture ouverte du bras, saigne beaucoup',
            'gravite' => 'elevee', 'mode_admission' => 'urgence',
        ])->assertSessionHasNoErrors();

        $dossier = Dossier::latest('id')->firstOrFail();
        $this->assertSame(StatutDossier::Admis, $dossier->statut);
        $this->assertSame('urgence', $dossier->mode_admission);
        $this->assertSame(Role::Patient->value, $dossier->patient->role);
        $this->assertSame('urgences', $dossier->blocSuggere?->type);
        $this->assertGreaterThanOrEqual(50, $dossier->score_ia);
    }
}
