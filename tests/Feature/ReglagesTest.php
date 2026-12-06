<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\CategorieHospitalisation;
use App\Models\DemandeExamen;
use App\Models\Dossier;
use App\Models\ExamenCatalogue;
use App\Models\Facture;
use App\Models\Hospitalisation;
use App\Models\JournalActivite;
use App\Models\Lit;
use App\Models\Parametre;
use App\Models\User;
use App\Services\ReglagesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Page « Tarifs & réglages » (Directeur seul) : catalogue des examens, catégories d'hospitalisation et tarif par nuitée,
 * affectation des lits, paramètres généraux. Chaque modification est inscrite au journal.
 */
class ReglagesTest extends TestCase
{
    use RefreshDatabase;

    protected User $directeur;

    protected User $medecin;

    protected Bloc $bloc;

    protected Dossier $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directeur = User::factory()->superAdmin()->create();
        $this->bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $this->medecin = User::factory()->medecin()->create(['bloc_id' => $this->bloc->id]);
        $patient = User::factory()->patient()->create(['name' => 'Kossi Amegah', 'assurance_nom' => null, 'taux_couverture' => 0]);
        $this->dossier = Dossier::create([
            'patient_id' => $patient->id, 'code_acces' => 'PAT-REGL01', 'pin' => '2222', 'statut' => StatutDossier::EnCours,
            'bloc_id' => $this->bloc->id, 'medecin_id' => $this->medecin->id, 'taken_at' => now()->subHour(),
        ]);
    }

    public function test_seul_le_directeur_accede_aux_tarifs_et_reglages(): void
    {
        foreach (['hospitalisation' => 'Hospitalisation standard', 'examens' => 'Catalogue des examens', 'parametres' => 'Tarif de la consultation'] as $onglet => $contenu) {
            $this->actingAs($this->directeur)->get(route('admin.reglages.index', ['onglet' => $onglet]))->assertOk()
                ->assertSee('Tarifs & réglages')->assertSee($contenu);
        }

        foreach (['comptable', 'caissier', 'medecin', 'secretaire', 'pharmacien', 'laborantin', 'patient'] as $role) {
            $u = User::factory()->{$role}()->create(['bloc_id' => $role === 'medecin' ? $this->bloc->id : null]);
            $this->actingAs($u)->get(route('admin.reglages.index'))->assertForbidden();
            $this->actingAs($u)->post(route('admin.reglages.examens.store'), ['type' => 'laboratoire', 'libelle' => 'Pirate', 'prix' => 1])->assertForbidden();
            $this->actingAs($u)->patch(route('admin.reglages.parametres'), ['parametres' => ['tarif_consultation' => 1]])->assertForbidden();
        }
        $this->assertDatabaseMissing('examens_catalogue', ['libelle' => 'Pirate']);
        $this->assertSame(0, Parametre::count());

        // Le menu du Directeur mène à la page
        $this->actingAs($this->directeur)->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.reglages.index'));
    }

    public function test_catalogue_des_examens_crud_et_prix_repris_par_le_medecin(): void
    {
        // Catalogue repris du code par la migration
        $this->assertSame(16, ExamenCatalogue::count());
        $this->assertEquals(4000, ExamenCatalogue::prixDe('laboratoire', 'CRP'));

        // Création
        $this->actingAs($this->directeur)->post(route('admin.reglages.examens.store'), ['type' => 'laboratoire', 'libelle' => 'Ionogramme sanguin', 'prix' => 7500])
            ->assertRedirect(route('admin.reglages.index', ['onglet' => 'examens']))->assertSessionHasNoErrors();
        $examen = ExamenCatalogue::where('libelle', 'Ionogramme sanguin')->firstOrFail();
        $this->assertSame($this->directeur->id, $examen->updated_by);

        // Doublon et prix invalide refusés
        $this->actingAs($this->directeur)->post(route('admin.reglages.examens.store'), ['type' => 'laboratoire', 'libelle' => 'Ionogramme sanguin', 'prix' => 1])
            ->assertSessionHasErrors('libelle');
        $this->actingAs($this->directeur)->post(route('admin.reglages.examens.store'), ['type' => 'laboratoire', 'libelle' => 'Test', 'prix' => -5])
            ->assertSessionHasErrors('prix');
        $this->actingAs($this->directeur)->post(route('admin.reglages.examens.store'), ['type' => 'laboratoire', 'libelle' => 'Test', 'prix' => 12.5])
            ->assertSessionHasErrors('prix');

        // Le médecin le voit dans la liste et la demande prend le prix du catalogue
        $this->actingAs($this->medecin)->get(route('medecin.dossiers.show', $this->dossier))->assertOk()->assertSee('Ionogramme sanguin');
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.examen', $this->dossier), ['type' => 'laboratoire', 'libelle' => 'Ionogramme sanguin', 'priorite' => 'normale'])
            ->assertSessionHasNoErrors();
        $this->assertEquals(7500, (float) DemandeExamen::latest('id')->first()->prix);

        // Modification du prix : nouvelles demandes au nouveau prix, l'ancienne garde le sien
        $this->actingAs($this->directeur)->patch(route('admin.reglages.examens.update', $examen), ['type' => 'laboratoire', 'libelle' => 'Ionogramme sanguin', 'prix' => 8000, 'actif' => 1])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.examen', $this->dossier), ['type' => 'laboratoire', 'libelle' => 'Ionogramme sanguin', 'priorite' => 'urgente']);
        $this->assertEquals([7500, 8000], DemandeExamen::orderBy('id')->pluck('prix')->map(fn ($p) => (float) $p)->all());

        // Désactivé : n'est plus proposé et n'a plus de prix
        $this->actingAs($this->directeur)->patch(route('admin.reglages.examens.update', $examen), ['type' => 'laboratoire', 'libelle' => 'Ionogramme sanguin', 'prix' => 8000])
            ->assertSessionHasNoErrors();
        $this->assertFalse($examen->fresh()->actif);
        $this->assertArrayNotHasKey('Ionogramme sanguin', ExamenCatalogue::pourFormulaire()['laboratoire']);
        $this->assertEquals(0, ExamenCatalogue::prixDe('laboratoire', 'Ionogramme sanguin'));

        // Suppression
        $this->actingAs($this->directeur)->delete(route('admin.reglages.examens.destroy', $examen))->assertSessionHasNoErrors();
        $this->assertModelMissing($examen);
        $this->assertEquals(2, DemandeExamen::count(), 'Les demandes déjà faites restent.');

        $journal = JournalActivite::where('action', 'reglages.examen')->orderBy('id')->pluck('description')->all();
        $this->assertCount(4, $journal);
        $this->assertStringContainsString('ajouté', $journal[0]);
        $this->assertStringContainsString('prix 7 500 FCFA → 8 000 FCFA', $journal[1]);
        $this->assertStringContainsString('désactivé', $journal[2]);
        $this->assertStringContainsString('supprimé', $journal[3]);
    }

    public function test_categories_d_hospitalisation_tarif_par_nuitee_et_lits(): void
    {
        $standard = CategorieHospitalisation::where('par_defaut', true)->firstOrFail();
        $litA = Lit::create(['bloc_id' => $this->bloc->id, 'numero' => 'MED-01', 'statut' => 'libre']);
        $litB = Lit::create(['bloc_id' => $this->bloc->id, 'numero' => 'MED-02', 'statut' => 'libre']);

        // Nouvelle catégorie
        $this->actingAs($this->directeur)->post(route('admin.reglages.categories.store'), ['nom' => 'Chambre VIP', 'tarif_nuitee' => 40000, 'description' => 'Chambre seule climatisée'])
            ->assertSessionHasNoErrors();
        $vip = CategorieHospitalisation::where('nom', 'Chambre VIP')->firstOrFail();
        $this->assertFalse($vip->par_defaut);

        // Le lit A passe en VIP, le lit B reste « par défaut »
        $this->actingAs($this->directeur)->patch(route('admin.reglages.lits'), ['lits' => [$litA->id => $vip->id, $litB->id => '']])->assertSessionHasNoErrors();
        $this->assertSame($vip->id, $litA->fresh()->categorie_hospitalisation_id);
        $this->assertNull($litB->fresh()->categorie_hospitalisation_id);
        $this->assertEquals(40000, $litA->fresh()->tarifNuitee());

        // Tarif standard modifié : s'applique aux lits sans catégorie et à config('gesthos.tarif_nuitee')
        $this->actingAs($this->directeur)->patch(route('admin.reglages.categories.update', $standard), ['nom' => 'Hospitalisation standard', 'tarif_nuitee' => 18000])
            ->assertSessionHasNoErrors();
        $this->assertEquals(18000, $litB->fresh()->tarifNuitee());
        $this->assertEquals(18000, config('gesthos.tarif_nuitee'));
        $this->assertTrue($standard->fresh()->par_defaut && $standard->fresh()->actif, 'La catégorie par défaut reste active.');

        // Le médecin hospitalise le patient en VIP, 2 nuits : facturées au tarif VIP de l'entrée
        $this->actingAs($this->medecin)->get(route('medecin.dossiers.show', $this->dossier))->assertOk()->assertSee('Chambre VIP (40 000 FCFA/nuit)', false);
        $this->travelTo(now()->subDays(2)->setTime(19, 0));
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.lit', $this->dossier), ['lit_id' => $litA->id])->assertSessionHasNoErrors();
        $this->travelBack();
        $this->assertEquals(40000, (float) Hospitalisation::firstOrFail()->tarif_nuitee);

        // Une hausse du tarif VIP ne touche pas le séjour commencé
        $this->actingAs($this->directeur)->patch(route('admin.reglages.categories.update', $vip), ['nom' => 'Chambre VIP', 'tarif_nuitee' => 45000, 'actif' => 1])->assertSessionHasNoErrors();
        $caissier = User::factory()->caissier()->create();
        $this->actingAs($caissier)->post(route('caisse.facturer', $this->dossier))->assertRedirect();
        $ligne = Facture::firstOrFail()->lignes->firstWhere('type', 'hospitalisation');
        $this->assertSame(2, $ligne->quantite);
        $this->assertEquals(40000, (float) $ligne->prix_unitaire);
        $this->assertEquals(80000, (float) $ligne->montant);

        // La catégorie par défaut ne se supprime pas ; une autre oui, ses lits reviennent au tarif par défaut
        $this->actingAs($this->directeur)->delete(route('admin.reglages.categories.destroy', $standard))->assertSessionHasErrors('categorie');
        $this->actingAs($this->directeur)->delete(route('admin.reglages.categories.destroy', $vip))->assertSessionHasNoErrors();
        $this->assertNull($litA->fresh()->categorie_hospitalisation_id);
        $this->assertEquals(18000, $litA->fresh()->tarifNuitee());
        $this->assertEquals(40000, (float) Hospitalisation::firstOrFail()->tarif_nuitee, 'Le séjour garde son tarif.');

        // Changer de catégorie par défaut : une seule à la fois
        $this->actingAs($this->directeur)->post(route('admin.reglages.categories.store'), ['nom' => 'Salle commune', 'tarif_nuitee' => 10000, 'par_defaut' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Salle commune'], CategorieHospitalisation::where('par_defaut', true)->pluck('nom')->all());
        $this->assertEquals(10000, config('gesthos.tarif_nuitee'));

        $this->assertGreaterThanOrEqual(5, JournalActivite::where('action', 'reglages.hospitalisation')->count());
    }

    public function test_minimum_de_nuitees_facturees(): void
    {
        $lit = Lit::create(['bloc_id' => $this->bloc->id, 'numero' => 'MED-03', 'statut' => 'libre']);
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.lit', $this->dossier), ['lit_id' => $lit->id])->assertSessionHasNoErrors();
        $caissier = User::factory()->caissier()->create();

        // Par défaut : 1 nuitée facturée même sans nuit passée
        $this->actingAs($caissier)->post(route('caisse.facturer', $this->dossier));
        $this->assertSame(1, Facture::firstOrFail()->lignes->firstWhere('type', 'hospitalisation')->quantite);

        // Minimum porté à 2 nuitées depuis la page du Directeur
        $this->actingAs($this->directeur)->patch(route('admin.reglages.parametres'), ['onglet' => 'hospitalisation', 'parametres' => ['hospitalisation_minimum_nuitees' => 2]])
            ->assertRedirect(route('admin.reglages.index', ['onglet' => 'hospitalisation']));
        $this->actingAs($caissier)->post(route('caisse.facturer', $this->dossier));
        $this->assertSame(2, Facture::firstOrFail()->fresh('lignes')->lignes->firstWhere('type', 'hospitalisation')->quantite);

        // 0 = aucun minimum
        $this->actingAs($this->directeur)->patch(route('admin.reglages.parametres'), ['parametres' => ['hospitalisation_minimum_nuitees' => 0]]);
        $this->actingAs($caissier)->post(route('caisse.facturer', $this->dossier));
        $this->assertNull(Facture::firstOrFail()->fresh('lignes')->lignes->firstWhere('type', 'hospitalisation'));
    }

    public function test_parametres_modifies_appliques_partout_puis_reinitialises(): void
    {
        $reglages = app(ReglagesService::class);
        $defautConsultation = $reglages->defaut('tarif_consultation');

        $this->actingAs($this->directeur)->patch(route('admin.reglages.parametres'), ['parametres' => [
            'tarif_consultation' => 6500, 'etablissement' => 'Clinique Sainte-Marie', 'secretariat_acces_minutes' => 30,
            'peremption_alerte_jours' => 60, 'peremption_critique_jours' => 20,
        ]])->assertSessionHasNoErrors()->assertRedirect(route('admin.reglages.index', ['onglet' => 'parametres']));

        $this->assertSame('6500', Parametre::where('cle', 'tarif_consultation')->value('valeur'));
        $this->assertSame($this->directeur->id, Parametre::where('cle', 'tarif_consultation')->value('updated_by'));

        // Relu au démarrage de chaque requête (config('gesthos.…'))
        config(['gesthos.tarif_consultation' => 1, 'gesthos.etablissement' => 'X']);
        $reglages->appliquer();
        $this->assertSame(6500, config('gesthos.tarif_consultation'));
        $this->assertSame('Clinique Sainte-Marie', config('gesthos.etablissement'));
        $this->assertSame(30, config('gesthos.secretariat_acces_minutes'));

        // La facture utilise le nouveau tarif de consultation
        $caissier = User::factory()->caissier()->create();
        $this->actingAs($caissier)->post(route('caisse.facturer', $this->dossier));
        $this->assertEquals(6500, (float) Facture::firstOrFail()->lignes->firstWhere('type', 'consultation')->prix_unitaire);

        // Contrôles : bornes, cohérence des délais de péremption, valeur inchangée non journalisée
        $this->actingAs($this->directeur)->patch(route('admin.reglages.parametres'), ['parametres' => ['tarif_consultation' => -1]])->assertSessionHasErrors('parametres.tarif_consultation');
        $this->actingAs($this->directeur)->patch(route('admin.reglages.parametres'), ['parametres' => ['peremption_critique_jours' => 90]])->assertSessionHasErrors('parametres.peremption_critique_jours');
        $avant = JournalActivite::where('action', 'reglages.parametre')->count();
        $this->actingAs($this->directeur)->patch(route('admin.reglages.parametres'), ['parametres' => ['tarif_consultation' => 6500]])->assertSessionHas('success', 'Aucun changement.');
        $this->assertSame($avant, JournalActivite::where('action', 'reglages.parametre')->count());

        // Page : valeur, mention « Modifié » et historique
        $this->actingAs($this->directeur)->get(route('admin.reglages.index', ['onglet' => 'parametres']))->assertOk()
            ->assertSee('Clinique Sainte-Marie')->assertSee('Modifié')
            ->assertSee('Réglage « Tarif de la consultation » : '.number_format($defautConsultation, 0, ',', ' ').' '.config('gesthos.devise').' → 6 500 '.config('gesthos.devise'), false);

        // Réinitialisation : retour à la valeur du fichier .env
        $this->actingAs($this->directeur)->delete(route('admin.reglages.parametres.reinitialiser', 'tarif_consultation'), ['onglet' => 'parametres'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('parametres', ['cle' => 'tarif_consultation']);
        $this->assertSame($defautConsultation, config('gesthos.tarif_consultation'));
        $this->assertStringContainsString('réinitialisé', JournalActivite::where('action', 'reglages.parametre')->latest('id')->value('description'));
        $this->actingAs($this->directeur)->delete(route('admin.reglages.parametres.reinitialiser', 'inconnu'))->assertNotFound();
    }
}
