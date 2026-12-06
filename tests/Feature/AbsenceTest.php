<?php

namespace Tests\Feature;

use App\Models\Bloc;
use App\Models\DemandeAbsence;
use App\Models\JournalActivite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Congés et permissions : l'employé envoie sa demande directement au Directeur, qui l'accorde ou la refuse ;
 * une permission urgente arrive en alerte rouge (notification « danger »).
 */
class AbsenceTest extends TestCase
{
    use RefreshDatabase;

    protected User $directeur;

    protected User $infirmier;

    protected Bloc $bloc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directeur = User::factory()->superAdmin()->create();
        $this->bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $this->infirmier = User::factory()->medecin()->create(['name' => 'Kodjo Mensah', 'bloc_id' => $this->bloc->id]);
    }

    protected function demande(array $d = [], ?User $par = null)
    {
        return $this->actingAs($par ?? $this->infirmier)->post(route('absences.store'), $d + [
            'type' => 'conge', 'nature' => 'annuel', 'date_debut' => today()->addDays(10)->toDateString(),
            'date_fin' => today()->addDays(14)->toDateString(), 'motif' => 'Congé annuel en famille', 'interim' => 'Dr Ama Lawson',
        ]);
    }

    public function test_un_conge_part_au_directeur_et_il_l_accorde(): void
    {
        $this->actingAs($this->infirmier)->get(route('absences.index'))->assertOk()->assertSee('Kodjo Mensah')->assertSee('Le Directeur');

        $this->demande()->assertSessionHasNoErrors();
        $d = DemandeAbsence::firstOrFail();
        $this->assertSame('en_attente', $d->statut);
        $this->assertFalse($d->urgente);
        $this->assertEquals(5, (float) $d->nb_jours);
        $this->assertMatchesRegularExpression('/^ABS-\d{4}-0001$/', $d->numero);

        $notif = $this->directeur->notifications()->firstOrFail();
        $this->assertSame('info', $notif->data['niveau']);
        $this->assertStringContainsString('Kodjo Mensah', $notif->data['message']);

        // Document : l'employé et le Directeur, pas un collègue
        $this->actingAs($this->infirmier)->get(route('absences.document', $d))->assertOk()->assertSee('DEMANDE DE CONGÉ');
        $this->actingAs(User::factory()->secretaire()->create())->get(route('absences.document', $d))->assertForbidden();

        // Décision
        $this->actingAs($this->directeur)->get(route('admin.absences.index'))->assertOk()->assertSee('Kodjo Mensah')->assertSee('Congé annuel en famille');
        $this->actingAs($this->directeur)->post(route('admin.absences.decider', $d), ['decision' => 'refuser'])->assertSessionHasErrors('commentaire');
        $this->actingAs($this->directeur)->post(route('admin.absences.decider', $d), ['decision' => 'accorder', 'commentaire' => 'Bon congé'])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame('approuvee', $d->statut);
        $this->assertSame($this->directeur->id, $d->decision_par);
        $this->assertSame('success', $this->infirmier->notifications()->firstOrFail()->data['niveau']);
        $this->assertSame(1, JournalActivite::where('action', 'absence.decision')->count());

        // Une demande accordée ne se redécide pas et ne s'annule plus
        $this->actingAs($this->directeur)->post(route('admin.absences.decider', $d), ['decision' => 'refuser', 'commentaire' => 'x'])->assertSessionHasErrors('decision');
        $this->actingAs($this->infirmier)->post(route('absences.annuler', $d))->assertSessionHasErrors('demande');
    }

    public function test_une_permission_qui_commence_demain_est_urgente_et_arrive_en_rouge(): void
    {
        $this->demande(['type' => 'permission', 'nature' => 'sante', 'date_debut' => today()->addDay()->toDateString(),
            'date_fin' => today()->addDay()->toDateString(), 'heure_debut' => '09:00', 'heure_fin' => '11:30', 'motif' => 'Rendez-vous chez le spécialiste'])
            ->assertSessionHasNoErrors();
        $d = DemandeAbsence::firstOrFail();
        $this->assertTrue($d->urgente);
        $this->assertEquals(0.5, (float) $d->nb_jours);
        $this->assertSame('2 h 30', $d->dureeLibelle());

        $notif = $this->directeur->notifications()->firstOrFail();
        $this->assertSame('danger', $notif->data['niveau']);
        $this->assertStringContainsString('URGENT', $notif->data['titre']);

        $this->actingAs($this->directeur)->get(route('admin.dashboard'))->assertOk()->assertSee('Permission urgente')->assertSee('Décider maintenant');
        $this->actingAs($this->directeur)->get(route('admin.absences.index'))->assertOk()->assertSee('commence demain');

        // Une permission plus lointaine, signalée urgente par l'employé, l'est aussi ; un congé ne l'est jamais
        $this->assertTrue(\App\Services\AbsenceService::estUrgente('permission', today()->addDays(5), true));
        $this->assertFalse(\App\Services\AbsenceService::estUrgente('permission', today()->addDays(5), false));
        $this->assertFalse(\App\Services\AbsenceService::estUrgente('conge', today(), true));
    }

    public function test_controles_chevauchement_annulation_et_acces(): void
    {
        $this->demande()->assertSessionHasNoErrors();
        // Même période : refusé
        $this->demande(['date_debut' => today()->addDays(12)->toDateString(), 'date_fin' => today()->addDays(20)->toDateString()])->assertSessionHasErrors('date_debut');
        // Date passée, permission trop longue
        $this->demande(['date_debut' => today()->subDay()->toDateString()])->assertSessionHasErrors('date_debut');
        $this->demande(['type' => 'permission', 'nature' => 'personnelle', 'date_debut' => today()->addDays(30)->toDateString(), 'date_fin' => today()->addDays(45)->toDateString()])
            ->assertSessionHasErrors('date_debut');

        // Annulation par l'employé seulement
        $d = DemandeAbsence::firstOrFail();
        $this->actingAs(User::factory()->caissier()->create())->post(route('absences.annuler', $d))->assertSessionHasErrors('demande');
        $this->actingAs($this->infirmier)->post(route('absences.annuler', $d))->assertSessionHasNoErrors();
        $this->assertSame('annulee', $d->fresh()->statut);

        // Accès : patient refusé ; page du Directeur réservée ; le Directeur est renvoyé vers sa page
        $this->actingAs(User::factory()->patient()->create())->get(route('absences.index'))->assertForbidden();
        $this->actingAs($this->infirmier)->get(route('admin.absences.index'))->assertForbidden();
        $this->actingAs($this->directeur)->get(route('absences.index'))->assertRedirect(route('admin.absences.index'));
    }

    public function test_le_directeur_voit_les_collegues_deja_absents(): void
    {
        $collegue = User::factory()->medecin()->create(['name' => 'Ama Lawson', 'bloc_id' => $this->bloc->id]);
        $this->demande([], $collegue);
        $this->actingAs($this->directeur)->post(route('admin.absences.decider', DemandeAbsence::firstOrFail()), ['decision' => 'accorder']);

        $this->demande(['date_debut' => today()->addDays(12)->toDateString(), 'date_fin' => today()->addDays(16)->toDateString()]);
        $this->actingAs($this->directeur)->get(route('admin.absences.index'))->assertOk()
            ->assertSee('Déjà absents sur cette période')->assertSee('Ama Lawson');
    }
}
