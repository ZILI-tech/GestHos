<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\MedicamentLot;
use App\Models\MedicamentStock;
use App\Models\Ordonnance;
use App\Models\User;
use App\Services\AllergieService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Corrections du 22/11/2026 : notification du secrétariat au pré-enregistrement, remise d'un dossier « guéri en suivi »,
 * allergies par famille de médicaments, PIN chiffré, affichage (Mes dossiers sur téléphone).
 */
class CorrectionsNovembreTest extends TestCase
{
    use RefreshDatabase;

    protected Bloc $bloc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bloc = Bloc::create(['nom' => 'Médecine générale', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
    }

    // ------------------------------------------------------------------ Secrétariat

    public function test_le_secretariat_est_notifie_du_pre_enregistrement_en_ligne(): void
    {
        $secretaire = User::factory()->secretaire()->create();
        $patient = User::factory()->patient()->create(['name' => 'Akossiwa Amouzou']);

        $this->actingAs($patient)->post(route('patient.symptomes.store'), [
            'description' => 'Fièvre à 39 °C depuis deux jours, frissons et maux de tête.', 'gravite' => 'elevee', 'source' => 'dictee',
        ])->assertSessionHasNoErrors();

        $dossier = Dossier::where('patient_id', $patient->id)->firstOrFail();
        $n = $secretaire->notifications()->firstOrFail();
        $this->assertSame('Nouveau patient pré-enregistré', $n->data['titre']);
        $this->assertSame('warning', $n->data['niveau'], 'Gravité élevée : alerte orange');
        $this->assertStringContainsString('Akossiwa Amouzou', $n->data['message']);
        $this->assertStringContainsString($dossier->codeMasque(), $n->data['message']);
        $this->assertStringNotContainsString($dossier->code_acces, $n->data['message'], 'Le code complet reste celui du patient');

        // Symptôme complémentaire : nouvelle information
        $this->actingAs($patient)->post(route('patient.symptomes.store'), ['description' => 'Vomissements depuis ce matin, impossible de boire.', 'gravite' => 'moyenne']);
        $this->assertTrue($secretaire->notifications()->get()->pluck('data.titre')->contains('Symptôme ajouté en ligne'));
    }

    public function test_un_dossier_gueri_en_suivi_remis_quitte_la_liste_et_valide_l_etape_6(): void
    {
        $secretaire = User::factory()->secretaire()->create();
        $patient = User::factory()->patient()->create(['name' => 'Kossi Agbeko']);
        $medecin = User::factory()->medecin()->create(['bloc_id' => $this->bloc->id]);
        $dossier = Dossier::create([
            'patient_id' => $patient->id, 'code_acces' => 'PAT-SUIVI1', 'pin' => '4321', 'statut' => StatutDossier::GueriSuivi, 'bloc_id' => $this->bloc->id,
            'medecin_id' => $medecin->id, 'statut_medical_at' => now()->subHour(), 'prochain_rdv' => now()->addWeek(), 'compte_rendu' => 'Évolution favorable.',
        ]);

        $this->actingAs($secretaire)->get(route('secretariat.dashboard'))->assertOk()->assertSee('Kossi Agbeko');
        $this->actingAs($patient)->get(route('patient.dashboard'))->assertOk()->assertSee('À retirer au secrétariat');

        $this->actingAs($secretaire)->post(route('secretariat.dossiers.deverrouiller', $dossier), ['code' => '4321']);
        $this->actingAs($secretaire)->post(route('secretariat.dossiers.remettre', $dossier))->assertSessionHasNoErrors();

        $dossier->refresh();
        $this->assertSame(StatutDossier::GueriSuivi, $dossier->statut, 'Le dossier reste actif pour le suivi');
        $this->assertNotNull($dossier->remis_at);
        $this->assertSame($secretaire->id, $dossier->remis_par);
        $this->assertTrue($dossier->estRemis());
        $this->assertSame(0, Dossier::aRemettre()->count());
        $this->actingAs($secretaire)->get(route('secretariat.dashboard'))->assertOk()->assertSee('Aucun dossier en attente de remise');
        $this->actingAs($secretaire)->get(route('secretariat.dossiers.show', $dossier))->assertOk()->assertSee('Dossier de sortie remis')->assertDontSee('Remettre (dossier reste actif, suivi)');
        $this->actingAs($patient)->get(route('patient.dashboard'))->assertOk()->assertSee('Dossier remis — suivi en cours');

        // Une deuxième remise n'est pas enregistrée
        $this->actingAs($secretaire)->post(route('secretariat.dossiers.remettre', $dossier))->assertSessionHas('info');

        // Nouvelle consultation de suivi puis nouvelle qualification : le dossier est de nouveau à remettre
        $this->travel(1)->minutes();
        $dossier->update(['statut' => StatutDossier::GueriSuivi, 'statut_medical_at' => now(), 'prochain_rdv' => now()->addWeeks(2)]);
        $this->assertTrue($dossier->fresh()->estARemettre());
        $this->assertSame(1, Dossier::aRemettre()->count());
    }

    // ------------------------------------------------------------------ Allergies

    public function test_les_allergies_sont_controlees_par_famille_de_medicaments(): void
    {
        $s = app(AllergieService::class);
        $alerte = fn (string $allergie, string $medicament) => $s->pourMedicament($allergie, $medicament)[0] ?? null;

        $this->assertSame('famille', $alerte('Pénicilline', 'Amoxicilline')['type']);
        $this->assertSame('danger', $alerte('pénicillines', 'Augmentin 1 g')['niveau']);
        $this->assertSame('croisee', $alerte('Pénicilline', 'Ceftriaxone')['type']);
        $this->assertSame('warning', $alerte('Pénicilline', 'Ceftriaxone')['niveau']);
        $this->assertSame('famille', $alerte('sulfamides', 'Cotrimoxazole')['type']);
        $this->assertNull($alerte('sulfamides', 'Sulfate ferreux'), 'Un sulfate n\'est pas un sulfamide');
        $this->assertSame('molecule', $alerte("allergie à l'aspirine", 'Aspirine')['type']);
        $this->assertSame('famille', $alerte("allergie à l'aspirine", 'Ibuprofène')['type']);
        $this->assertSame('molecule', $alerte('Paracétamol', 'Doliprane')['type']);
        $this->assertSame('molecule', $alerte('quinine (vertiges)', 'Quinine')['type']);
        $this->assertNull($alerte('Vitamine C', 'Vitamine B12'));
        $this->assertNull($alerte('Aucune allergie connue', 'Amoxicilline'));
        $this->assertNull($alerte('arachide', 'Amoxicilline'));
        $this->assertCount(2, $s->conflits('pénicilline et sulfamides', ['Amoxicilline', 'Cotrimoxazole', 'Paracétamol']));
    }

    public function test_la_prescription_contre_une_allergie_exige_la_confirmation_du_medecin(): void
    {
        $medecin = User::factory()->medecin()->create(['bloc_id' => $this->bloc->id]);
        $pharmacien = User::factory()->pharmacien()->create();
        $patient = User::factory()->patient()->create(['allergies' => 'Pénicilline']);
        $dossier = Dossier::create(['patient_id' => $patient->id, 'code_acces' => 'PAT-ALLER1', 'pin' => '1111', 'statut' => StatutDossier::EnCours,
            'bloc_id' => $this->bloc->id, 'medecin_id' => $medecin->id, 'taken_at' => now()]);
        $amox = MedicamentStock::create(['nom_molecule' => 'Amoxicilline', 'forme_dosage' => '500 mg', 'prix_unitaire' => 150, 'visibilite_medecin' => true, 'qte_stock_centrale' => 50]);
        $para = MedicamentStock::create(['nom_molecule' => 'Paracétamol', 'forme_dosage' => '500 mg', 'prix_unitaire' => 50, 'visibilite_medecin' => true, 'qte_stock_centrale' => 50]);

        // La liste du médecin signale le médicament concerné
        $this->actingAs($medecin)->get(route('medecin.dossiers.show', $dossier))->assertOk()->assertSee('⚠ Amoxicilline', false);

        // Sans confirmation : refusée, rien n'est transmis à la pharmacie
        $this->actingAs($medecin)->post(route('medecin.dossiers.ordonnance', $dossier), [
            'lignes' => [['medicament_stock_id' => $amox->id, 'quantite' => 15]],
        ])->assertSessionHasErrors('allergie');
        $this->assertSame(0, Ordonnance::count());

        // Un médicament sans rapport passe sans confirmation
        $this->actingAs($medecin)->post(route('medecin.dossiers.ordonnance', $dossier), [
            'lignes' => [['medicament_stock_id' => $para->id, 'quantite' => 10]],
        ])->assertSessionHasNoErrors();
        $this->assertNull(Ordonnance::firstOrFail()->allergie_confirmee_at);

        // Avec confirmation : transmise, alerte gardée sur l'ordonnance et signalée à la pharmacie
        $this->actingAs($medecin)->post(route('medecin.dossiers.ordonnance', $dossier), [
            'lignes' => [['medicament_stock_id' => $amox->id, 'quantite' => 15]], 'confirmer_allergie' => '1',
        ])->assertSessionHasNoErrors();
        $ord = Ordonnance::latest('id')->firstOrFail();
        $this->assertSame($medecin->id, $ord->allergie_confirmee_par);
        $this->assertStringContainsString('pénicillines', $ord->allergie_alertes[0]);
        $this->assertTrue($pharmacien->notifications()->get()->contains(fn ($n) => $n->data['niveau'] === 'warning' && str_contains($n->data['message'], 'allergie')));
        $this->assertDatabaseHas('journal_activites', ['action' => 'ordonnance.allergie_maintenue', 'dossier_id' => $dossier->id]);
        $this->actingAs($pharmacien)->get(route('pharmacie.ordonnances.show', $ord))->assertOk()->assertSee('Prescription maintenue en connaissance de cause');
    }

    public function test_la_pharmacie_verifie_une_allergie_non_confirmee_avant_de_delivrer(): void
    {
        $medecin = User::factory()->medecin()->create();
        $pharmacien = User::factory()->pharmacien()->create();
        $patient = User::factory()->patient()->create(['allergies' => 'sulfamides']);
        $dossier = Dossier::create(['patient_id' => $patient->id, 'code_acces' => 'PAT-ALLER2', 'pin' => '2222', 'statut' => StatutDossier::EnCours, 'medecin_id' => $medecin->id, 'taken_at' => now()]);
        $med = MedicamentStock::create(['nom_molecule' => 'Cotrimoxazole', 'forme_dosage' => '480 mg', 'prix_unitaire' => 100]);
        MedicamentLot::create(['medicament_stock_id' => $med->id, 'numero_lot' => 'CTX-1', 'quantite_initiale' => 30, 'quantite' => 30, 'date_expiration' => today()->addYear()]);
        $med->recalculerStock();
        // Allergie déclarée après la prescription : le médecin ne l'a pas vue
        $ord = $dossier->ordonnances()->create(['medecin_id' => $medecin->id, 'statut' => 'en_attente']);
        $ligne = $ord->lignes()->create(['medicament_stock_id' => $med->id, 'quantite' => 10]);

        $this->actingAs($pharmacien)->get(route('pharmacie.ordonnances.show', $ord))->assertOk()->assertSee('appelez le prescripteur');
        $this->actingAs($pharmacien)->post(route('pharmacie.ordonnances.delivrer', $ord), ['quantites' => [$ligne->id => 10]])->assertSessionHasErrors('allergie');
        $this->assertSame(0, $ligne->fresh()->quantite_delivree);

        $this->actingAs($pharmacien)->post(route('pharmacie.ordonnances.delivrer', $ord), ['quantites' => [$ligne->id => 10], 'verification_allergie' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(10, $ligne->fresh()->quantite_delivree);
        $this->assertDatabaseHas('journal_activites', ['action' => 'ordonnance.allergie_verifiee']);
    }

    // ------------------------------------------------------------------ PIN chiffré

    public function test_le_pin_est_chiffre_en_base_et_reste_utilisable(): void
    {
        $secretaire = User::factory()->secretaire()->create();
        $patient = User::factory()->patient()->create();
        $dossier = Dossier::create(['patient_id' => $patient->id, 'code_acces' => 'PAT-PIN001', 'pin' => '0427', 'statut' => StatutDossier::PreEnregistre]);

        $brut = DB::table('dossiers')->where('id', $dossier->id)->value('pin');
        $this->assertNotSame('0427', $brut, 'Le PIN n\'est plus lisible dans la base');
        $this->assertSame('0427', Crypt::decryptString($brut));
        $this->assertSame('0427', $dossier->fresh()->pin);

        // Le patient le voit sur son pass, le secrétariat le vérifie
        $this->actingAs($patient)->get(route('patient.dossiers.pass', $dossier))->assertOk()->assertSee('0427');
        $this->actingAs($secretaire)->post(route('secretariat.dossiers.deverrouiller', $dossier), ['code' => '9999'])->assertSessionHasErrors('code');
        $this->actingAs($secretaire)->post(route('secretariat.dossiers.deverrouiller', $dossier), ['code' => '0427'])->assertSessionHasNoErrors();
        $this->actingAs($secretaire)->post(route('secretariat.dossiers.admettre', $dossier), ['pin' => '0427'])->assertSessionHasNoErrors();
        $this->assertSame(StatutDossier::Admis, $dossier->fresh()->statut);

        // Une mise à jour du dossier ne rechiffre pas le PIN inutilement
        $avant = DB::table('dossiers')->where('id', $dossier->id)->value('pin');
        $dossier->refresh()->update(['accompagnant' => 'Sa sœur']);
        $this->assertSame($avant, DB::table('dossiers')->where('id', $dossier->id)->value('pin'));
        $this->assertSame('0427', $dossier->fresh()->pin);
    }

    public function test_un_pin_ancien_en_clair_reste_lisible(): void
    {
        $patient = User::factory()->patient()->create();
        $dossier = Dossier::create(['patient_id' => $patient->id, 'code_acces' => 'PAT-PIN002', 'pin' => '1111', 'statut' => StatutDossier::PreEnregistre]);
        DB::table('dossiers')->where('id', $dossier->id)->update(['pin' => '5555']); // installation pas encore migrée

        $this->assertSame('5555', $dossier->fresh()->pin);
    }

    // ------------------------------------------------------------------ Affichage

    public function test_mes_dossiers_s_affiche_en_cartes_sur_telephone_et_la_date_d_en_tete_n_est_plus_capitalisee(): void
    {
        $patient = User::factory()->patient()->create();
        Dossier::create(['patient_id' => $patient->id, 'code_acces' => 'PAT-MOB001', 'pin' => '1212', 'statut' => StatutDossier::Clos]);

        $html = $this->actingAs($patient)->get(route('patient.dossiers.index'))->assertOk()->assertSee('Consulter le dossier')->getContent();
        $this->assertStringContainsString('sm:hidden', $html, 'Liste en cartes sur téléphone');
        $this->assertStringContainsString('hidden overflow-x-auto sm:block', $html, 'Tableau à partir de la tablette');
        $this->assertStringNotContainsString('x-text="date" class="capitalize"', $html);
    }
}
