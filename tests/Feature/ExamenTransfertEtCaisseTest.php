<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\DemandeExamen;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Résultat d'examen : notifié au médecin qui suit le patient (après transfert) avec information du prescripteur ;
 * la caisse est prévenue même quand le laborantin publie sans prise en charge préalable ; examen hors catalogue tarifé.
 */
class ExamenTransfertEtCaisseTest extends TestCase
{
    use RefreshDatabase;

    public function test_resultat_au_medecin_repreneur_et_caisse_notifiee_a_la_publication_directe(): void
    {
        $bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $drA = User::factory()->medecin()->create(['name' => 'Ama Lawson', 'bloc_id' => $bloc->id]);
        $drB = User::factory()->medecin()->create(['name' => 'Kofi Mensah', 'bloc_id' => $bloc->id]);
        $labo = User::factory()->laborantin()->create();
        $caissier = User::factory()->caissier()->create();
        $patient = User::factory()->patient()->create(['name' => 'Kossi Agbeko']);
        $dossier = Dossier::create([
            'patient_id' => $patient->id, 'code_acces' => 'PAT-EXA001', 'pin' => '4444', 'statut' => StatutDossier::EnCours,
            'bloc_id' => $bloc->id, 'medecin_id' => $drA->id, 'taken_at' => now(), 'statut_medical_at' => now(),
        ]);

        // Le Dr A demande un ECG (catalogue) puis transfère le patient au Dr B
        $this->actingAs($drA)->post(route('medecin.dossiers.examen', $dossier), ['type' => 'radiologie', 'libelle' => 'ECG', 'priorite' => 'normale'])->assertSessionHasNoErrors();
        $examen = DemandeExamen::firstOrFail();
        $this->assertGreaterThan(0, (float) $examen->prix);
        $this->actingAs($drA)->post(route('medecin.dossiers.transferer', $dossier), ['medecin_id' => $drB->id])->assertSessionHasNoErrors();
        $caissier->notifications()->delete();

        // Publication directe, sans « Prendre en charge »
        $this->actingAs($labo)->post(route('labo.demandes.publier', $examen), ['resultat' => 'Rythme sinusal.'])->assertSessionHasNoErrors();

        $nB = $drB->notifications()->get()->firstWhere('data.titre', 'Résultat disponible');
        $this->assertNotNull($nB, 'Le médecin qui a repris le patient reçoit le résultat');
        $this->assertStringContainsString('demandé par le Dr Ama Lawson', $nB->data['message']);
        $this->assertNull($drA->notifications()->get()->firstWhere('data.titre', 'Résultat disponible'));
        $nA = $drA->notifications()->get()->firstWhere('data.titre', 'Résultat transmis au Dr Kofi Mensah');
        $this->assertNotNull($nA, 'Le prescripteur est informé de la transmission');
        $this->assertStringContainsString('ECG', $nA->data['message']);

        $this->assertSame('Examen à facturer', $caissier->notifications()->firstOrFail()->data['titre']);
        $this->assertNotNull($dossier->fresh()->a_facturer_depuis);
        $this->actingAs($caissier)->post(route('caisse.facturer', $dossier));
        $ligne = Facture::firstOrFail()->lignes->firstWhere('type', 'examen');
        $this->assertNotNull($ligne);
        $this->assertEquals((float) $examen->prix, (float) $ligne->prix_unitaire);
    }

    public function test_examen_hors_catalogue_exige_un_tarif(): void
    {
        $medecin = User::factory()->medecin()->create();
        $labo = User::factory()->laborantin()->create();
        $caissier = User::factory()->caissier()->create();
        $dossier = Dossier::create([
            'patient_id' => User::factory()->patient()->create()->id, 'code_acces' => 'PAT-EXA002', 'pin' => '5555', 'statut' => StatutDossier::EnCours,
            'medecin_id' => $medecin->id, 'taken_at' => now(), 'statut_medical_at' => now(),
        ]);
        $this->actingAs($medecin)->post(route('medecin.dossiers.examen', $dossier), ['type' => 'laboratoire', 'libelle' => 'Dosage spécial XYZ', 'priorite' => 'normale'])->assertSessionHasNoErrors();
        $examen = DemandeExamen::firstOrFail();
        $this->assertEquals(0, (float) $examen->prix);

        // Ni prise en charge ni publication sans tarif
        $this->actingAs($labo)->post(route('labo.demandes.prendre', $examen))->assertSessionHasErrors('prix');
        $this->assertSame('en_attente', $examen->fresh()->statut);
        $this->actingAs($labo)->post(route('labo.demandes.publier', $examen), ['resultat' => 'OK'])->assertSessionHasErrors('prix');
        $this->actingAs($labo)->get(route('labo.demandes.show', $examen))->assertOk()->assertSee('hors catalogue');

        // Tarif fixé, puis prise en charge : la caisse est prévenue avec le montant
        $this->actingAs($labo)->patch(route('labo.demandes.tarif', $examen), ['prix' => 4500])->assertSessionHasNoErrors();
        $this->actingAs($labo)->post(route('labo.demandes.prendre', $examen))->assertSessionHasNoErrors();
        $n = $caissier->notifications()->get()->firstWhere('data.titre', 'Examen à facturer');
        $this->assertStringContainsString('4 500', $n->data['message']);

        // Ou directement à la publication
        $this->actingAs($medecin)->post(route('medecin.dossiers.examen', $dossier), ['type' => 'laboratoire', 'libelle' => 'Autre dosage', 'priorite' => 'normale']);
        $autre = DemandeExamen::latest('id')->firstOrFail();
        $this->actingAs($labo)->post(route('labo.demandes.publier', $autre), ['resultat' => 'Normal', 'prix' => 3000])->assertSessionHasNoErrors();
        $this->assertEquals(3000, (float) $autre->fresh()->prix);
    }
}
