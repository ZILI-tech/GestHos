<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\AvanceSalaire;
use App\Models\Bloc;
use App\Models\DemandeAbsence;
use App\Models\Dossier;
use App\Models\JournalActivite;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Signatures électroniques sur les documents : chaque signataire signe à son emplacement, une seule fois,
 * avec une image PNG valide ; la signature est journalisée et affichée sur le document.
 */
class SignatureTest extends TestCase
{
    use RefreshDatabase;

    protected const IMAGE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAKAAAAA8CAYAAADha7EVAAAB9UlEQVR4nO3czXHCMBCG4ZAKONID/ZeSHjimA+fkCQEH9Lf6dlfvc8klM1irFwvPMJy2bfsAVD7VF4C1ESCkCBBSBAgpAoQUAUKKACFFgJAiQEgRIKQIEFIECCkChFSKAM+X63b/F3GcIn8d67/gvm9fp9nXgjZhAyy52xGif+ECrD1midC3UAGWHLlH/0OEfoUIsPazHp8N9c6X61Yyb9cBvjpu3y2OCDXu5x46wFEBcSTb69krdwFa3Lm4G9oYMVdXAVqGQoRjjJ6jiwBnxsGR3MZqj6QB9jxkWLwuIT6zfsPKAlRHoH59z2bOZnqA3jaeI/mXYm+mBugtvp3X65pBvfYpAaoXWSLCNY7kZb2mAaoeMnpkP5K9rc8sQC/vsBaRr/2I5/UMD9DzYmtkWEeENQwNMMKCa3k7st6JtgdDAoy26FoR1hfhGo90BRjxIaOV1w2Odod+1Byg1w2x5mHDM82+OsBMi2+lmkHG2VcFmHEArWbNIvvMiwLMPoQeVkfyKjMvvgM+DiTbIHqMjMXDZ8yZqo/gzMPo0RPhKne7Iy6+EZ1JzR1s5fB2BGjgVVhE9xcBGin9CZFVw9sRoLHVHipqEeAEe4SE94wAIZXiF1IRFwFCigAhRYCQIkBIESCkCBBSBAgpAoQUAUKKACFFgJD6AexorKSyi3B1AAAAAElFTkSuQmCC';

    protected User $directeur;

    protected User $comptable;

    protected User $employe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directeur = User::factory()->superAdmin()->create(['name' => 'Le Directeur']);
        $this->comptable = User::factory()->comptable()->create(['name' => 'Abra Comptable']);
        $this->employe = User::factory()->secretaire()->create(['name' => 'Afi Mensah']);
    }

    protected function avance(): AvanceSalaire
    {
        return AvanceSalaire::create(['numero' => 'AVS-2026-0001', 'user_id' => $this->employe->id, 'montant' => 50000, 'motif' => 'Scolarité',
            'mois_retenue' => now()->startOfMonth(), 'salaire_reference' => 135000, 'statut' => 'en_attente', 'demandee_par' => $this->comptable->id]);
    }

    protected function signer(User $u, string $type, int $id, string $role, array $extra = [])
    {
        return $this->actingAs($u)->from('/')->post(route('signatures.store', [$type, $id, $role]), $extra + ['image' => self::IMAGE]);
    }

    public function test_demande_d_avance_signee_par_l_employe_le_comptable_puis_le_directeur(): void
    {
        $a = $this->avance();
        $this->actingAs($this->employe)->get(route('paie.avances.document', $a))->assertOk()->assertSee('Zone de signature', false);

        $this->signer($this->employe, 'avance', $a->id, 'employe', ['memoriser' => 1])->assertSessionHasNoErrors();
        $this->signer($this->employe, 'avance', $a->id, 'employe')->assertSessionHasErrors('signature_employe'); // une seule fois
        $this->signer($this->employe, 'avance', $a->id, 'comptable')->assertSessionHasErrors('signature_comptable'); // pas à la place d'un autre
        $this->signer($this->comptable, 'avance', $a->id, 'comptable', ['image' => 'data:image/png;base64,AAAA'])->assertSessionHasErrors('signature_comptable');
        $this->signer($this->comptable, 'avance', $a->id, 'comptable')->assertSessionHasNoErrors();
        $this->signer($this->directeur, 'avance', $a->id, 'directeur')->assertSessionHasErrors('signature_directeur'); // avant la décision

        $a->update(['statut' => 'approuvee', 'decision_par' => $this->directeur->id, 'decision_at' => now()]);
        $this->signer($this->directeur, 'avance', $a->id, 'directeur')->assertSessionHasNoErrors();

        $this->assertSame(3, Signature::count());
        $sig = $a->signature('employe');
        $this->assertSame('Afi Mensah', $sig->signataire_nom);
        $this->assertSame(64, strlen($sig->empreinte));
        $this->assertNotNull($this->employe->fresh()->signature_image, 'Signature mémorisée');
        $this->assertSame(3, JournalActivite::where('action', 'signature.ajoutee')->count());

        $this->actingAs($this->comptable)->get(route('paie.avances.document', $a))->assertOk()
            ->assertSee('Signé électroniquement le', false)->assertSee($sig->code())->assertDontSee('Zone de signature', false);
    }

    public function test_signature_memorisee_et_demande_de_conge(): void
    {
        $this->employe->forceFill(['signature_image' => self::IMAGE])->save();
        $d = DemandeAbsence::create(['numero' => 'ABS-2026-0001', 'user_id' => $this->employe->id, 'type' => 'conge', 'nature' => 'annuel',
            'date_debut' => today()->addDays(5), 'date_fin' => today()->addDays(9), 'nb_jours' => 5, 'motif' => 'Repos', 'statut' => 'en_attente']);
        $this->actingAs($this->employe)->get(route('absences.document', $d))->assertOk()->assertSee('Utiliser ma signature mémorisée');
        $this->actingAs($this->employe)->post(route('signatures.store', ['absence', $d->id, 'employe']), ['enregistree' => 1])->assertSessionHasNoErrors();
        $this->assertSame(self::IMAGE, $d->signature('employe')->image);

        // Profil : la signature mémorisée se supprime
        $this->actingAs($this->employe)->get(route('profile.edit'))->assertOk()->assertSee('Ma signature mémorisée');
        $this->actingAs($this->employe)->delete(route('signatures.oublier'))->assertSessionHasNoErrors();
        $this->assertNull($this->employe->fresh()->signature_image);
    }

    public function test_dossier_de_sortie_signe_par_le_medecin_et_le_patient_au_secretariat(): void
    {
        $bloc = Bloc::create(['nom' => 'Médecine', 'code' => 'MED', 'type' => 'medecine_generale', 'capacite' => 10]);
        $medecin = User::factory()->medecin()->create(['name' => 'Ama Lawson', 'bloc_id' => $bloc->id]);
        $patient = User::factory()->patient()->create(['name' => 'Jean Dupont']);
        $d = Dossier::create(['patient_id' => $patient->id, 'code_acces' => 'PAT-SIGN01', 'pin' => '5555', 'statut' => StatutDossier::EnCours,
            'bloc_id' => $bloc->id, 'medecin_id' => $medecin->id, 'taken_at' => now()->subHour()]);

        $this->signer($medecin, 'dossier', $d->id, 'medecin')->assertSessionHasErrors('signature_medecin'); // soins en cours
        $d->update(['statut' => StatutDossier::GueriLibere, 'compte_rendu' => 'Guérison', 'statut_medical_at' => now()]);

        $this->actingAs($medecin)->get(route('medecin.dossiers.show', $d))->assertOk()->assertSee(route('medecin.dossiers.imprimer', $d));
        $this->actingAs($medecin)->get(route('medecin.dossiers.imprimer', $d))->assertOk()->assertSee('Le médecin traitant');
        $this->actingAs(User::factory()->medecin()->create())->get(route('medecin.dossiers.imprimer', $d))->assertForbidden();
        $this->signer($medecin, 'dossier', $d->id, 'medecin')->assertSessionHasNoErrors();
        $this->assertSame('Dr Ama Lawson', $d->signature('medecin')->signataire_nom);

        // Secrétariat : il faut d'abord ouvrir le dossier avec le PIN, puis le patient signe à l'écran
        $sec = User::factory()->secretaire()->create(['name' => 'Afi Accueil']);
        $this->signer($sec, 'dossier', $d->id, 'patient', ['nom' => 'Jean Dupont'])->assertSessionHasErrors('signature_patient');
        $this->actingAs($sec)->post(route('secretariat.dossiers.deverrouiller', $d), ['code' => '5555']);
        $this->signer($sec, 'dossier', $d->id, 'patient', ['nom' => 'Jean Dupont'])->assertSessionHasNoErrors();
        $sig = $d->signature('patient');
        $this->assertSame('Jean Dupont', $sig->signataire_nom);
        $this->assertSame($sec->id, $sig->user_id);
        $this->actingAs($sec)->get(route('secretariat.dossiers.imprimer', $d))->assertOk()->assertSee('recueilli par Afi Accueil');
    }

    public function test_type_ou_signataire_inconnu(): void
    {
        $a = $this->avance();
        $this->actingAs($this->employe)->post(route('signatures.store', ['facture', $a->id, 'employe']), ['image' => self::IMAGE])->assertNotFound();
        $this->signer($this->employe, 'avance', $a->id, 'pape')->assertSessionHasErrors('signature_pape');
        $this->actingAs(User::factory()->patient()->create())->post(route('signatures.store', ['avance', $a->id, 'employe']), ['image' => self::IMAGE])->assertForbidden();
    }
}
