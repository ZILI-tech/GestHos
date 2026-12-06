<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\DemandeAbsence;
use App\Models\User;
use App\Notifications\NotificationInterne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Congés et permissions : l'employé envoie sa demande directement au Directeur (pas de passage par le secrétariat),
 * le Directeur accorde ou refuse. Une permission qui commence aujourd'hui ou demain, ou signalée urgente, arrive
 * en alerte rouge (notification « danger » : bips et bandeau rouge). Tout est inscrit au journal d'activité.
 */
class AbsenceService
{
    public function __construct(protected JournalService $journal) {}

    /** Une permission est urgente si l'employé le signale ou si elle commence aujourd'hui ou demain. */
    public static function estUrgente(string $type, Carbon $debut, bool $signalee): bool
    {
        return $type === 'permission' && ($signalee || $debut->lte(today()->addDay()));
    }

    public function demander(User $employe, array $d): DemandeAbsence
    {
        if (! $employe->isStaff() || $employe->isSuperAdmin()) {
            throw new RuntimeException('Seul le personnel de l\'hôpital peut demander un congé ou une permission.');
        }
        $debut = Carbon::parse($d['date_debut'])->startOfDay();
        $fin = Carbon::parse($d['date_fin'])->startOfDay();
        $heures = $d['type'] === 'permission' && $debut->isSameDay($fin) && ! empty($d['heure_debut']) && ! empty($d['heure_fin']);
        $jours = $debut->diffInDays($fin) + 1;
        if ($heures) {
            $minutes = (strtotime($d['heure_fin']) - strtotime($d['heure_debut'])) / 60;
            $jours = $minutes <= 240 ? 0.5 : 1;
        }
        if ($d['type'] === 'permission' && $jours > DemandeAbsence::PERMISSION_JOURS_MAX) {
            throw new RuntimeException('Une permission ne peut pas dépasser '.DemandeAbsence::PERMISSION_JOURS_MAX.' jours : faites une demande de congé.');
        }
        $chevauche = DemandeAbsence::where('user_id', $employe->id)->whereIn('statut', ['en_attente', 'approuvee'])
            ->whereDate('date_debut', '<=', $fin)->whereDate('date_fin', '>=', $debut)->first();
        if ($chevauche) {
            throw new RuntimeException('Vous avez déjà une demande '.$chevauche->numero.' ('.mb_strtolower($chevauche->statutLabel()).') '.$chevauche->periodeLibelle().'.');
        }

        $demande = DB::transaction(fn () => DemandeAbsence::create([
            'numero' => DemandeAbsence::prochainNumero(),
            'user_id' => $employe->id,
            'type' => $d['type'],
            'nature' => $d['nature'],
            'date_debut' => $debut,
            'date_fin' => $fin,
            'heure_debut' => $heures ? $d['heure_debut'] : null,
            'heure_fin' => $heures ? $d['heure_fin'] : null,
            'nb_jours' => $jours,
            'motif' => trim($d['motif']),
            'interim' => filled($d['interim'] ?? null) ? trim($d['interim']) : null,
            'contact' => filled($d['contact'] ?? null) ? trim($d['contact']) : null,
            'urgente' => self::estUrgente($d['type'], $debut, (bool) ($d['urgente'] ?? false)),
            'statut' => 'en_attente',
        ]));

        $quoi = $demande->typeLabel().' '.$demande->periodeLibelle().' ('.$demande->dureeLibelle().')';
        $this->journal->log('absence.demande', sprintf('Demande %s de %s : %s — %s%s', $demande->numero, $employe->name, mb_strtolower($demande->typeLabel()), $demande->natureLabel().', '.$demande->periodeLibelle(), $demande->urgente ? ' — URGENTE' : ''), null, $employe, ['demande_absence_id' => $demande->id]);

        Notification::send(User::role(Role::SuperAdmin)->actifs()->get(), new NotificationInterne(
            $demande->urgente ? 'URGENT — demande de permission à traiter' : 'Nouvelle demande de '.mb_strtolower($demande->typeLabel()),
            $employe->name.' ('.$employe->roleLabel().') : '.$quoi.($demande->urgente ? ' — '.$demande->echeanceLibelle().'.' : '.'),
            route('admin.absences.index', ['demande' => $demande->id]),
            $demande->urgente ? 'danger' : 'info',
            'absence',
        ));

        return $demande;
    }

    public function decider(DemandeAbsence $demande, bool $accorder, ?string $commentaire, User $directeur): DemandeAbsence
    {
        if (! $demande->estEnAttente()) {
            throw new RuntimeException('Cette demande a déjà été traitée ('.mb_strtolower($demande->statutLabel()).').');
        }
        $demande->update([
            'statut' => $accorder ? 'approuvee' : 'refusee',
            'decision_par' => $directeur->id,
            'decision_at' => now(),
            'decision_commentaire' => filled($commentaire) ? trim($commentaire) : null,
        ]);
        $verdict = $accorder ? 'accordée' : 'refusée';
        $this->journal->log('absence.decision', sprintf('Demande %s de %s %s par le Directeur (%s %s)%s', $demande->numero, $demande->user->name, $verdict, mb_strtolower($demande->typeLabel()), $demande->periodeLibelle(), $demande->decision_commentaire ? ' — '.$demande->decision_commentaire : ''), null, $directeur, ['demande_absence_id' => $demande->id]);

        $demande->user->notify(new NotificationInterne(
            ucfirst(mb_strtolower($demande->typeLabel())).' '.$verdict,
            'Votre demande '.$demande->numero.' ('.$demande->periodeLibelle().') a été '.$verdict.' par le Directeur.'.($demande->decision_commentaire ? ' « '.$demande->decision_commentaire.' »' : ''),
            route('absences.index'),
            $accorder ? 'success' : 'warning',
            'absence',
        ));
        if ($accorder) {
            // La comptabilité est informée des absences accordées (congé sans solde : à retenir sur la paie)
            Notification::send(User::role(Role::Comptable)->actifs()->get(), new NotificationInterne(
                'Absence accordée',
                $demande->user->name.' : '.$demande->natureLabel().' '.$demande->periodeLibelle().' ('.$demande->dureeLibelle().').',
                route('absences.document', $demande),
                'info',
                'absence',
            ));
        }

        return $demande;
    }

    public function annuler(DemandeAbsence $demande, User $employe): DemandeAbsence
    {
        if ($demande->user_id !== $employe->id) {
            throw new RuntimeException('Vous ne pouvez annuler que vos propres demandes.');
        }
        if (! $demande->estEnAttente()) {
            throw new RuntimeException('Seule une demande en attente peut être annulée. Pour une absence déjà accordée, adressez-vous au Directeur.');
        }
        $demande->update(['statut' => 'annulee', 'annulee_at' => now()]);
        $this->journal->log('absence.annulee', sprintf('Demande %s annulée par %s', $demande->numero, $employe->name), null, $employe, ['demande_absence_id' => $demande->id]);

        return $demande;
    }
}
