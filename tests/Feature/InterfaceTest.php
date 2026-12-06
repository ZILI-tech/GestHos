<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\JournalActivite;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Logo officiel de l'application, icône d'onglet, conservation de la saisie entre les cartes du dossier médecin
 * et journal d'activité sans limite de longueur.
 */
class InterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_logo_officiel_et_l_icone_sont_utilises_partout(): void
    {
        foreach (['images/gesthos-logo.png', 'images/gesthos-logo-mot.png', 'images/gesthos-icone.png', 'images/apple-touch-icon.png', 'favicon.ico'] as $fichier) {
            $this->assertFileExists(public_path($fichier));
            $this->assertGreaterThan(1000, filesize(public_path($fichier)), $fichier.' ne doit pas être vide');
        }

        $this->get('/')->assertOk()->assertSee('images/gesthos-logo.png')->assertSee('favicon.ico');
        $this->get(route('login'))->assertOk()->assertSee('images/gesthos-logo.png')->assertSee('apple-touch-icon.png');
        $this->get(route('hopital.login'))->assertOk()->assertSee('images/gesthos-logo.png');

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('images/gesthos-logo-mot.png')->assertSee('favicon.ico');
    }

    public function test_les_cartes_du_dossier_medecin_conservent_leur_saisie(): void
    {
        $bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $medecin = User::factory()->medecin()->create(['bloc_id' => $bloc->id]);
        $patient = User::factory()->patient()->create();
        $dossier = Dossier::create([
            'patient_id' => $patient->id, 'code_acces' => 'PAT-BROU01', 'pin' => '4444', 'statut' => StatutDossier::EnCours,
            'bloc_id' => $bloc->id, 'medecin_id' => $medecin->id, 'taken_at' => now()->subHour(),
        ]);

        $page = $this->actingAs($medecin)->get(route('medecin.dossiers.show', $dossier))->assertOk();
        $page->assertSee('data-brouillons="gesthos.brouillon.'.$medecin->id.'.'.$dossier->id.'."', false);
        foreach (['observations', 'ordonnance', 'examen', 'statut', 'constantes'] as $carte) {
            $page->assertSee('data-brouillon="'.$carte.'"', false);
        }
        // Le bandeau reste masqué tant qu'aucune saisie n'est remise en place (l'attribut « hidden » ne suffit pas face à la classe « flex »)
        $page->assertSee('data-brouillon-notice style="display: none"', false);

        // Une autre vue du dossier (secrétariat, direction) n'a pas de brouillons
        $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.dossiers.show', $dossier))->assertOk()->assertDontSee('data-brouillons=', false);
    }

    public function test_le_journal_accepte_les_descriptions_longues(): void
    {
        $texte = 'Grille salariale — '.str_repeat('niveau d\'études Doctorat (BAC+7/8) → Spécialisation (DES, agrégation…), ', 8);
        $this->assertGreaterThan(255, mb_strlen($texte));

        app(JournalService::class)->log('salaire.modifie', $texte, null, User::factory()->superAdmin()->create());

        $this->assertSame($texte, JournalActivite::where('action', 'salaire.modifie')->value('description'));
    }
}
