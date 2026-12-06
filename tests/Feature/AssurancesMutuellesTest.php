<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\DemandeExamen;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\MedicamentStock;
use App\Models\Mutuelle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Assurances par catégorie : mutuelles et taux saisis par le Directeur, médicaments non remboursés indiqués par le
 * pharmacien, part d'assurance propre à chaque acte (et à chaque lot ajouté après un paiement).
 */
class AssurancesMutuellesTest extends TestCase
{
    use RefreshDatabase;

    protected User $directeur;

    protected User $pharmacien;

    protected User $caissier;

    protected User $medecin;

    protected User $patient;

    protected Dossier $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gesthos.tarif_consultation' => 10000, 'gesthos.tarif_consultation_suivi' => 0]);
        $this->directeur = User::factory()->superAdmin()->create();
        $this->pharmacien = User::factory()->pharmacien()->create();
        $this->caissier = User::factory()->caissier()->create();
        $bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $this->medecin = User::factory()->medecin()->create(['bloc_id' => $bloc->id]);
        $this->patient = User::factory()->patient()->create(['name' => 'Abdoulaye Temimou', 'assurance_nom' => null, 'taux_couverture' => 0]);
        $this->dossier = Dossier::create([
            'patient_id' => $this->patient->id, 'code_acces' => 'PAT-MUT001', 'pin' => '7777', 'statut' => StatutDossier::GueriSuivi,
            'bloc_id' => $bloc->id, 'medecin_id' => $this->medecin->id, 'taken_at' => now()->subHour(), 'statut_medical_at' => now(),
        ]);
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0]);
    }

    protected function cnss(array $taux = []): Mutuelle
    {
        $this->actingAs($this->directeur)->post(route('admin.reglages.mutuelles.store'), $taux + [
            'nom' => 'CNSS', 'taux_consultation' => 80, 'taux_hospitalisation' => 80, 'taux_laboratoire' => 75, 'taux_imagerie' => 0, 'taux_medicament' => 50,
        ])->assertSessionHasNoErrors();

        return Mutuelle::where('nom', 'CNSS')->firstOrFail();
    }

    protected function examen(string $type, string $libelle, int $prix): DemandeExamen
    {
        return DemandeExamen::create(['dossier_id' => $this->dossier->id, 'medecin_id' => $this->medecin->id, 'type' => $type, 'libelle' => $libelle,
            'priorite' => 'normale', 'statut' => 'publiee', 'prix' => $prix, 'publiee_at' => now()]);
    }

    protected function delivrer(MedicamentStock $m, int $quantite): void
    {
        $ord = $this->dossier->ordonnances()->create(['medecin_id' => $this->medecin->id, 'statut' => 'delivree']);
        $ord->lignes()->create(['medicament_stock_id' => $m->id, 'quantite' => $quantite, 'quantite_delivree' => $quantite]);
    }

    protected function facturer(): Facture
    {
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier))->assertRedirect();

        return Facture::firstOrFail()->load('lignes');
    }

    public function test_taux_par_categorie_et_medicaments_non_rembourses(): void
    {
        $cnss = $this->cnss();
        // La pharmacie est prévenue qu'une mutuelle couvrant les médicaments a été ajoutée
        $this->assertNotNull($this->pharmacien->notifications()->get()->firstWhere('data.titre', 'Nouvelle assurance : CNSS'));

        $amox = MedicamentStock::create(['nom_molecule' => 'Amoxicilline', 'prix_unitaire' => 1000, 'seuil_alerte_rupture' => 1]);
        $vitc = MedicamentStock::create(['nom_molecule' => 'Vitamine C', 'prix_unitaire' => 500, 'seuil_alerte_rupture' => 1]);
        $para = MedicamentStock::create(['nom_molecule' => 'Paracétamol', 'prix_unitaire' => 100, 'seuil_alerte_rupture' => 1]);

        // Le pharmacien : vitamine C jamais remboursée ; paracétamol non remboursé par la CNSS
        $this->actingAs($this->pharmacien)->get(route('pharmacie.remboursements'))->assertOk()->assertSee('CNSS')->assertSee('médicaments à 50 %');
        $this->actingAs($this->pharmacien)->post(route('pharmacie.remboursements.store'), [
            'ids' => [$amox->id, $vitc->id, $para->id],
            'remboursable' => [$amox->id => 1, $para->id => 1],
            'rembourse' => [$amox->id => [$cnss->id => 1], $para->id => []],
        ])->assertSessionHasNoErrors();
        $this->assertFalse($vitc->fresh()->remboursable);
        $this->assertTrue($para->fresh()->mutuellesExcluantes->contains($cnss));
        $this->assertFalse($amox->fresh()->mutuellesExcluantes->contains($cnss));

        $this->delivrer($amox, 2);   // 2 000
        $this->delivrer($vitc, 2);   // 1 000
        $this->delivrer($para, 5);   //   500
        $this->examen('laboratoire', 'Glycémie à jeun', 2000);
        $this->examen('radiologie', 'Scanner (TDM)', 60000);
        $f = $this->facturer();
        $this->assertEquals(75500, (float) $f->total);

        // La caisse choisit la CNSS : ses taux s'appliquent catégorie par catégorie
        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $f), [
            'assurance_choix' => (string) $cnss->id, 'numero_assurance' => 'CNSS-77', 'assurance_mode' => 'categories', 'taux' => $cnss->taux(), 'memoriser' => 1,
        ])->assertSessionHasNoErrors();
        $f->refresh()->load('lignes');
        $part = fn (string $debut) => (float) $f->lignes->first(fn ($l) => str_starts_with($l->libelle, $debut))->part_assurance;
        $this->assertEquals(8000, $part('Consultation'));      // 80 %
        $this->assertEquals(1500, $part('Glycémie'));           // 75 %
        $this->assertEquals(0, $part('Scanner'));               // imagerie non couverte
        $this->assertEquals(1000, $part('Amoxicilline'));       // 50 %
        $this->assertEquals(0, $part('Vitamine C'));            // jamais remboursée
        $this->assertEquals(0, $part('Paracétamol'));           // exclu par la CNSS
        $this->assertEquals(10500, (float) $f->part_assurance);
        $this->assertEquals(65000, (float) $f->reste_a_charge);
        $this->assertSame('categories', $f->assurance_mode);
        $this->assertSame($cnss->id, $f->mutuelle_id);
        $this->assertSame($cnss->id, $this->patient->fresh()->mutuelle_id, 'Mémorisée sur la fiche du patient');

        $this->actingAs($this->caissier)->get(route('caisse.factures.show', $f))->assertOk()
            ->assertSee('non remboursé')->assertSee('Taux par catégorie')->assertSee('CNSS');
        // La pharmacie voit sur l'ordonnance ce que la mutuelle du patient ne rembourse pas
        $ordPara = $this->dossier->ordonnances()->whereHas('lignes', fn ($q) => $q->where('medicament_stock_id', $para->id))->firstOrFail();
        $this->actingAs($this->pharmacien)->get(route('pharmacie.ordonnances.show', $ordPara))->assertOk()->assertSee('Non remboursé par CNSS');
    }

    public function test_cas_abdoulaye_chaque_lot_a_sa_part_d_assurance(): void
    {
        // Assurance saisie librement à 25 % sur tout
        $art = MedicamentStock::create(['nom_molecule' => 'Artéméther', 'prix_unitaire' => 6200, 'seuil_alerte_rupture' => 1]);
        $this->delivrer($art, 2);                                        // 12 400
        $this->examen('laboratoire', 'Goutte épaisse', 2500);           //  2 500 (+ consultation 10 000 = 24 900)
        $f = $this->facturer();
        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $f), [
            'assurance_choix' => 'autre', 'assurance_nom' => 'Assurance employeur', 'assurance_mode' => 'categories',
            'taux' => array_fill_keys(array_keys(Mutuelle::CATEGORIES), 25),
        ])->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertEquals(24900, (float) $f->total);
        $this->assertEquals(6225, (float) $f->part_assurance);
        $this->assertEquals(18675, (float) $f->reste_a_charge);
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 18675, 'mode' => 'especes'])->assertSessionHasNoErrors();
        $this->assertSame('payee', $f->fresh()->statut);

        // Nouveaux actes après le paiement : 64 500 F
        $this->travel(5)->minutes();
        $this->examen('radiologie', 'Scanner (TDM)', 60000);
        $this->examen('laboratoire', 'Glycémie à jeun', 2000);
        $this->examen('laboratoire', 'Sel KOP', 1250);
        $this->examen('laboratoire', 'Sels KOP', 1250);
        $f = $this->facturer();
        $lots = $f->lots()->values();
        $this->assertCount(2, $lots);
        $this->assertEquals(6225, $lots[0]->sum(fn ($l) => (float) $l->part_assurance), 'Le premier lot garde sa part');
        $this->assertEquals(64500, $lots[1]->sum(fn ($l) => (float) $l->montant));
        $this->assertEquals(16125, $lots[1]->sum(fn ($l) => (float) $l->part_assurance), '25 % de 64 500, arrondi sur le lot (pas 313 + 313)');
        $this->assertEquals(89400, (float) $f->total);
        $this->assertEquals(22350, (float) $f->part_assurance);
        $this->assertEquals(48375, $f->resteDu());

        $this->actingAs($this->caissier)->get(route('caisse.factures.show', $f))->assertOk()
            ->assertSeeInOrder(['Avant :', 'la facture était de', '24 900', 'L\'assurance en prenait', '6 225', 'il restait donc', '18 675', 'à la charge du patient',
                'il avait payé', '18 675', 'il ne lui restait rien à régler'], false)
            ->assertSeeInOrder(['Nouveaux actes :', '64 500', 'L\'assurance en prend', '16 125', 'le patient doit donc', '48 375', 'pour ces actes'], false)
            ->assertSeeInOrder(['Reste à payer à ce moment :', '48 375'], false);
    }

    public function test_la_mutuelle_du_patient_s_applique_et_ses_taux_sont_figes_sur_la_facture(): void
    {
        $cnss = $this->cnss();
        // Fiche patient : organisme saisi « cnss » (sans lien) → retrouvé par son nom à l'émission
        $this->patient->update(['assurance_nom' => 'cnss', 'numero_assurance' => 'C-1']);
        $f = $this->facturer();
        $this->assertSame($cnss->id, $f->mutuelle_id);
        $this->assertEquals(8000, (float) $f->part_assurance);
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 2000, 'mode' => 'especes'])->assertSessionHasNoErrors();

        // Le Directeur baisse le taux labo ; la facture déjà émise garde le sien (75 %)
        $this->actingAs($this->directeur)->patch(route('admin.reglages.mutuelles.update', $cnss), ['nom' => 'CNSS', 'taux_consultation' => 80,
            'taux_hospitalisation' => 80, 'taux_laboratoire' => 10, 'taux_imagerie' => 0, 'taux_medicament' => 50, 'actif' => 1])->assertSessionHasNoErrors();
        $this->travel(5)->minutes();
        $this->examen('laboratoire', 'Glycémie à jeun', 2000);
        $f = $this->facturer();
        $this->assertEquals(1500, (float) $f->lignes->firstWhere('type', 'examen')->part_assurance);
        $this->assertEquals(8000, (float) $f->lignes->firstWhere('type', 'consultation')->part_assurance);
        $this->assertEquals(500, $f->resteDu());

        // Une mutuelle présente sur une facture ne se supprime pas (on la désactive)
        $this->actingAs($this->directeur)->delete(route('admin.reglages.mutuelles.destroy', $cnss))->assertSessionHasErrors('mutuelle');
        $this->assertNotNull($cnss->fresh());
        $this->actingAs($this->directeur)->get(route('admin.reglages.index', ['onglet' => 'assurances']))->assertOk()
            ->assertSee('CNSS')->assertSee('Analyses de laboratoire')->assertSee('10 %');
    }

    public function test_montant_fixe_consomme_lot_apres_lot(): void
    {
        $f = $this->facturer();
        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $f), [
            'assurance_choix' => 'autre', 'assurance_nom' => 'Mutuelle école', 'assurance_mode' => 'montant', 'assurance_valeur' => 11000,
        ])->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertEquals(10000, (float) $f->part_assurance, 'Plafonné au montant de la facture');
        $this->assertSame('payee', $f->statut);

        // Le reste du plafond (1 000) va au nouvel acte
        $this->travel(5)->minutes();
        $this->examen('laboratoire', 'Glycémie à jeun', 2000);
        $f = $this->facturer();
        $this->assertEquals(1000, (float) $f->lignes->firstWhere('type', 'examen')->part_assurance);
        $this->assertEquals(11000, (float) $f->part_assurance);
        $this->assertEquals(1000, $f->resteDu());
    }

    public function test_acces_et_fiche_medicament(): void
    {
        $cnss = $this->cnss();
        $m = MedicamentStock::create(['nom_molecule' => 'Ibuprofène', 'prix_unitaire' => 200, 'seuil_alerte_rupture' => 1]);
        $this->assertTrue($m->remboursable, 'Remboursable par défaut');

        $this->actingAs($this->caissier)->get(route('pharmacie.remboursements'))->assertForbidden();
        $this->actingAs($this->pharmacien)->get(route('admin.reglages.index', ['onglet' => 'assurances']))->assertForbidden();
        $this->actingAs($this->pharmacien)->post(route('admin.reglages.mutuelles.store'), ['nom' => 'X'])->assertForbidden();

        // Depuis la fiche du médicament : non remboursé par la CNSS
        $this->actingAs($this->pharmacien)->get(route('pharmacie.stocks.show', $m))->assertOk()->assertSee('Remboursement par les assurances');
        $this->actingAs($this->pharmacien)->patch(route('pharmacie.stocks.remboursement', $m), ['remboursable' => 1, 'rembourse' => []])->assertSessionHasNoErrors();
        $this->assertTrue($m->fresh()->mutuellesExcluantes->contains($cnss));
        // Puis non remboursable du tout : le choix par mutuelle est conservé
        $this->actingAs($this->pharmacien)->patch(route('pharmacie.stocks.remboursement', $m), [])->assertSessionHasNoErrors();
        $this->assertFalse($m->fresh()->remboursable);
        $this->assertTrue($m->fresh()->mutuellesExcluantes->contains($cnss));
        $this->actingAs($this->pharmacien)->get(route('pharmacie.stocks.index'))->assertOk()->assertSee('Non remboursable');

        // Taux hors bornes refusés
        $this->actingAs($this->directeur)->post(route('admin.reglages.mutuelles.store'), ['nom' => 'Y', 'taux_consultation' => 120, 'taux_hospitalisation' => 0,
            'taux_laboratoire' => 0, 'taux_imagerie' => 0, 'taux_medicament' => 0])->assertSessionHasErrors('taux_consultation');
        $f = $this->facturer();
        $this->actingAs($this->caissier)->post(route('caisse.factures.assurance', $f), ['assurance_choix' => (string) $cnss->id, 'assurance_mode' => 'categories',
            'taux' => ['consultation' => 150]])->assertSessionHasErrors('taux.consultation');
    }

    public function test_reprise_des_factures_existantes_par_la_migration(): void
    {
        // Facture d'avant : part d'assurance calculée sur le total (25 % de 24 900), rien sur les lignes
        $f = Facture::create(['numero' => 'FAC-ANC-1', 'dossier_id' => $this->dossier->id, 'statut' => 'payee', 'assurance_nom' => 'INAM', 'assurance_mode' => 'taux',
            'taux_couverture' => 25, 'total' => 24900, 'part_assurance' => 6225, 'reste_a_charge' => 18675, 'montant_paye' => 18675, 'emise_at' => now()]);
        foreach ([['consultation', 'Consultation médicale', 10000], ['examen', 'Scanner (TDM) (Imagerie / Radiologie)', 12399], ['examen', 'NFS (Laboratoire d\'analyses)', 2501]] as [$type, $libelle, $montant]) {
            $f->lignes()->create(['type' => $type, 'libelle' => $libelle, 'quantite' => 1, 'prix_unitaire' => $montant, 'montant' => $montant, 'ajoutee_at' => now()]);
        }
        \Illuminate\Support\Facades\DB::table('facture_lignes')->update(['categorie' => null, 'part_assurance' => 0, 'taux_assurance' => null]);

        $migration = require database_path('migrations/2026_10_26_000001_assurances_par_categorie.php');
        (new \ReflectionMethod($migration, 'reprendreLignes'))->invoke($migration);

        $lignes = $f->fresh()->lignes->keyBy('libelle');
        $this->assertSame('imagerie', $lignes['Scanner (TDM) (Imagerie / Radiologie)']->categorie);
        $this->assertSame('laboratoire', $lignes['NFS (Laboratoire d\'analyses)']->categorie);
        $this->assertEquals(6225, $lignes->sum(fn ($l) => (float) $l->part_assurance), 'La somme des parts reste celle de la facture');
        $this->assertEquals(2500, (float) $lignes['Consultation médicale']->part_assurance);
        $this->assertSame(25, $lignes['Consultation médicale']->taux_assurance);
    }
}
