<?php

namespace App\Services;

use App\Enums\StatutDossier;
use App\Models\Dossier;
use App\Notifications\EvenementDossier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Rappels des rendez-vous de suivi (dossiers.prochain_rdv) au médecin traitant et au patient :
 * - le jour du rendez-vous (dès 7 h, ou 2 h avant pour un rendez-vous très matinal) ;
 * - une heure avant le rendez-vous.
 *
 * Lancé par la tâche planifiée `php artisan gesthos:rappels-rdv` et, sans planificateur, automatiquement au plus une
 * fois par minute pendant que l'application est utilisée (interrogation des notifications).
 */
class RappelRendezVousService
{
    public const HEURE_RAPPEL_JOUR = 7;

    public function __construct(protected JournalService $journal) {}

    /** Déclenchement « paresseux » : au plus une fois par minute, sans jamais gêner la requête en cours. */
    public function declencher(): void
    {
        try {
            if (Cache::add('gesthos:rappels-rdv', 1, 60)) {
                $this->envoyer();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return int nombre de rappels envoyés */
    public function envoyer(?Carbon $maintenant = null): int
    {
        $maintenant ??= now();
        $envoyes = 0;
        // Fin de journée : patients absents à leur rendez-vous → médecin notifié
        app(RendezVousService::class)->constaterAbsences($maintenant);

        $dossiers = Dossier::with('patient', 'medecin')
            ->whereNotNull('prochain_rdv')
            ->whereHas('rendezVous', fn ($q) => $q->where('statut', 'prevu'))
            ->where('statut', '!=', StatutDossier::Decede->value)
            ->whereBetween('prochain_rdv', [$maintenant->copy()->startOfDay(), $maintenant->copy()->endOfDay()->addHour()])
            ->where(fn ($q) => $q->whereNull('rdv_rappel_jour_at')->orWhereNull('rdv_rappel_heure_at'))
            ->get();

        foreach ($dossiers as $d) {
            $rdv = $d->prochain_rdv;
            if ($rdv->lte($maintenant)) {
                continue; // rendez-vous passé
            }
            $heure = $rdv->format('H:i');

            // Rappel du jour J
            $debutJour = min($rdv->copy()->setTime(self::HEURE_RAPPEL_JOUR, 0)->timestamp, $rdv->copy()->subHours(2)->timestamp);
            if (! $d->rdv_rappel_jour_at && $rdv->isSameDay($maintenant) && $maintenant->timestamp >= $debutJour) {
                $this->notifier($d, 'Rendez-vous aujourd\'hui',
                    'Rendez-vous de suivi aujourd\'hui à '.$heure, 'info');
                $d->forceFill(['rdv_rappel_jour_at' => $maintenant])->saveQuietly();
                $envoyes++;
            }

            // Rappel une heure avant
            if (! $d->rdv_rappel_heure_at && $maintenant->gte($rdv->copy()->subHour())) {
                $this->notifier($d, 'Rendez-vous dans 1 heure',
                    'Rendez-vous de suivi à '.$heure.' (dans '.max(1, (int) ceil($maintenant->diffInMinutes($rdv))).' min)', 'warning');
                $d->forceFill(['rdv_rappel_heure_at' => $maintenant, 'rdv_rappel_jour_at' => $d->rdv_rappel_jour_at ?? $maintenant])->saveQuietly();
                $envoyes++;
            }
        }

        return $envoyes;
    }

    protected function notifier(Dossier $d, string $titre, string $message, string $niveau): void
    {
        $d->patient?->notify(EvenementDossier::pour($d, $titre, $message.($d->medecin ? ' avec le Dr '.$d->medecin->name : '').'. Présentez votre code '.$d->code_acces.' à l\'accueil.', route('patient.dashboard'), $niveau));
        $d->medecin?->notify(EvenementDossier::pour($d, $titre, $message.' : '.$d->patient?->name.' ('.$d->code_acces.').', route('medecin.dossiers.show', $d), $niveau));
        $this->journal->log('rdv.rappel', $titre.' — '.$message.' (médecin et patient notifiés)', $d);
    }
}
