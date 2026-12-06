<?php

namespace Tests\Feature;

use App\Models\BulletinPaie;
use App\Models\Garde;
use App\Models\Parametre;
use App\Models\PeriodePaie;
use App\Models\SessionCaisse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Alerte rouge quand une caisse est fermée avec moins d'espèces que le fond initial, et gardes payées selon le
 * minimum d'heures fixé par le Directeur.
 */
class CaisseAlerteEtGardesTest extends TestCase
{
    use RefreshDatabase;

    public function test_caisse_fermee_sous_le_fond_initial_alerte_comptabilite_et_direction(): void
    {
        $directeur = User::factory()->superAdmin()->create();
        $comptable = User::factory()->comptable()->create();
        $caissier = User::factory()->caissier()->create(['name' => 'Komla Tetteh']);

        // Fermeture normale : pas d'alerte
        $this->actingAs($caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 10000]);
        $this->actingAs($caissier)->post(route('caisse.session.fermer'), ['montant_compte' => 10000])->assertSessionHasNoErrors();
        $this->assertSame(0, $comptable->notifications()->count());

        // Fermeture avec 7 000 comptés pour un fond de 10 000
        $this->actingAs($caissier)->post(route('caisse.session.ouvrir'), ['fond_initial' => 10000]);
        $this->actingAs($caissier)->post(route('caisse.session.fermer'), ['montant_compte' => 7000, 'notes' => 'Billet manquant'])->assertSessionHasNoErrors();
        $session = SessionCaisse::latest('id')->firstOrFail();
        $this->assertTrue($session->sousFondInitial());

        foreach ([$comptable, $directeur] as $u) {
            $n = $u->notifications()->firstOrFail();
            $this->assertSame('danger', $n->data['niveau']);
            $this->assertSame('Caisse fermée sous le fond initial', $n->data['titre']);
            $this->assertStringContainsString('3 000', $n->data['message']);
        }
        $this->assertSame(0, $caissier->notifications()->count());

        // Bandeau rouge sur les tableaux de bord de la comptabilité et de la direction
        $this->actingAs($comptable)->get(route('compta.dashboard'))->assertOk()->assertSee('Caisse sous le fond initial')->assertSee('Komla Tetteh');
        $this->actingAs($directeur)->get(route('admin.dashboard'))->assertOk()->assertSee('Caisse sous le fond initial');
        $this->actingAs($comptable)->get(route('compta.sessions.index'))->assertOk()->assertSee('Sous le fond initial');

        // Marquée comme traitée : le bandeau disparaît
        $this->actingAs($directeur)->post(route('compta.sessions.alerte', $session))->assertSessionHasNoErrors();
        $this->assertNotNull($session->fresh()->alerte_vue_at);
        $this->actingAs($comptable)->get(route('compta.dashboard'))->assertDontSee('Caisse sous le fond initial');
        $this->actingAs($caissier)->post(route('compta.sessions.alerte', $session))->assertForbidden();
    }

    public function test_gardes_payees_selon_le_minimum_d_heures_et_ajustables_par_le_directeur(): void
    {
        $this->travelTo(Carbon::parse('2026-10-28 09:00'));
        $directeur = User::factory()->superAdmin()->create();
        $comptable = User::factory()->comptable()->create();
        $infirmier = User::factory()->secretaire()->create(['name' => 'Afi Mensah']);
        $this->actingAs($directeur)->patch(route('admin.salaires.update', $infirmier), [
            'salaire_base' => 150000, 'prime_garde_unitaire' => 5000, 'inclus_paie' => 1, 'statut_emploi' => 'cdi',
            'annees_experience' => 3, 'responsabilite' => 'aucune', 'temps_travail' => 100, 'mode_versement' => 'virement',
        ])->assertSessionHasNoErrors();

        // Le Directeur fixe le minimum à 8 h
        $this->actingAs($directeur)->patch(route('admin.reglages.parametres'), ['parametres' => ['garde_heures_minimum' => 8]])->assertSessionHasNoErrors();
        $this->assertSame('8', Parametre::where('cle', 'garde_heures_minimum')->value('valeur'));

        // 1er : 12 h ; 5 : 6 h (insuffisant) ; 9 : 5 h + 4 h le même jour (= 9 h) ; 12 : garde en cours (non comptée)
        $g = fn ($debut, $h) => Garde::create(['user_id' => $infirmier->id, 'arrivee_at' => $debut, 'depart_at' => $h ? Carbon::parse($debut)->addHours($h) : null]);
        $g('2026-10-01 07:00', 12);
        $g('2026-10-05 08:00', 6);
        $g('2026-10-09 07:00', 5);
        $g('2026-10-09 14:00', 4);
        $g('2026-10-12 08:00', null);
        $this->assertSame(2, $infirmier->joursDeGarde(now()));

        $this->actingAs($comptable)->post(route('compta.paie.store'), ['mois' => '2026-10'])->assertRedirect();
        $periode = PeriodePaie::firstOrFail();
        $b = BulletinPaie::where('user_id', $infirmier->id)->firstOrFail();
        $this->assertSame(3, $b->gardes_pointees);
        $this->assertSame(2, $b->gardes_validees);
        $this->assertSame(2, $b->jours_garde);
        $this->assertEquals(27.0, (float) $b->heures_garde);
        $this->assertEquals(10000, (float) $b->prime_garde);

        $this->actingAs($comptable)->post(route('compta.paie.soumettre', $periode))->assertSessionHasNoErrors();
        $this->actingAs($directeur)->get(route('admin.paie.show', $periode))->assertOk()
            ->assertSee('au moins <strong>8 h</strong>', false)->assertSee('Pointées : <strong>3</strong>', false)->assertSee('Détail des gardes');

        // Le Directeur accorde aussi la journée du 5 (3 gardes) ; plafonné aux journées pointées
        $this->actingAs($directeur)->patch(route('admin.paie.update', $periode), ['lignes' => [$b->id => ['gardes' => 3, 'prime' => 0, 'retenue' => 0]]])->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame(3, $b->jours_garde);
        $this->assertTrue($b->gardes_ajustees);
        $this->assertEquals(15000, (float) $b->prime_garde);
        $this->assertEquals(165000, (float) $b->net_a_payer);

        $this->actingAs($directeur)->patch(route('admin.paie.update', $periode), ['lignes' => [$b->id => ['gardes' => 10]]]);
        $this->assertSame(3, $b->fresh()->jours_garde, 'Pas plus de gardes que de journées pointées');

        // Un recalcul ne remplace pas le choix du Directeur
        app(\App\Services\PaieService::class)->calculer($periode->fresh());
        $this->assertSame(3, $b->fresh()->jours_garde);
    }
}
