<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\DemandeExamen;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\JournalActivite;
use App\Models\MedicamentStock;
use App\Models\Ordonnance;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tout acte facturable est signalé à la caisse (notification + liste « Dossiers à facturer ») ; un dossier déjà payé
 * reçoit une facture complémentaire pour les actes ajoutés ; le médecin peut modifier une ordonnance validée.
 */
class SuiviFacturationTest extends TestCase
{
    use RefreshDatabase;

    protected User $caissier;

    protected User $medecin;

    protected User $pharmacien;

    protected Dossier $dossier;

    protected MedicamentStock $amox;

    protected MedicamentStock $para;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gesthos.tarif_consultation' => 5000]);
        $this->caissier = User::factory()->caissier()->create();
        $this->pharmacien = User::factory()->pharmacien()->create();
        $bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $this->medecin = User::factory()->medecin()->create(['bloc_id' => $bloc->id]);
        $patient = User::factory()->patient()->create(['name' => 'Kossi Agbeko']);
        $this->dossier = Dossier::create([
            'patient_id' => $patient->id, 'code_acces' => 'PAT-SUIVI1', 'pin' => '0000', 'statut' => StatutDossier::GueriSuivi,
            'bloc_id' => $bloc->id, 'medecin_id' => $this->medecin->id, 'taken_at' => now()->subDay(), 'statut_medical_at' => now(),
            'prochain_rdv' => now()->addWeek(),
        ]);
        $stock = app(StockService::class);
        $this->amox = MedicamentStock::create(['nom_molecule' => 'Amoxicilline', 'prix_unitaire' => 300, 'seuil_alerte_rupture' => 1]);
        $this->para = MedicamentStock::create(['nom_molecule' => 'Paracétamol', 'prix_unitaire' => 50, 'seuil_alerte_rupture' => 1]);
        foreach ([$this->amox, $this->para] as $m) {
            $stock->entreeLot($m, ['numero_lot' => 'L-'.$m->id, 'quantite' => 100, 'date_expiration' => now()->addYear()->toDateString()], $this->pharmacien);
        }
    }

    protected function payerToutLeDossier(): Facture
    {
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier));
        $f = Facture::latest('id')->firstOrFail();
        $this->actingAs($this->caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 0]);
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => $f->resteDu(), 'mode' => 'especes'])->assertSessionHasNoErrors();

        return $f->fresh();
    }

    protected function prescrire(array $lignes): Ordonnance
    {
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.ordonnance', $this->dossier), ['lignes' => $lignes])->assertSessionHasNoErrors();

        return Ordonnance::latest('id')->firstOrFail();
    }

    public function test_medicaments_delivres_apres_paiement_sont_ajoutes_a_la_meme_facture(): void
    {
        $f = $this->payerToutLeDossier();
        $this->assertSame('payee', $f->statut);
        $this->assertEquals(5000, (float) $f->total);

        $this->travel(2)->hours();
        // Patient guéri en suivi : le médecin prescrit encore, la pharmacie délivre
        $ord = $this->prescrire([['medicament_stock_id' => $this->amox->id, 'quantite' => 6, 'posologie' => '1 × 3/j']]);
        $this->caissier->notifications()->delete();
        $this->actingAs($this->pharmacien)->post(route('pharmacie.ordonnances.delivrer', $ord), ['quantites' => [$ord->lignes->first()->id => 6]])->assertSessionHasNoErrors();

        $notif = $this->caissier->notifications()->firstOrFail();
        $this->assertSame('Médicaments à encaisser', $notif->data['titre']);
        $this->assertStringContainsString('1 800', $notif->data['message']);
        $this->assertStringContainsString('à ajouter à sa facture '.$f->numero, $notif->data['message']);
        $this->assertSame('warning', $notif->data['niveau']);
        $this->assertNotNull($this->dossier->fresh()->a_facturer_depuis);

        // Le dossier revient dans les listes de la caisse
        $this->actingAs($this->caissier)->get(route('caisse.a-facturer'))->assertOk()->assertSee('Kossi Agbeko')->assertSee('Ajouter les nouveaux actes');
        $this->actingAs($this->caissier)->get(route('caisse.dashboard'))->assertOk()->assertSee('Kossi Agbeko');
        $this->actingAs($this->caissier)->get(route('caisse.factures.show', $f))->assertOk()->assertSee('Nouveaux actes à facturer');

        // Ajout à la même facture : un nouveau lot horodaté, le paiement reste acquis
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier))->assertSessionHas('success');
        $this->assertSame(1, Facture::count());
        $f->refresh()->load('lignes');
        $this->assertEquals(6800, (float) $f->total);
        $this->assertEquals(5000, (float) $f->montant_paye);
        $this->assertEquals(1800, $f->resteDu());
        $this->assertSame('partielle', $f->statut);
        $this->assertCount(2, $f->lots());
        $this->assertNull($this->dossier->fresh()->a_facturer_depuis);

        // Historique : émission, paiement, ajout avec la situation « avant »
        $this->assertSame(['emission', 'paiement', 'ajout'], $f->evenements->pluck('type')->all());
        $ajout = $f->evenements->last();
        $this->assertEquals(['total' => 5000, 'paye' => 5000, 'reste_du' => 0], array_intersect_key(array_map('floatval', $ajout->details['avant']), array_flip(['total', 'paye', 'reste_du'])));
        $this->assertEquals(1800, (float) $ajout->montant);
        $this->actingAs($this->caissier)->get(route('caisse.factures.show', $f))->assertOk()
            ->assertSee('Historique de la facture')->assertSee('Nouveaux actes du')->assertSee('Reste à payer à ce moment')->assertSee('Facture initiale');

        // Le premier reçu garde la situation du jour du paiement
        $recu = $f->paiements()->firstOrFail();
        $this->actingAs($this->caissier)->get(route('caisse.recus.show', $recu))->assertOk()->assertSee('Facture soldée')->assertSee('De nouveaux actes ont été ajoutés depuis');

        // Encaissement du reste, puis plus rien à facturer
        $this->actingAs($this->caissier)->post(route('caisse.paiements.store', $f), ['montant' => 1800, 'mode' => 'mobile_money', 'reference' => 'TX1'])->assertSessionHasNoErrors();
        $this->assertSame('payee', $f->fresh()->statut);
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier))->assertSessionHas('success', fn ($m) => str_contains($m, 'Rien de nouveau'));
        $this->assertSame(1, Facture::count());
        $this->actingAs($this->caissier)->get(route('caisse.a-facturer'))->assertDontSee('Kossi Agbeko');
    }

    public function test_les_factures_complementaires_existantes_sont_regroupees(): void
    {
        $f1 = $this->payerToutLeDossier();
        $session = $this->caissier->sessionsCaisse()->firstOrFail();
        // Ancienne version : une facture complémentaire séparée, en partie payée
        $f2 = Facture::create(['numero' => Facture::prochainNumero(), 'dossier_id' => $this->dossier->id, 'emise_par' => $this->caissier->id,
            'emise_at' => now()->addMinute(), 'statut' => 'partielle', 'total' => 1800, 'part_assurance' => 0, 'reste_a_charge' => 1800, 'montant_paye' => 800, 'taux_couverture' => 0]);
        $f2->lignes()->create(['type' => 'medicament', 'libelle' => 'Amoxicilline', 'quantite' => 6, 'prix_unitaire' => 300, 'montant' => 1800]);
        $p2 = \App\Models\Paiement::create(['numero_recu' => 'REC-TEST-2', 'facture_id' => $f2->id, 'session_caisse_id' => $session->id, 'caissier_id' => $this->caissier->id, 'montant' => 800, 'mode' => 'especes']);
        $p2->forceFill(['created_at' => now()->addMinutes(2)])->saveQuietly();

        $fusion = app(\App\Services\FacturationService::class)->regrouperFactures($this->dossier->id);
        $this->assertSame($f1->id, $fusion->id);
        $this->assertSame('annulee', $f2->fresh()->statut);
        $this->assertEquals(6800, (float) $fusion->total);
        $this->assertEquals(5800, (float) $fusion->montant_paye);
        $this->assertEquals(1000, $fusion->resteDu());
        $this->assertSame('partielle', $fusion->statut);
        $this->assertSame($f1->id, $p2->fresh()->facture_id);
        $this->assertSame(['emission', 'paiement', 'ajout', 'paiement'], $fusion->evenements()->pluck('type')->all());
    }

    public function test_une_facture_ouverte_non_payee_est_mise_a_jour_avec_les_nouveaux_actes(): void
    {
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier));
        $ord = $this->prescrire([['medicament_stock_id' => $this->para->id, 'quantite' => 10]]);
        $this->actingAs($this->pharmacien)->post(route('pharmacie.ordonnances.delivrer', $ord), ['quantites' => [$ord->lignes->first()->id => 10]]);

        $f = Facture::firstOrFail();
        $this->actingAs($this->caissier)->get(route('caisse.factures.show', $f))->assertSee('Ajouter les nouveaux actes à la facture');
        $this->actingAs($this->caissier)->post(route('caisse.facturer', $this->dossier));
        $this->assertSame(1, Facture::count());
        $this->assertEquals(5500, (float) $f->fresh()->total);
    }

    public function test_consultation_examen_et_fin_de_soins_notifient_la_caisse(): void
    {
        $bloc = $this->dossier->bloc;
        $nouveau = Dossier::create(['patient_id' => $this->dossier->patient_id, 'code_acces' => 'PAT-SUIVI2', 'pin' => '1111', 'statut' => StatutDossier::Oriente, 'bloc_id' => $bloc->id]);
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.prendre', $nouveau))->assertSessionHasNoErrors();
        $this->assertSame('Consultation à facturer', $this->caissier->notifications()->firstOrFail()->data['titre']);

        $this->actingAs($this->medecin)->post(route('medecin.dossiers.examen', $nouveau), ['type' => 'laboratoire', 'libelle' => 'Goutte épaisse / Test paludisme', 'priorite' => 'normale']);
        $labo = User::factory()->laborantin()->create();
        $this->actingAs($labo)->post(route('labo.demandes.prendre', DemandeExamen::firstOrFail()))->assertSessionHasNoErrors();
        $this->assertSame(2, $this->caissier->notifications()->count());

        $this->actingAs($this->medecin)->patch(route('medecin.dossiers.statut', $nouveau), ['statut' => 'gueri_libere', 'compte_rendu' => 'RAS'])->assertSessionHasNoErrors();
        $titres = $this->caissier->notifications()->get()->filter(fn ($n) => $n->data['dossier_id'] === $nouveau->id)->pluck('data.titre')->sort()->values()->all();
        $this->assertSame(['Consultation à facturer', 'Dossier à facturer', 'Examen à facturer'], $titres);
    }

    public function test_le_medecin_modifie_une_ordonnance_validee(): void
    {
        $ord = $this->prescrire([
            ['medicament_stock_id' => $this->amox->id, 'quantite' => 6],
            ['medicament_stock_id' => $this->para->id, 'quantite' => 10],
        ]);
        [$l1, $l2] = $ord->lignes->sortBy('id')->values()->all();

        // Avant délivrance : tout se modifie (quantité, ligne retirée, ligne ajoutée)
        $this->pharmacien->notifications()->delete();
        $this->actingAs($this->medecin)->put(route('medecin.dossiers.ordonnances.update', [$this->dossier, $ord]), ['lignes' => [
            ['id' => $l1->id, 'medicament_stock_id' => $this->amox->id, 'quantite' => 9, 'posologie' => '1 × 3/j', 'duree' => '3 j'],
            ['medicament_stock_id' => $this->para->id, 'quantite' => 4],
        ], 'notes' => 'Après les repas'])->assertSessionHasNoErrors();
        $ord->refresh()->load('lignes');
        $this->assertCount(2, $ord->lignes);
        $this->assertNull($ord->lignes->firstWhere('id', $l2->id));
        $this->assertSame(9, $ord->lignes->firstWhere('id', $l1->id)->quantite);
        $this->assertSame('Après les repas', $ord->notes);
        $this->assertNotNull($ord->modifiee_at);
        $this->assertSame('Ordonnance modifiée', $this->pharmacien->notifications()->firstOrFail()->data['titre']);
        $this->assertSame(1, JournalActivite::where('action', 'ordonnance.modifiee')->count());
        $this->actingAs($this->pharmacien)->get(route('pharmacie.ordonnances.show', $ord))->assertSee('Ordonnance modifiée par le médecin');

        // Délivrance complète, puis le médecin ajoute un médicament : l'ordonnance repart à la pharmacie
        $quantites = $ord->lignes->mapWithKeys(fn ($l) => [$l->id => $l->quantite])->all();
        $this->actingAs($this->pharmacien)->post(route('pharmacie.ordonnances.delivrer', $ord), ['quantites' => $quantites]);
        $this->assertSame('delivree', $ord->fresh()->statut);
        $lignes = $ord->fresh('lignes')->lignes->map(fn ($l) => ['id' => $l->id, 'medicament_stock_id' => $l->medicament_stock_id, 'quantite' => $l->quantite])->all();

        // Une ligne délivrée ne descend pas sous la quantité délivrée, ne se retire pas, ne change pas de médicament
        $moins = $lignes;
        $moins[0]['quantite'] = 2;
        $this->actingAs($this->medecin)->put(route('medecin.dossiers.ordonnances.update', [$this->dossier, $ord]), ['lignes' => $moins])->assertSessionHasErrors('ordonnance_'.$ord->id);
        $this->actingAs($this->medecin)->put(route('medecin.dossiers.ordonnances.update', [$this->dossier, $ord]), ['lignes' => [$lignes[0]]])->assertSessionHasErrors('ordonnance_'.$ord->id);
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.ordonnances.annuler', [$this->dossier, $ord]))->assertSessionHasErrors('ordonnance_'.$ord->id);

        $plus = $lignes;
        $plus[0]['quantite'] += 3;
        $this->actingAs($this->medecin)->put(route('medecin.dossiers.ordonnances.update', [$this->dossier, $ord]), ['lignes' => $plus])->assertSessionHasNoErrors();
        $this->assertSame('partielle', $ord->fresh()->statut);
        $this->actingAs($this->pharmacien)->get(route('pharmacie.ordonnances.index'))->assertSee('#'.$ord->id);

        // Le dossier montre le bouton Modifier au médecin traitant ; un autre médecin ne peut pas modifier
        $this->actingAs($this->medecin)->get(route('medecin.dossiers.show', $this->dossier))->assertOk()->assertSee('Enregistrer les modifications');
        $autre = User::factory()->medecin()->create();
        $this->actingAs($autre)->put(route('medecin.dossiers.ordonnances.update', [$this->dossier, $ord]), ['lignes' => $plus])->assertForbidden();
    }

    public function test_annulation_d_une_ordonnance_non_delivree(): void
    {
        $ord = $this->prescrire([['medicament_stock_id' => $this->amox->id, 'quantite' => 6]]);
        $this->actingAs($this->medecin)->post(route('medecin.dossiers.ordonnances.annuler', [$this->dossier, $ord]))->assertSessionHasNoErrors();
        $this->assertSame('annulee', $ord->fresh()->statut);
        $this->actingAs($this->pharmacien)->post(route('pharmacie.ordonnances.delivrer', $ord), ['quantites' => [$ord->lignes->first()->id => 6]])->assertSessionHasErrors('statut');
        $this->actingAs($this->medecin)->put(route('medecin.dossiers.ordonnances.update', [$this->dossier, $ord]), ['lignes' => [
            ['id' => $ord->lignes->first()->id, 'medicament_stock_id' => $this->amox->id, 'quantite' => 3],
        ]])->assertSessionHasErrors('ordonnance_'.$ord->id);
    }
}
