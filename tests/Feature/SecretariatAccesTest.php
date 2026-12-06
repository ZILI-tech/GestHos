<?php

namespace Tests\Feature;

use App\Enums\Gravite;
use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\User;
use Database\Seeders\BlocSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Secrétariat : accès au dossier par code / PIN, nom du patient en admission directe, gravité retenue.
 */
class SecretariatAccesTest extends TestCase
{
    use RefreshDatabase;

    protected User $secretaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BlocSeeder::class);
        $this->secretaire = User::factory()->secretaire()->create();
    }

    protected function dossierPreEnregistre(array $attrs = []): Dossier
    {
        $patient = User::factory()->patient()->create(['name' => 'Ama Koffi']);
        $d = Dossier::create($attrs + [
            'patient_id' => $patient->id, 'code_acces' => 'PAT-ABC234', 'pin' => '4821',
            'statut' => StatutDossier::PreEnregistre, 'mode_admission' => 'en_ligne', 'gravite_declaree' => Gravite::Faible,
        ]);
        $d->symptomes()->create(['description' => 'Toux sèche et rhume depuis deux jours', 'gravite' => 'faible']);

        return $d;
    }

    public function test_sans_code_ni_pin_le_secretariat_ne_voit_pas_le_dossier(): void
    {
        $d = $this->dossierPreEnregistre();

        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.show', $d))
            ->assertOk()->assertSee('Dossier protégé')->assertSee('PAT-••••34')
            ->assertDontSee('Toux sèche')->assertDontSee('PAT-ABC234');

        // Les actions sont refusées tant que le dossier est verrouillé
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.admettre', $d))->assertSessionHasErrors('pin');
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.orienter', $d), ['bloc_id' => Bloc::first()->id])
            ->assertRedirect(route('secretariat.dossiers.show', $d))->assertSessionHasErrors('code');
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.imprimer', $d))->assertRedirect(route('secretariat.dossiers.show', $d));
        $this->assertSame(StatutDossier::PreEnregistre, $d->fresh()->statut);
    }

    public function test_le_pin_ou_le_code_deverrouille_le_dossier(): void
    {
        $d = $this->dossierPreEnregistre();

        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.deverrouiller', $d), ['code' => '0000'])->assertSessionHasErrors('code');
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.show', $d))->assertDontSee('Toux sèche');

        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.deverrouiller', $d), ['code' => '4821'])
            ->assertRedirect(route('secretariat.dossiers.show', $d));
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.show', $d))->assertOk()->assertSee('Toux sèche');

        // Le code d'accès complet (sans préfixe, minuscules) fonctionne aussi pour un autre agent
        $autre = User::factory()->secretaire()->create();
        $this->actingAs($autre)->post(route('secretariat.dossiers.deverrouiller', $d), ['code' => 'abc234'])->assertRedirect(route('secretariat.dossiers.show', $d));
        $this->assertDatabaseHas('journal_activites', ['dossier_id' => $d->id, 'action' => 'dossier.acces']);
    }

    public function test_cinq_erreurs_bloquent_la_saisie(): void
    {
        $d = $this->dossierPreEnregistre();
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.deverrouiller', $d), ['code' => '111'.$i]);
        }
        // Même le bon PIN est refusé pendant le blocage
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.deverrouiller', $d), ['code' => '4821'])
            ->assertSessionHasErrors(['code' => 'Trop de saisies erronées. Réessayez dans 10 minute(s).']);
        $this->assertDatabaseHas('journal_activites', ['dossier_id' => $d->id, 'action' => 'dossier.acces_bloque']);
    }

    public function test_la_recherche_par_nom_n_ouvre_pas_le_dossier(): void
    {
        $d = $this->dossierPreEnregistre();

        $this->actingAs($this->secretaire)->post(route('secretariat.admission.rechercher'), ['code' => 'Ama Koffi'])
            ->assertRedirect(route('secretariat.dossiers.show', $d));
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.show', $d))->assertSee('Dossier protégé')->assertDontSee('Toux sèche');

        // Le tableau de bord ne divulgue pas le code complet
        $this->actingAs($this->secretaire)->get(route('secretariat.dashboard'))->assertSee('Ama Koffi')->assertDontSee('PAT-ABC234');
    }

    public function test_l_admission_directe_garde_le_nom_saisi_et_refuse_un_email_d_un_autre_patient(): void
    {
        $existant = User::factory()->patient()->create(['name' => 'Moustapha Adji', 'email' => 'moustapha@example.tg']);
        $base = ['telephone' => '+228 90 11 22 33', 'motif' => 'Douleurs abdominales depuis hier', 'gravite' => 'moyenne', 'mode_admission' => 'direct'];

        // E-mail d'un autre patient (ex. pré-rempli par le navigateur) : refus explicite, aucun dossier rattaché
        $this->actingAs($this->secretaire)->post(route('secretariat.admission.directe.store'), $base + ['name' => 'Kossi Mensah', 'email' => 'moustapha@example.tg'])
            ->assertSessionHasErrors('email');
        $this->assertSame(0, Dossier::count());

        // Sans e-mail : un nouveau patient est créé avec le nom saisi
        $this->actingAs($this->secretaire)->post(route('secretariat.admission.directe.store'), $base + ['name' => 'Kossi Mensah'])->assertSessionHasNoErrors();
        $d = Dossier::latest('id')->firstOrFail();
        $this->assertSame('Kossi Mensah', $d->patient->name);
        $this->assertNotSame($existant->id, $d->patient_id);
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.show', $d))->assertSee('Kossi Mensah')->assertDontSee('Moustapha Adji');

        // Même e-mail ET même nom (casse / ordre des mots indifférents) : rattachement au compte existant
        $this->actingAs($this->secretaire)->post(route('secretariat.admission.directe.store'), $base + ['name' => 'adji MOUSTAPHA', 'email' => 'moustapha@example.tg'])->assertSessionHasNoErrors();
        $this->assertSame($existant->id, Dossier::latest('id')->first()->patient_id);

        // E-mail d'un membre du personnel : refusé
        $this->actingAs($this->secretaire)->post(route('secretariat.admission.directe.store'), $base + ['name' => 'Yao Ablode', 'email' => $this->secretaire->email])
            ->assertSessionHasErrors('email');
    }

    public function test_l_admission_directe_donne_le_ticket_et_enregistre_l_assurance(): void
    {
        $this->actingAs($this->secretaire)->post(route('secretariat.admission.directe.store'), [
            'name' => 'Efua Ameko', 'motif' => 'Fièvre et frissons depuis trois jours', 'gravite' => 'elevee', 'mode_admission' => 'direct',
            'assurance_nom' => 'INAM', 'numero_assurance' => 'INAM-77', 'taux_couverture' => 80,
        ])->assertSessionHas('ticket_acces');
        $d = Dossier::latest('id')->firstOrFail();

        $this->assertSame('INAM', $d->patient->assurance_nom);
        $this->assertSame(80, $d->patient->taux_couverture);
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.ticket', $d))->assertOk()->assertSee($d->pin)->assertSee($d->code_acces);

        // Un autre agent ne peut pas imprimer le ticket (PIN) plus tard
        $this->actingAs(User::factory()->secretaire()->create())->get(route('secretariat.dossiers.ticket', $d))->assertForbidden();
    }

    public function test_la_gravite_choisie_a_l_accueil_est_la_gravite_retenue(): void
    {
        // Motif sans mot-clé alarmant : l'IA estime une gravité faible, mais la secrétaire a choisi « Critique »
        $this->actingAs($this->secretaire)->post(route('secretariat.admission.directe.store'), [
            'name' => 'Komi Adzo', 'motif' => 'Se sent mal, ne parle presque plus', 'gravite' => 'critique', 'mode_admission' => 'direct',
        ])->assertSessionHasNoErrors();
        $d = Dossier::latest('id')->firstOrFail();

        $this->assertSame(Gravite::Critique, $d->gravite_retenue);
        $this->assertSame(Gravite::Critique, $d->gravite());
        $this->assertNotSame(Gravite::Critique, $d->gravite_ia, 'L\'estimation IA reste distincte.');
        $this->assertSame('urgences', $d->blocSuggere?->type, 'La gravité choisie sert de plancher pour l\'orientation.');

        // La case « Gravité retenue » de l'orientation est pré-remplie avec le choix de l'accueil
        $this->actingAs($this->secretaire)->get(route('secretariat.dossiers.show', $d))
            ->assertSee('<option value="critique" selected', false);

        // Validation de l'orientation avec une autre gravité : seule la gravité retenue change
        $iaAvant = $d->gravite_ia;
        $this->actingAs($this->secretaire)->post(route('secretariat.dossiers.orienter', $d), ['bloc_id' => Bloc::where('code', 'URG')->value('id'), 'gravite' => 'elevee']);
        $d->refresh();
        $this->assertSame(Gravite::Elevee, $d->gravite());
        $this->assertSame($iaAvant, $d->gravite_ia);
    }

    public function test_la_gravite_declaree_par_le_patient_est_affichee(): void
    {
        $patient = User::factory()->patient()->create();
        $this->actingAs($patient)->post(route('patient.symptomes.store'), [
            'description' => 'Je me sens très faible et j\'ai du mal à me lever', 'gravite' => 'elevee',
        ])->assertRedirect();
        $d = Dossier::firstOrFail();

        $this->assertSame(Gravite::Elevee, $d->gravite());
        $this->actingAs($this->secretaire)->get(route('secretariat.dashboard'))->assertSee('Élevée');
    }
}
