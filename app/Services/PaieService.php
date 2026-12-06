<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\AvanceSalaire;
use App\Models\BulletinPaie;
use App\Models\PeriodePaie;
use App\Models\User;
use App\Notifications\NotificationInterne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Paie mensuelle et avances sur salaire.
 *
 * Circuit : le comptable génère la paie (salaire de base de la grille + prime de garde = jours de garde × prime
 * par jour, avances accordées à défalquer) → il la soumet au Directeur → le Directeur ajoute primes et retenues,
 * fixe pour chaque employé la date à laquelle le salaire sera prêt, puis valide → le comptable annonce chaque
 * salaire (individuellement ou en lot) à partir de cette date → l'employé est notifié sur sa page.
 */
class PaieService
{
    public function __construct(protected JournalService $journal) {}

    /**
     * Personnel concerné par la paie : comptes actifs dont le Directeur a fixé le salaire (ou la prime de garde)
     * dans la grille et qui sont « inclus dans la paie » (le Directeur lui-même seulement s'il le décide).
     */
    public function employesPayables(): Collection
    {
        return User::staff()->actifs()->with('profilSalarial')->orderBy('name')->get()
            ->filter(fn (User $u) => $u->profilSalarial
                && $u->profilSalarial->inclus_paie
                && ((float) $u->profilSalarial->salaire_base > 0 || (float) $u->profilSalarial->prime_garde_unitaire > 0))
            ->values();
    }

    /** Personnel actif encore sans salaire fixé (non inclus dans la paie) : signalé au comptable. */
    public function employesSansSalaire(): Collection
    {
        return User::staff()->actifs()->with('profilSalarial')->orderBy('name')->get()
            ->filter(fn (User $u) => ! $u->isSuperAdmin()
                && (! $u->profilSalarial || ($u->profilSalarial->inclus_paie && (float) $u->profilSalarial->salaire_base <= 0 && (float) $u->profilSalarial->prime_garde_unitaire <= 0)))
            ->values();
    }

    // ------------------------------------------------------------------ Génération (comptable)

    public function generer(Carbon $mois, User $comptable): PeriodePaie
    {
        $mois = $mois->copy()->startOfMonth();

        return DB::transaction(function () use ($mois, $comptable) {
            $periode = PeriodePaie::whereDate('mois', $mois->toDateString())->first()
                ?? new PeriodePaie(['mois' => $mois->toDateString(), 'statut' => 'brouillon']);
            if ($periode->exists && ! $periode->estModifiableParComptable()) {
                throw new RuntimeException('La paie '.$periode->deMois().' a déjà été transmise au directeur : elle ne peut plus être recalculée.');
            }
            $nouvelle = ! $periode->exists;
            $periode->fill(['statut' => 'brouillon', 'generee_par' => $comptable->id, 'generee_at' => now()])->save();
            $this->calculer($periode);

            $this->journal->log('paie.generee', ($nouvelle ? 'Génération' : 'Recalcul').' des salaires '.$periode->deMois()
                .' : '.$periode->bulletins()->count().' employé(s), net total '.$this->montant($periode->bulletins()->sum('net_a_payer')), null, $comptable, ['periode_id' => $periode->id]);

            return $periode->fresh('bulletins.user');
        });
    }

    /**
     * (Re)calcule les lignes : salaire de base (grille), jours et prime de garde, avances accordées.
     * Les primes, retenues et dates déjà fixées par le Directeur sont conservées.
     */
    public function calculer(PeriodePaie $periode): void
    {
        $employes = $this->employesPayables();

        // Employés qui ne sont plus concernés (compte désactivé, exclu de la paie) : ligne retirée si non annoncée
        $periode->bulletins()->whereNotIn('user_id', $employes->pluck('id'))->where('statut', '!=', 'annonce')->get()
            ->each(function (BulletinPaie $b) {
                AvanceSalaire::where('bulletin_paie_id', $b->id)->update(['bulletin_paie_id' => null]);
                $b->delete();
            });

        foreach ($employes as $u) {
            $b = BulletinPaie::firstOrNew(['periode_paie_id' => $periode->id, 'user_id' => $u->id]);
            if ($b->exists && $b->statut === 'annonce') {
                continue;
            }
            $profil = $u->profilSalarial;
            $bilan = $u->bilanGardes($periode->mois);
            // Gardes payées : proposées automatiquement (journées ≥ minimum d'heures), sauf si le Directeur les a fixées
            $jours = $b->gardes_ajustees ? (int) $b->jours_garde : $bilan['validees'];
            $unitaire = (float) ($profil?->prime_garde_unitaire ?? 0);
            $b->fill([
                'fonction' => $u->roleEnum()?->value,
                'salaire_base' => (float) ($profil?->salaire_base ?? 0),
                'gardes_pointees' => $bilan['pointees'],
                'gardes_validees' => $bilan['validees'],
                'heures_garde' => round($bilan['minutes'] / 60, 1),
                'detail_gardes' => ['minimum' => $bilan['minimum'], 'jours' => $bilan['jours']],
                'jours_garde' => $jours,
                'prime_garde_unitaire' => $unitaire,
                'prime_garde' => round($jours * $unitaire, 2),
                'mode_versement' => $b->mode_versement ?? ($profil?->mode_versement ?? 'virement'),
            ]);
            if (! $b->exists) {
                $b->statut = 'calcule';
            }
            $b->save();
            $this->synchroniserAvances($b, $periode);
        }
    }

    /** Rattache au bulletin les avances accordées à défalquer (mois de retenue atteint) et recalcule le net. */
    public function synchroniserAvances(BulletinPaie $b, PeriodePaie $periode): void
    {
        if ($b->statut === 'annonce') {
            return;
        }
        // Une avance qui n'est plus accordée est détachée
        AvanceSalaire::where('bulletin_paie_id', $b->id)->whereNotIn('statut', ['approuvee', 'deduite'])->update(['bulletin_paie_id' => null]);
        AvanceSalaire::where('user_id', $b->user_id)->where('statut', 'approuvee')
            ->whereDate('mois_retenue', '<=', $periode->mois->toDateString())
            ->where(fn ($q) => $q->whereNull('bulletin_paie_id')->orWhere('bulletin_paie_id', $b->id))
            ->update(['bulletin_paie_id' => $b->id]);

        $b->avances = (float) AvanceSalaire::where('bulletin_paie_id', $b->id)->whereIn('statut', ['approuvee', 'deduite'])->sum('montant');
        $b->net_a_payer = $b->calculerNet();
        $b->save();
    }

    public function soumettre(PeriodePaie $periode, User $comptable): void
    {
        if ($periode->statut !== 'brouillon') {
            throw new RuntimeException('Cette paie a déjà été transmise au directeur.');
        }
        $this->calculer($periode); // dernières gardes et avances avant envoi
        if ($periode->bulletins()->count() === 0) {
            throw new RuntimeException('Aucun employé dans cette paie.');
        }
        $periode->update(['statut' => 'soumise', 'soumise_par' => $comptable->id, 'soumise_at' => now(), 'commentaire' => null]);
        $periode->load('bulletins');

        $this->journal->log('paie.soumise', 'Salaires '.$periode->deMois().' soumis au directeur pour validation ('.$periode->bulletins->count().' employé(s), '.$this->montant($periode->masseSalariale()).')', null, $comptable, ['periode_id' => $periode->id]);
        Notification::send($this->directeurs(), new NotificationInterne(
            'Paie '.$periode->deMois().' à valider',
            $comptable->name.' a généré les salaires ('.$periode->bulletins->count().' employé(s), net total '.$this->montant($periode->masseSalariale()).'). Ajoutez primes et retenues, choisissez les dates puis validez.',
            route('admin.paie.show', $periode), 'warning', 'paie'
        ));
    }

    // ------------------------------------------------------------------ Validation (Super Admin)

    /**
     * Ajustements du Directeur : prime, retenue (soustraction) et date de disponibilité de chaque salaire.
     * Après validation, seules les dates des salaires non encore annoncés restent modifiables.
     *
     * @param  array<int, array{prime?:mixed, prime_motif?:?string, retenue?:mixed, retenue_motif?:?string, date_disponibilite?:?string}>  $lignes
     */
    public function ajuster(PeriodePaie $periode, array $lignes, User $directeur): int
    {
        if (! in_array($periode->statut, ['soumise', 'validee'], true)) {
            throw new RuntimeException('Cette paie n\'est pas en cours de validation.');
        }
        $montantsModifiables = $periode->statut === 'soumise';
        $modifies = 0;

        DB::transaction(function () use ($periode, $lignes, $directeur, $montantsModifiables, &$modifies) {
            foreach ($periode->bulletins()->with('user')->get() as $b) {
                $l = $lignes[$b->id] ?? null;
                if (! is_array($l) || $b->statut === 'annonce') {
                    continue;
                }
                if ($montantsModifiables && array_key_exists('gardes', $l) && $l['gardes'] !== null && $l['gardes'] !== '') {
                    // Gardes accordées par le Directeur (au plus le nombre de journées pointées)
                    $gardes = max(0, min((int) $l['gardes'], max((int) $b->gardes_pointees, (int) $b->jours_garde)));
                    if ($gardes !== (int) $b->jours_garde) {
                        $b->jours_garde = $gardes;
                        $b->gardes_ajustees = true;
                        $b->prime_garde = round($gardes * (float) $b->prime_garde_unitaire, 2);
                    }
                }
                if ($montantsModifiables) {
                    $b->prime = round(max(0, (float) ($l['prime'] ?? 0)), 2);
                    $b->prime_motif = filled($l['prime_motif'] ?? null) ? trim($l['prime_motif']) : null;
                    $b->retenue = round(max(0, (float) ($l['retenue'] ?? 0)), 2);
                    $b->retenue_motif = filled($l['retenue_motif'] ?? null) ? trim($l['retenue_motif']) : null;
                }
                if (array_key_exists('date_disponibilite', $l)) {
                    $b->date_disponibilite = filled($l['date_disponibilite']) ? Carbon::parse($l['date_disponibilite'])->toDateString() : null;
                }
                if ($b->isDirty()) {
                    $b->ajuste_par = $directeur->id;
                    $b->ajuste_at = now();
                    $b->net_a_payer = $b->calculerNet();
                    $b->save();
                    $modifies++;
                }
            }
        });

        if ($modifies) {
            $this->journal->log('paie.ajustee', 'Paie '.$periode->deMois().' : '.$modifies.' ligne(s) ajustée(s) par le directeur (primes, retenues, dates)', null, $directeur, ['periode_id' => $periode->id]);
        }

        return $modifies;
    }

    public function valider(PeriodePaie $periode, User $directeur): void
    {
        if ($periode->statut !== 'soumise') {
            throw new RuntimeException('Seule une paie soumise par le comptable peut être validée.');
        }
        $bulletins = $periode->bulletins()->with('user')->get();
        foreach ($bulletins as $b) {
            $this->synchroniserAvances($b, $periode); // avances accordées entre-temps
        }
        $bulletins = $periode->bulletins()->with('user')->get();

        $sansDate = $bulletins->whereNull('date_disponibilite');
        if ($sansDate->isNotEmpty()) {
            throw new RuntimeException('Choisissez la date à laquelle le salaire sera prêt pour : '.$sansDate->pluck('user.name')->implode(', ').'.');
        }
        $negatifs = $bulletins->filter(fn (BulletinPaie $b) => (float) $b->net_a_payer < 0);
        if ($negatifs->isNotEmpty()) {
            throw new RuntimeException('Le net à payer serait négatif pour : '.$negatifs->pluck('user.name')->implode(', ').'. Réduisez la retenue.');
        }

        DB::transaction(function () use ($periode, $directeur, $bulletins) {
            $periode->bulletins()->where('statut', 'calcule')->update(['statut' => 'valide']);
            AvanceSalaire::whereIn('bulletin_paie_id', $bulletins->pluck('id'))->where('statut', 'approuvee')->update(['statut' => 'deduite']);
            $periode->update(['statut' => 'validee', 'validee_par' => $directeur->id, 'validee_at' => now(), 'commentaire' => null]);
        });

        $premiereDate = $bulletins->min('date_disponibilite');
        $this->journal->log('paie.validee', 'Salaires '.$periode->deMois().' validés par le directeur (net total '.$this->montant($bulletins->sum('net_a_payer')).')', null, $directeur, ['periode_id' => $periode->id]);
        Notification::send($this->comptables(), new NotificationInterne(
            'Paie '.$periode->deMois().' validée',
            'Le directeur a validé les salaires. Les annonces seront possibles à partir du '.Carbon::parse($premiereDate)->format('d/m/Y').' selon la date fixée pour chaque employé.',
            route('compta.paie.show', $periode), 'success', 'paie'
        ));
    }

    public function renvoyer(PeriodePaie $periode, string $commentaire, User $directeur): void
    {
        if ($periode->statut !== 'soumise') {
            throw new RuntimeException('Seule une paie en attente de validation peut être renvoyée.');
        }
        $periode->update(['statut' => 'brouillon', 'commentaire' => $commentaire]);
        $this->journal->log('paie.renvoyee', 'Paie '.$periode->deMois().' renvoyée au comptable : '.$commentaire, null, $directeur, ['periode_id' => $periode->id]);
        Notification::send($this->comptables(), new NotificationInterne(
            'Paie '.$periode->deMois().' renvoyée pour correction', $commentaire, route('compta.paie.show', $periode), 'warning', 'paie'
        ));
    }

    // ------------------------------------------------------------------ Annonce (comptable)

    /**
     * Annonce les salaires sélectionnés : uniquement ceux dont la date de disponibilité est atteinte.
     *
     * @return array{annonces:int, ignores:array<int, string>}
     */
    public function annoncer(PeriodePaie $periode, array $ids, ?string $mode, User $comptable): array
    {
        if (! $periode->estValidee()) {
            throw new RuntimeException('La paie doit d\'abord être validée par le directeur.');
        }
        $resultat = ['annonces' => 0, 'ignores' => []];
        $bulletins = $periode->bulletins()->with('user')->whereIn('id', $ids)->get();

        foreach ($bulletins as $b) {
            if (! $b->estAnnoncable()) {
                if ($b->statut === 'valide') {
                    $resultat['ignores'][] = $b->user->name.' (prêt le '.$b->date_disponibilite?->format('d/m/Y').')';
                }

                continue;
            }
            $b->update([
                'statut' => 'annonce',
                'annonce_par' => $comptable->id,
                'annonce_at' => now(),
                'mode_versement' => $mode ?: ($b->mode_versement ?: 'virement'),
            ]);
            $b->user->notify(new NotificationInterne(
                'Salaire '.$periode->deMois().' disponible', $b->phraseAnnonce(), route('salaire.mon'), 'success', 'paie'
            ));
            $this->journal->log('paie.annonce', 'Salaire '.$periode->deMois().' annoncé à '.$b->user->name.' ('.$this->montant($b->net_a_payer).', '.$b->modeVersementLibelle().')', null, $comptable, ['bulletin_id' => $b->id], $b->user->bloc_id);
            $resultat['annonces']++;
        }

        if ($periode->bulletins()->where('statut', '!=', 'annonce')->doesntExist()) {
            $periode->update(['statut' => 'cloturee', 'cloturee_at' => now()]);
            $this->journal->log('paie.cloturee', 'Paie '.$periode->deMois().' clôturée : tous les salaires ont été annoncés', null, $comptable, ['periode_id' => $periode->id]);
        }

        return $resultat;
    }

    // ------------------------------------------------------------------ Avances sur salaire

    /** Premier mois dont la paie n'est pas encore validée, à partir du mois donné. */
    public function premierMoisOuvert(Carbon $mois): Carbon
    {
        $m = $mois->copy()->startOfMonth();
        while (PeriodePaie::whereDate('mois', $m->toDateString())->whereIn('statut', ['validee', 'cloturee'])->exists()) {
            $m->addMonthNoOverflow();
        }

        return $m;
    }

    /** Le comptable transmet au Directeur une demande d'avance (document généré automatiquement). */
    public function demanderAvance(User $employe, float $montant, ?string $motif, Carbon $moisRetenue, User $comptable): AvanceSalaire
    {
        if (! $employe->isStaff()) {
            throw new RuntimeException('Seul un membre du personnel peut bénéficier d\'une avance sur salaire.');
        }
        $salaire = (float) ($employe->profilSalarial?->salaire_base ?? 0);
        if ($salaire <= 0) {
            throw new RuntimeException('Le salaire de '.$employe->name.' n\'est pas encore fixé dans la grille salariale : le directeur doit le définir avant toute avance.');
        }
        if ($montant <= 0) {
            throw new RuntimeException('Le montant de l\'avance doit être positif.');
        }
        if ($montant > $salaire) {
            throw new RuntimeException('L\'avance ('.$this->montant($montant).') ne peut pas dépasser le salaire de base de l\'employé ('.$this->montant($salaire).').');
        }
        $mois = $this->premierMoisOuvert($moisRetenue);

        $avance = AvanceSalaire::create([
            'numero' => AvanceSalaire::prochainNumero(),
            'user_id' => $employe->id,
            'montant' => round($montant, 2),
            'motif' => $motif,
            'mois_retenue' => $mois->toDateString(),
            'salaire_reference' => $salaire,
            'statut' => 'en_attente',
            'demandee_par' => $comptable->id,
        ]);

        $this->journal->log('avance.demandee', 'Demande d\'avance sur salaire '.$avance->numero.' pour '.$employe->name.' : '.$this->montant($montant).' (retenue sur la paie '.$avance->moisRetenueDe().')', null, $comptable, ['avance_id' => $avance->id]);
        Notification::send($this->directeurs(), new NotificationInterne(
            'Demande d\'avance sur salaire — '.$employe->name,
            $employe->name.' ('.$employe->roleLabel().') demande une avance de '.$this->montant($montant).', à retenir sur la paie '.$avance->moisRetenueDe().'. Document '.$avance->numero.' à étudier.',
            route('admin.avances.index', ['avance' => $avance->id]), 'warning', 'avance'
        ));

        return $avance;
    }

    /** Décision du Directeur : l'avance accordée sera défalquée sur la paie du mois de retenue. */
    public function deciderAvance(AvanceSalaire $avance, bool $accorder, ?string $commentaire, User $directeur): AvanceSalaire
    {
        if (! $avance->estEnAttente()) {
            throw new RuntimeException('Une décision a déjà été prise sur cette demande.');
        }
        $avance->loadMissing('user');

        if ($accorder) {
            $mois = $this->premierMoisOuvert($avance->mois_retenue);
            if (! $mois->isSameMonth($avance->mois_retenue)) {
                $commentaire = trim(($commentaire ?? '').' Retenue reportée sur la paie '.PeriodePaie::de($mois).' (paie précédente déjà validée).');
            }
            $avance->update(['statut' => 'approuvee', 'mois_retenue' => $mois->toDateString(), 'decision_par' => $directeur->id, 'decision_at' => now(), 'decision_commentaire' => $commentaire ?: null]);

            // Paie du mois de retenue en préparation : la ligne de l'employé est mise à jour tout de suite
            $periode = PeriodePaie::whereDate('mois', $mois->toDateString())->whereIn('statut', ['brouillon', 'soumise'])->first();
            if ($periode && ($b = $periode->bulletins()->where('user_id', $avance->user_id)->first())) {
                $this->synchroniserAvances($b, $periode);
            }
        } else {
            $avance->update(['statut' => 'refusee', 'decision_par' => $directeur->id, 'decision_at' => now(), 'decision_commentaire' => $commentaire ?: null]);
        }

        $libelle = $accorder ? 'accordée' : 'refusée';
        $this->journal->log('avance.'.($accorder ? 'accordee' : 'refusee'), 'Avance '.$avance->numero.' ('.$avance->user->name.', '.$this->montant($avance->montant).') '.$libelle.' par le directeur', null, $directeur, ['avance_id' => $avance->id]);
        $message = 'Avance '.$avance->numero.' de '.$this->montant($avance->montant).' pour '.$avance->user->name.' '.$libelle.'.'
            .($accorder ? ' Elle sera défalquée sur la paie '.$avance->moisRetenueDe().'.' : '')
            .($commentaire ? ' '.$commentaire : '');
        Notification::send($this->comptables(), new NotificationInterne('Avance sur salaire '.$libelle, $message, route('compta.avances.index'), $accorder ? 'success' : 'warning', 'avance'));
        $avance->user->notify(new NotificationInterne(
            'Votre demande d\'avance sur salaire',
            'Votre avance de '.$this->montant($avance->montant).' a été '.$libelle.' par le directeur.'.($accorder ? ' Elle sera retenue sur votre salaire '.$avance->moisRetenueDe().'.' : ''),
            route('salaire.mon'), $accorder ? 'success' : 'warning', 'avance'
        ));

        return $avance;
    }

    /** Le comptable remet l'avance accordée à l'employé (décaissement). */
    public function verserAvance(AvanceSalaire $avance, string $mode, User $comptable): void
    {
        if (! in_array($avance->statut, ['approuvee', 'deduite'], true)) {
            throw new RuntimeException('Seule une avance accordée par le directeur peut être versée.');
        }
        if ($avance->versee_at) {
            throw new RuntimeException('Cette avance a déjà été versée le '.$avance->versee_at->format('d/m/Y').'.');
        }
        $avance->update(['versee_at' => now(), 'versee_par' => $comptable->id, 'mode_versement' => $mode]);
        $avance->loadMissing('user');
        $this->journal->log('avance.versee', 'Avance '.$avance->numero.' versée à '.$avance->user->name.' ('.$this->montant($avance->montant).')', null, $comptable, ['avance_id' => $avance->id]);
        $avance->user->notify(new NotificationInterne(
            'Avance sur salaire versée',
            'Votre avance de '.$this->montant($avance->montant).' vous a été versée ('.(\App\Models\ProfilSalarial::MODES_VERSEMENT[$mode] ?? $mode).').',
            route('salaire.mon'), 'success', 'avance'
        ));
    }

    // ------------------------------------------------------------------ Outils

    protected function directeurs(): Collection
    {
        return User::role(Role::SuperAdmin)->actifs()->get();
    }

    protected function comptables(): Collection
    {
        return User::role(Role::Comptable)->actifs()->get();
    }

    protected function montant(mixed $valeur): string
    {
        return number_format((float) $valeur, 0, ',', ' ').' '.config('gesthos.devise');
    }
}
