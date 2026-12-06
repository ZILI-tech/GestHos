<?php

namespace Tests\Feature;

use App\Models\AvanceSalaire;
use App\Models\BulletinPaie;
use App\Models\Garde;
use App\Models\HistoriqueSalaire;
use App\Models\PeriodePaie;
use App\Models\ProfilSalarial;
use App\Models\User;
use App\Notifications\NotificationInterne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Salaires : grille (Directeur seul), primes de garde, circuit comptable → directeur → annonce,
 * avances sur salaire, page « Mon salaire », horodatage.
 */
class PaieTest extends TestCase
{
    use RefreshDatabase;

    protected User $directeur;

    protected User $comptable;

    protected User $infirmier;

    protected User $medecin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 12)->setTime(9, 0));
        $this->directeur = User::factory()->superAdmin()->create(['name' => 'Directeur']);
        $this->comptable = User::factory()->comptable()->create(['name' => 'Abra Comptable']);
        $this->infirmier = User::factory()->secretaire()->create(['name' => 'Afi Secrétaire']);
        $this->medecin = User::factory()->medecin()->create(['name' => 'Dr Kossi']);
    }

    protected function fixerSalaire(User $u, int $base, int $primeGarde = 0, array $extra = []): void
    {
        $this->actingAs($this->directeur)->patch(route('admin.salaires.update', $u), $extra + [
            'salaire_base' => $base, 'prime_garde_unitaire' => $primeGarde, 'inclus_paie' => 1, 'statut_emploi' => 'cdi',
            'annees_experience' => 3, 'responsabilite' => 'aucune', 'temps_travail' => 100, 'mode_versement' => 'virement',
        ])->assertSessionHasNoErrors();
    }

    public function test_seul_le_directeur_modifie_la_grille_et_le_comptable_la_voit_en_lecture_seule(): void
    {
        Notification::fake();
        $this->fixerSalaire($this->medecin, 450000, 10000, ['motif' => 'Recrutement']);

        $profil = ProfilSalarial::where('user_id', $this->medecin->id)->firstOrFail();
        $this->assertEquals(450000, (float) $profil->salaire_base);
        $this->assertSame($this->directeur->id, $profil->modifie_par);

        // Historique horodaté
        $h = HistoriqueSalaire::where('user_id', $this->medecin->id)->firstOrFail();
        $this->assertNotNull($h->created_at);
        $this->assertEquals([null, 450000], $h->changements['salaire_base']);
        $this->assertSame('Recrutement', $h->motif);
        Notification::assertSentTo($this->comptable, NotificationInterne::class);

        // Modification : la nouvelle valeur apparaît immédiatement chez le comptable
        $this->fixerSalaire($this->medecin, 480000, 10000);
        $this->actingAs($this->comptable)->get(route('compta.personnel.index'))->assertOk()
            ->assertSee('Dr Kossi')->assertSee('480 000')->assertSee('Lecture seule')
            ->assertDontSee('Enregistrer le dossier salarial');
        $this->assertSame(2, HistoriqueSalaire::where('user_id', $this->medecin->id)->count());

        // Le comptable ne peut pas modifier
        $this->actingAs($this->comptable)->patch(route('admin.salaires.update', $this->medecin), ['salaire_base' => 1])->assertForbidden();
        $this->actingAs($this->comptable)->get(route('admin.salaires.index'))->assertForbidden();

        // L'historique est immuable
        $this->expectException(\LogicException::class);
        $h->delete();
    }

    public function test_l_ia_suggere_un_salaire_explique_selon_les_parametres(): void
    {
        $this->fixerSalaire($this->medecin, 500000, 10000, ['niveau_etude' => 'doctorat']);
        $autre = User::factory()->medecin()->create();

        $params = ['niveau_etude' => 'specialisation', 'diplomes' => "Doctorat en médecine\nDES de pédiatrie\nDU échographie",
            'statut_emploi' => 'cdi', 'annees_experience' => 8, 'date_embauche' => now()->subYears(4)->toDateString(), 'responsabilite' => 'chef_service', 'temps_travail' => 100];
        $r = $this->actingAs($this->directeur)->postJson(route('admin.salaires.suggestion', $autre), $params)->assertOk()->json();

        $this->assertGreaterThan(450000, $r['montant'], 'Spécialiste expérimenté, chef de service : au-dessus de la référence.');
        $this->assertSame(0, $r['montant'] % 5000, 'Montant arrondi.');
        $this->assertLessThanOrEqual($r['max'], $r['montant']);
        $this->assertGreaterThanOrEqual($r['min'], $r['montant']);
        $this->assertSame(1, $r['comparables'], 'Recalage sur le salaire déjà fixé du collègue.');
        $libelles = implode(' ', array_column($r['details'], 'libelle'));
        foreach (['Niveau d\'études', 'Diplômes', 'Expérience', 'Ancienneté', 'Responsabilités'] as $critere) {
            $this->assertStringContainsString($critere, $libelles);
        }

        // Un stagiaire à mi-temps débutant est suggéré beaucoup plus bas
        $bas = $this->actingAs($this->directeur)->postJson(route('admin.salaires.suggestion', $autre), ['statut_emploi' => 'stagiaire', 'annees_experience' => 0, 'responsabilite' => 'aucune', 'temps_travail' => 50])->json();
        $this->assertLessThan($r['montant'] / 2, $bas['montant']);

        $this->actingAs($this->comptable)->postJson(route('admin.salaires.suggestion', $autre), $params)->assertForbidden();
    }

    public function test_circuit_complet_generation_validation_annonce_avec_primes_de_garde(): void
    {
        $this->fixerSalaire($this->infirmier, 150000, 5000);
        $this->fixerSalaire($this->medecin, 450000, 10000, ['mode_versement' => 'especes']);
        $this->fixerSalaire($this->comptable, 220000, 0);

        // Gardes : 3 jours distincts pour la secrétaire (dont 2 gardes le même jour), 2 pour le médecin, 1 le mois précédent
        foreach (['2026-10-01 08:00', '2026-10-01 20:00', '2026-10-05 08:00', '2026-10-09 08:00'] as $d) {
            Garde::create(['user_id' => $this->infirmier->id, 'arrivee_at' => $d, 'depart_at' => \Illuminate\Support\Carbon::parse($d)->addHours(6)]);
        }
        foreach (['2026-10-02 19:00', '2026-10-03 19:00', '2026-09-28 19:00'] as $d) {
            Garde::create(['user_id' => $this->medecin->id, 'arrivee_at' => $d, 'depart_at' => \Illuminate\Support\Carbon::parse($d)->addHours(12)]);
        }

        // 1. Le comptable génère les salaires d'octobre
        $this->actingAs($this->comptable)->post(route('compta.paie.store'), ['mois' => '2026-10'])->assertRedirect();
        $periode = PeriodePaie::firstOrFail();
        $this->assertSame('brouillon', $periode->statut);
        $this->assertCount(3, $periode->bulletins, 'Le directeur (hors paie par défaut) n\'est pas inclus.');

        $bSec = BulletinPaie::where('user_id', $this->infirmier->id)->firstOrFail();
        $this->assertSame(3, $bSec->jours_garde);
        $this->assertEquals(15000, (float) $bSec->prime_garde); // 3 jours × 5 000
        $this->assertEquals(165000, (float) $bSec->net_a_payer);
        $bMed = BulletinPaie::where('user_id', $this->medecin->id)->firstOrFail();
        $this->assertSame(2, $bMed->jours_garde);
        $this->assertEquals(20000, (float) $bMed->prime_garde);

        // Le directeur ne voit pas encore de bouton de validation : rien n'est soumis
        $this->actingAs($this->directeur)->patch(route('admin.paie.update', $periode), ['lignes' => [$bSec->id => ['prime' => 1]]])->assertSessionHasErrors('paie');

        // 2. Soumission au directeur
        Notification::fake();
        $this->actingAs($this->comptable)->post(route('compta.paie.soumettre', $periode))->assertSessionHasNoErrors();
        $this->assertSame('soumise', $periode->fresh()->statut);
        Notification::assertSentTo($this->directeur, NotificationInterne::class);
        // Le comptable ne peut plus recalculer
        $this->actingAs($this->comptable)->post(route('compta.paie.recalculer', $periode))->assertSessionHasErrors('paie');

        // 3. Le directeur ajoute une prime, une retenue et choisit les dates (calendrier)
        $lignes = [
            $bSec->id => ['prime' => 10000, 'prime_motif' => 'Assiduité', 'retenue' => 0, 'date_disponibilite' => '2026-10-12'],
            $bMed->id => ['prime' => 0, 'retenue' => 25000, 'retenue_motif' => 'Absence non justifiée', 'date_disponibilite' => '2026-10-15'],
        ];
        // Validation refusée tant qu'un employé n'a pas de date
        $this->actingAs($this->directeur)->patch(route('admin.paie.update', $periode), ['lignes' => $lignes, 'action' => 'valider'])->assertSessionHasErrors('paie');
        $bCpt = BulletinPaie::where('user_id', $this->comptable->id)->firstOrFail();
        $lignes[$bCpt->id] = ['prime' => 0, 'retenue' => 0, 'date_disponibilite' => '2026-10-12'];
        $this->actingAs($this->directeur)->patch(route('admin.paie.update', $periode), ['lignes' => $lignes, 'action' => 'valider'])->assertSessionHasNoErrors();

        $periode->refresh();
        $this->assertSame('validee', $periode->statut);
        $this->assertEquals(175000, (float) $bSec->fresh()->net_a_payer);    // 150 000 + 15 000 + 10 000
        $this->assertEquals(445000, (float) $bMed->fresh()->net_a_payer);    // 450 000 + 20 000 − 25 000
        Notification::assertSentTo($this->comptable, NotificationInterne::class);

        // 4. Annonce : le 12/10, la secrétaire est annonçable, le médecin (prêt le 15/10) ne l'est pas encore
        $this->actingAs($this->comptable)->get(route('compta.paie.show', $periode))->assertOk()->assertSee('dès le 15/10');
        $this->actingAs($this->comptable)->post(route('compta.paie.annoncer', $periode), ['bulletins' => [$bMed->id]])->assertSessionHas('warning');
        $this->assertSame('valide', $bMed->fresh()->statut);

        $this->actingAs($this->comptable)->post(route('compta.paie.annoncer', $periode), ['bulletins' => [$bSec->id, $bCpt->id]])->assertSessionHasNoErrors();
        $this->assertSame('annonce', $bSec->fresh()->statut);
        $this->assertNotNull($bSec->fresh()->annonce_at);
        Notification::assertSentTo($this->infirmier, NotificationInterne::class, fn ($n) => str_contains($n->message, 'viré') && str_contains($n->message, '175 000'));

        // L'employé voit son salaire sur sa page
        $this->actingAs($this->infirmier)->get(route('salaire.mon'))->assertOk()->assertSee('Votre salaire a été viré')->assertSee('175 000');
        $this->actingAs($this->infirmier)->get(route('paie.bulletins.show', $bSec))->assertOk()->assertSee('cent soixante-quinze mille');
        // … mais pas celui d'un collègue, ni un bulletin non annoncé
        $this->actingAs($this->infirmier)->get(route('paie.bulletins.show', $bMed))->assertForbidden();

        // 5. Le 15/10, le bouton devient cliquable pour le médecin (espèces → « prêt »)
        $this->travelTo(now()->setDate(2026, 10, 15)->setTime(8, 0));
        $this->actingAs($this->comptable)->post(route('compta.paie.annoncer', $periode), ['bulletins' => [$bMed->id]])->assertSessionMissing('warning');
        Notification::assertSentTo($this->medecin, NotificationInterne::class, fn ($n) => str_contains($n->message, 'prêt'));
        $this->assertSame('cloturee', $periode->fresh()->statut, 'Tous annoncés : paie clôturée.');
    }

    public function test_avance_sur_salaire_document_decision_et_retenue_en_fin_de_mois(): void
    {
        $this->fixerSalaire($this->infirmier, 150000, 0);

        // Le comptable prépare la demande : document généré et transmis au directeur
        Notification::fake();
        $this->actingAs($this->comptable)->post(route('compta.avances.store'), [
            'user_id' => $this->infirmier->id, 'montant' => 50000, 'mois_retenue' => '2026-10', 'motif' => 'Frais de scolarité',
        ])->assertRedirect();
        $avance = AvanceSalaire::firstOrFail();
        $this->assertSame('en_attente', $avance->statut);
        $this->assertMatchesRegularExpression('/^AVS-2026-\d{4}$/', $avance->numero);
        Notification::assertSentTo($this->directeur, NotificationInterne::class);

        $this->actingAs($this->comptable)->get(route('paie.avances.document', $avance))->assertOk()
            ->assertSee('DEMANDE D\'AVANCE SUR SALAIRE', false)->assertSee('cinquante mille francs CFA')->assertSee('Frais de scolarité');

        // Plafond : pas plus que le salaire de base ; employé sans salaire fixé refusé
        $this->actingAs($this->comptable)->post(route('compta.avances.store'), ['user_id' => $this->infirmier->id, 'montant' => 200000, 'mois_retenue' => '2026-10'])->assertSessionHasErrors('montant');
        $this->actingAs($this->comptable)->post(route('compta.avances.store'), ['user_id' => $this->medecin->id, 'montant' => 1000, 'mois_retenue' => '2026-10'])->assertSessionHasErrors('montant');

        // Le comptable ne décide pas
        $this->actingAs($this->comptable)->post(route('admin.avances.decider', $avance), ['decision' => 'accorder'])->assertForbidden();

        // Le directeur accorde
        $this->actingAs($this->directeur)->get(route('admin.avances.index'))->assertOk()->assertSee($avance->numero);
        $this->actingAs($this->directeur)->post(route('admin.avances.decider', $avance), ['decision' => 'accorder'])->assertSessionHasNoErrors();
        $this->assertSame('approuvee', $avance->fresh()->statut);
        Notification::assertSentTo($this->comptable, NotificationInterne::class);
        Notification::assertSentTo($this->infirmier, NotificationInterne::class);

        // Le comptable la verse
        $this->actingAs($this->comptable)->post(route('compta.avances.verser', $avance), ['mode_versement' => 'especes'])->assertSessionHasNoErrors();
        $this->assertNotNull($avance->fresh()->versee_at);

        // Fin du mois : la paie d'octobre défalque l'avance
        $this->actingAs($this->comptable)->post(route('compta.paie.store'), ['mois' => '2026-10']);
        $b = BulletinPaie::where('user_id', $this->infirmier->id)->firstOrFail();
        $this->assertEquals(50000, (float) $b->avances);
        $this->assertEquals(100000, (float) $b->net_a_payer);
        $this->assertSame($b->id, $avance->fresh()->bulletin_paie_id);

        // Validation : l'avance passe à « défalquée » ; elle n'est pas reprise en novembre
        $periode = PeriodePaie::firstOrFail();
        $this->actingAs($this->comptable)->post(route('compta.paie.soumettre', $periode));
        $this->actingAs($this->directeur)->patch(route('admin.paie.update', $periode), ['lignes' => [$b->id => ['prime' => 0, 'retenue' => 0, 'date_disponibilite' => '2026-10-31']], 'action' => 'valider'])->assertSessionHasNoErrors();
        $this->assertSame('deduite', $avance->fresh()->statut);

        $this->actingAs($this->comptable)->post(route('compta.paie.store'), ['mois' => '2026-11']);
        $this->assertEquals(0, (float) BulletinPaie::where('user_id', $this->infirmier->id)->whereHas('periode', fn ($q) => $q->whereDate('mois', '2026-11-01'))->value('avances'));

        // Refus : commentaire obligatoire
        $refus = AvanceSalaire::create(['numero' => 'AVS-2026-9999', 'user_id' => $this->infirmier->id, 'montant' => 10000, 'mois_retenue' => '2026-11-01', 'statut' => 'en_attente', 'salaire_reference' => 150000]);
        $this->actingAs($this->directeur)->post(route('admin.avances.decider', $refus), ['decision' => 'refuser'])->assertSessionHasErrors('commentaire');
        $this->actingAs($this->directeur)->post(route('admin.avances.decider', $refus), ['decision' => 'refuser', 'commentaire' => 'Avance en cours'])->assertSessionHasNoErrors();
        $this->assertSame('refusee', $refus->fresh()->statut);
    }

    public function test_une_avance_accordee_apres_validation_est_reportee_au_mois_suivant(): void
    {
        $this->fixerSalaire($this->infirmier, 150000, 0);
        $this->actingAs($this->comptable)->post(route('compta.paie.store'), ['mois' => '2026-10']);
        $periode = PeriodePaie::firstOrFail();
        $b = $periode->bulletins()->firstOrFail();
        $this->actingAs($this->comptable)->post(route('compta.paie.soumettre', $periode));
        $this->actingAs($this->directeur)->patch(route('admin.paie.update', $periode), ['lignes' => [$b->id => ['date_disponibilite' => '2026-10-31']], 'action' => 'valider']);

        // Demandée pour octobre alors que la paie d'octobre est validée : retenue proposée sur novembre
        $this->actingAs($this->comptable)->post(route('compta.avances.store'), ['user_id' => $this->infirmier->id, 'montant' => 20000, 'mois_retenue' => '2026-10']);
        $avance = AvanceSalaire::firstOrFail();
        $this->assertSame('2026-11-01', $avance->mois_retenue->toDateString());
    }

    public function test_les_pages_paie_s_affichent(): void
    {
        $this->fixerSalaire($this->infirmier, 150000, 5000);
        $this->actingAs($this->comptable)->post(route('compta.paie.store'), ['mois' => '2026-10']);
        $periode = PeriodePaie::firstOrFail();

        $this->actingAs($this->directeur)->get(route('admin.salaires.index'))->assertOk()->assertSee('Assistant IA');
        $this->actingAs($this->directeur)->get(route('admin.paie.index'))->assertOk()->assertSee('Octobre 2026');
        $this->actingAs($this->directeur)->get(route('admin.paie.show', $periode))->assertOk();
        $this->actingAs($this->directeur)->get(route('admin.avances.index'))->assertOk();
        $this->actingAs($this->comptable)->get(route('compta.paie.index'))->assertOk()->assertSee('Octobre 2026');
        $this->actingAs($this->comptable)->get(route('compta.paie.show', $periode))->assertOk()->assertSee('Afi Secrétaire');
        $this->actingAs($this->comptable)->get(route('compta.avances.index'))->assertOk();
        $this->actingAs($this->medecin)->get(route('salaire.mon'))->assertOk()->assertSee('Mon salaire');
        $this->actingAs(User::factory()->patient()->create())->get(route('salaire.mon'))->assertForbidden();
    }
}
