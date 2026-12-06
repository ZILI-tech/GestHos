<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatutDossier;
use App\Models\Dossier;
use App\Models\RendezVous;
use App\Models\User;
use App\Notifications\EvenementDossier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Cycle des rendez-vous de suivi :
 * - planifier : le médecin fixe le RDV (statut « guéri mais en suivi ») ;
 * - honorer : le patient est venu, le médecin ouvre la consultation du RDV dans le même dossier (facturée à la caisse) ;
 * - absence : à la fin de la journée du RDV, le médecin est notifié ;
 * - reprogrammer : 2 fois au plus ; le secrétariat est notifié avec les coordonnées du patient pour l'appeler ou le
 *   prévenir via l'appli ;
 * - 3e absence : le suivi s'arrête et le médecin peut clore le dossier (patient perdu de vue).
 */
class RendezVousService
{
    /** Heure à partir de laquelle un RDV non honoré de la journée est considéré comme manqué. */
    public const HEURE_FIN_JOURNEE = 18;

    public function __construct(protected JournalService $journal) {}

    /** RDV en cours du dossier (le plus récent non remplacé). */
    public function courant(Dossier $dossier): ?RendezVous
    {
        return $dossier->rendezVous()->reorder()->whereIn('statut', ['prevu', 'manque'])->orderByDesc('date_prevue')->orderByDesc('id')->first();
    }

    /** Fixe (ou change) le rendez-vous de suivi. Un RDV prévu à une autre date est remplacé. */
    public function planifier(Dossier $dossier, Carbon|string $date): ?RendezVous
    {
        $dossier->update(['prochain_rdv' => Carbon::parse($date)]);

        return $this->courant($dossier->fresh());
    }

    /**
     * Aligne l'historique des RDV sur dossiers.prochain_rdv (appelé à chaque changement de la date) : un nouveau RDV
     * prévu est créé à cette date, l'éventuel RDV prévu à une autre date est remplacé ; date vidée = RDV prévu retiré.
     */
    public function synchroniser(Dossier $dossier): void
    {
        $date = $dossier->prochain_rdv;
        $prevus = RendezVous::where('dossier_id', $dossier->id)->where('statut', 'prevu')->get();
        if ($date && $prevus->contains(fn (RendezVous $r) => $r->date_prevue->equalTo($date))) {
            return;
        }
        RendezVous::whereIn('id', $prevus->pluck('id'))->update(['statut' => 'annule', 'updated_at' => now()]);
        if ($date) {
            RendezVous::create([
                'dossier_id' => $dossier->id, 'medecin_id' => $dossier->medecin_id, 'date_prevue' => $date, 'statut' => 'prevu',
                'reprogrammation' => 0, 'cree_par' => auth()->id(),
            ]);
        }
    }

    /** Le patient est venu : consultation du rendez-vous dans le même dossier. */
    public function honorer(RendezVous $rdv, User $medecin): RendezVous
    {
        if (! $rdv->peutEtreHonore()) {
            throw new RuntimeException($rdv->statut === 'honore'
                ? 'Ce rendez-vous a déjà été honoré.'
                : 'Ce rendez-vous ne peut pas être ouvert (prévu le '.$rdv->date_prevue->format('d/m/Y à H:i').').');
        }

        return DB::transaction(function () use ($rdv, $medecin) {
            $rdv->update(['statut' => 'honore', 'honore_at' => now(), 'honore_par' => $medecin->id]);
            $dossier = $rdv->dossier;
            // Consultation en cours : le médecin requalifiera le statut à la fin (nouveau RDV, guéri, etc.)
            $dossier->update(['statut' => StatutDossier::EnCours, 'statut_medical_at' => now(), 'medecin_id' => $dossier->medecin_id ?? $medecin->id]);
            $this->journal->log('rdv.honore', sprintf('%s du %s honoré : consultation de suivi par le Dr %s', $rdv->rangLibelle(), $rdv->date_prevue->format('d/m/Y à H:i'), $medecin->name), $dossier);
            app(FacturationService::class)->signalerCaisse($dossier, 'Consultation de suivi à facturer',
                $dossier->patient->name.' ('.$dossier->code_acces.') — rendez-vous du '.$rdv->date_prevue->format('d/m/Y').' : '.FacturationService::montant((float) config('gesthos.tarif_consultation_suivi')));

            return $rdv;
        });
    }

    /**
     * Fin de journée : les RDV prévus non honorés deviennent « patient absent » et le médecin est notifié.
     *
     * @return int nombre d'absences constatées
     */
    public function constaterAbsences(?Carbon $maintenant = null): int
    {
        $maintenant ??= now();
        $n = 0;
        $candidats = RendezVous::with('dossier.patient', 'dossier.medecin')->where('statut', 'prevu')
            ->where('date_prevue', '<', $maintenant)->get();
        foreach ($candidats as $rdv) {
            $limite = max($rdv->date_prevue->copy()->setTime(self::HEURE_FIN_JOURNEE, 0)->timestamp, $rdv->date_prevue->copy()->addHour()->timestamp);
            if ($maintenant->timestamp < $limite) {
                continue;
            }
            $rdv->update(['statut' => 'manque', 'manque_at' => $maintenant]);
            $d = $rdv->dossier;
            $patient = $d->patient;
            $arrete = $rdv->suiviArrete();
            $message = $patient->name.' ('.$d->code_acces.') n\'est pas venu au '.mb_strtolower($rdv->rangLibelle()).' du '.$rdv->date_prevue->format('d/m/Y à H:i').'. '
                .($arrete
                    ? '3e absence : le suivi s\'arrête, vous pouvez clore le dossier.'
                    : 'Reprogrammez un rendez-vous ('.($rdv->reprogrammation + 1).'/'.RendezVous::REPROGRAMMATIONS_MAX.') : le secrétariat préviendra le patient.');
            $medecin = $d->medecin ?? $rdv->medecin;
            $medecin?->notify(EvenementDossier::pour($d, $arrete ? 'Patient absent — suivi arrêté' : 'Patient absent au rendez-vous', $message, route('medecin.dossiers.show', $d), $arrete ? 'danger' : 'warning'));
            $this->journal->log('rdv.manque', 'Patient absent au '.mb_strtolower($rdv->rangLibelle()).' du '.$rdv->date_prevue->format('d/m/Y à H:i').($arrete ? ' — 3e absence, suivi arrêté' : ''), $d);
            $n++;
        }

        return $n;
    }

    /** Nouveau RDV après une absence (2 fois au plus) ; le secrétariat est chargé de prévenir le patient. */
    public function reprogrammer(RendezVous $rdv, Carbon|string $date, User $medecin): RendezVous
    {
        if ($rdv->suiviArrete()) {
            throw new RuntimeException('Le patient a manqué 3 rendez-vous : le suivi s\'arrête, vous pouvez clore le dossier.');
        }
        if (! $rdv->peutEtreReprogramme()) {
            throw new RuntimeException('Seul un rendez-vous manqué peut être reprogrammé.');
        }
        $date = Carbon::parse($date);
        if ($date->lte(now())) {
            throw new RuntimeException('Le nouveau rendez-vous doit être dans le futur.');
        }

        return DB::transaction(function () use ($rdv, $date, $medecin) {
            $rdv->update(['statut' => 'reprogramme']);
            $d = $rdv->dossier;
            $nouveau = $d->rendezVous()->create([
                'medecin_id' => $d->medecin_id ?? $medecin->id, 'date_prevue' => $date, 'statut' => 'prevu',
                'reprogrammation' => $rdv->reprogrammation + 1, 'precedent_id' => $rdv->id, 'cree_par' => $medecin->id,
            ]);
            $d->update(['prochain_rdv' => $date]);
            $p = $d->patient;
            $this->journal->log('rdv.reprogramme', sprintf('Rendez-vous reprogrammé au %s par le Dr %s (%d/%d)', $date->format('d/m/Y à H:i'), $medecin->name, $nouveau->reprogrammation, RendezVous::REPROGRAMMATIONS_MAX), $d);
            Notification::send(User::role(Role::Secretaire)->actifs()->get(), EvenementDossier::pour($d, 'Nouveau rendez-vous à communiquer',
                sprintf('%s (%s) — nouveau RDV le %s avec le Dr %s. Tél. %s%s. À prévenir par téléphone ou via l\'appli.',
                    $p->name, $d->code_acces, $date->translatedFormat('l d/m/Y à H:i'), $medecin->name, $p->telephone ?: 'non renseigné', $p->email ? ' · '.$p->email : ''),
                route('secretariat.rendez-vous.index').'#rdv-'.$nouveau->id, 'warning'));

            return $nouveau;
        });
    }

    /** Le secrétariat a prévenu le patient (appel téléphonique ou notification dans l'appli). */
    public function communiquer(RendezVous $rdv, string $mode, User $par): RendezVous
    {
        if (! in_array($mode, ['telephone', 'appli'], true)) {
            throw new RuntimeException('Mode inconnu.');
        }
        if ($rdv->statut !== 'prevu') {
            throw new RuntimeException('Ce rendez-vous n\'est plus prévu.');
        }
        $d = $rdv->dossier;
        if ($mode === 'appli') {
            $d->patient->notify(EvenementDossier::pour($d, 'Nouveau rendez-vous',
                'Votre rendez-vous de suivi est fixé au '.$rdv->date_prevue->translatedFormat('l d F Y à H:i').($rdv->medecin ? ' avec le Dr '.$rdv->medecin->name : '')
                .'. Présentez votre code '.$d->code_acces.' à l\'accueil.', route('patient.dashboard'), 'warning'));
        }
        $rdv->update(['communique_at' => now(), 'communique_par' => $par->id, 'communique_mode' => $mode]);
        $this->journal->log('rdv.communique', 'Nouveau rendez-vous du '.$rdv->date_prevue->format('d/m/Y à H:i').' communiqué au patient '.($mode === 'appli' ? 'via l\'appli' : 'par téléphone'), $d, $par);

        return $rdv;
    }

    /** Après 3 absences, le médecin clôt le dossier (patient perdu de vue). */
    public function cloreSuivi(Dossier $dossier, User $medecin): Dossier
    {
        $dernier = $dossier->rendezVous()->reorder()->orderByDesc('date_prevue')->orderByDesc('id')->first();
        if (! $dernier || ! $dernier->suiviArrete()) {
            throw new RuntimeException('Le dossier ne peut être clos ainsi qu\'après 3 rendez-vous manqués.');
        }
        DB::transaction(function () use ($dossier, $medecin) {
            $note = 'Suivi interrompu le '.now()->format('d/m/Y').' : patient absent à 3 rendez-vous (Dr '.$medecin->name.').';
            $dossier->update([
                'statut' => StatutDossier::Clos, 'closed_at' => now(), 'prochain_rdv' => null,
                'compte_rendu' => trim(($dossier->compte_rendu ? $dossier->compte_rendu."\n\n" : '').$note),
            ]);
            $this->journal->log('dossier.clos', 'Dossier clos : patient perdu de vue (3 rendez-vous manqués)', $dossier, $medecin);
            Notification::send(User::role(Role::Secretaire)->actifs()->get(), EvenementDossier::pour($dossier, 'Dossier clos — patient perdu de vue',
                $dossier->patient->name.' ('.$dossier->code_acces.') : 3 rendez-vous manqués, suivi arrêté par le Dr '.$medecin->name.'.', route('secretariat.dossiers.show', $dossier)));
        });

        return $dossier;
    }
}
