<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Garde;
use App\Models\HistoriqueSalaire;
use App\Models\ProfilSalarial;
use App\Models\User;
use App\Notifications\NotificationInterne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Grille salariale : seul le Super Admin la modifie. Chaque changement est horodaté dans l'historique
 * immuable et le comptable (lecture seule) est notifié ; sa page affiche directement les nouvelles valeurs.
 */
class GrilleSalarialeService
{
    public function __construct(protected JournalService $journal) {}

    /**
     * Données de la grille salariale (vue du Directeur, modifiable, et vue du comptable, en lecture seule).
     *
     * @param  array{role?:string, search?:string, employe?:mixed}  $filtres
     */
    public function donneesGrille(array $filtres = []): array
    {
        $q = User::staff()->with(['profilSalarial.modifiePar', 'bloc', 'historiqueSalaire.auteur'])->orderBy('role')->orderBy('name');
        if (filled($filtres['role'] ?? null)) {
            $q->where('role', $filtres['role']);
        }
        if (filled($filtres['search'] ?? null)) {
            $s = $filtres['search'];
            $q->where(fn ($qq) => $qq->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%"));
        }
        $employes = $q->get();

        $inclus = $employes->filter(fn (User $u) => $u->profilSalarial ? $u->profilSalarial->inclus_paie : ! $u->isSuperAdmin());
        $stats = [
            'employes' => $employes->count(),
            'masse' => (float) $inclus->sum(fn (User $u) => (float) ($u->profilSalarial?->salaire_base ?? 0)),
            'sans_salaire' => $inclus->filter(fn (User $u) => (float) ($u->profilSalarial?->salaire_base ?? 0) <= 0)->count(),
            'derniere_modif' => ProfilSalarial::query()->latest('updated_at')->with('modifiePar')->first(),
        ];
        $historique = HistoriqueSalaire::with('user', 'auteur')->latest('created_at')->latest('id')->limit(30)->get();

        // Jours de garde pointés ce mois-ci (prime de garde = jours × prime par jour)
        $debut = now()->startOfMonth();
        $joursGarde = Garde::whereBetween('arrivee_at', [$debut, $debut->copy()->endOfMonth()])
            ->whereIn('user_id', $employes->pluck('id'))->get(['user_id', 'arrivee_at'])
            ->groupBy('user_id')->map(fn ($g) => $g->map(fn ($x) => $x->arrivee_at->toDateString())->unique()->count());

        return [
            'employes' => $employes,
            'stats' => $stats,
            'historique' => $historique,
            'roles' => Role::staff(),
            'selection' => (int) ($filtres['employe'] ?? 0),
            'profils' => $employes->mapWithKeys(fn (User $u) => [$u->id => $this->profilParDefaut($u)]),
            'joursGarde' => $joursGarde,
        ];
    }

    /** Valeurs par défaut d'un dossier salarial encore jamais renseigné. */
    public function profilParDefaut(User $employe): ProfilSalarial
    {
        return $employe->profilSalarial ?? new ProfilSalarial([
            'user_id' => $employe->id,
            'salaire_base' => 0,
            'prime_garde_unitaire' => 0,
            'inclus_paie' => ! $employe->isSuperAdmin(),
            'statut_emploi' => 'cdi',
            'annees_experience' => 0,
            'responsabilite' => $employe->isSuperAdmin() ? 'direction' : 'aucune',
            'temps_travail' => 100,
            'mode_versement' => 'virement',
        ]);
    }

    /**
     * Met à jour le dossier salarial d'un employé et historise les changements.
     *
     * @return array<string, array{0:mixed, 1:mixed}> changements effectués (champ => [avant, après])
     */
    public function mettreAJour(User $employe, array $donnees, User $directeur, ?string $motif = null, string $source = 'manuel'): array
    {
        return DB::transaction(function () use ($employe, $donnees, $directeur, $motif, $source) {
            $profil = $this->profilParDefaut($employe);
            $avant = [];
            foreach (array_keys(ProfilSalarial::CHAMPS_HISTORISES) as $champ) {
                $avant[$champ] = $this->normaliser($champ, $profil->exists ? $profil->getAttribute($champ) : null);
            }

            $profil->fill(array_intersect_key($donnees, array_flip([...array_keys(ProfilSalarial::CHAMPS_HISTORISES), 'notes'])));
            $changements = [];
            foreach (array_keys(ProfilSalarial::CHAMPS_HISTORISES) as $champ) {
                $apres = $this->normaliser($champ, $profil->getAttribute($champ));
                // Un dossier créé n'historise pas les valeurs vides (0, non renseigné)
                if ($avant[$champ] !== $apres && ! ($avant[$champ] === null && in_array($apres, [null, 0, 0.0], true))) {
                    $changements[$champ] = [$avant[$champ], $apres];
                }
            }
            if (! $changements && $profil->exists && ! $profil->isDirty('notes')) {
                return [];
            }

            $profil->modifie_par = $directeur->id;
            $profil->save();

            if ($changements) {
                HistoriqueSalaire::create([
                    'user_id' => $employe->id,
                    'modifie_par' => $directeur->id,
                    'changements' => $changements,
                    'motif' => $motif,
                    'source' => $source,
                    'created_at' => now(),
                ]);

                $resume = $this->resume($changements);
                $this->journal->log('salaire.modifie', 'Grille salariale — '.$employe->name.' : '.$resume, null, $directeur, ['user_id' => $employe->id, 'source' => $source]);

                Notification::send(
                    User::role(Role::Comptable)->actifs()->get(),
                    new NotificationInterne(
                        'Grille salariale mise à jour',
                        'Le directeur a modifié le dossier salarial de '.$employe->name.' — '.$resume.'.',
                        route('compta.personnel.index', ['employe' => $employe->id]),
                        'info',
                        'salaire'
                    )
                );
            }

            return $changements;
        });
    }

    /** Résumé lisible des changements principaux (salaire et prime de garde d'abord). */
    public function resume(array $changements): string
    {
        $parties = [];
        foreach ($changements as $champ => [$avant, $apres]) {
            $parties[] = mb_strtolower(ProfilSalarial::CHAMPS_HISTORISES[$champ] ?? $champ).' '.ProfilSalarial::formater($champ, $avant).' → '.ProfilSalarial::formater($champ, $apres);
        }

        return implode(', ', array_slice($parties, 0, 4)).(count($parties) > 4 ? '…' : '');
    }

    protected function normaliser(string $champ, mixed $v): mixed
    {
        if ($v === '' || $v === null) {
            return null;
        }

        return match ($champ) {
            'salaire_base', 'prime_garde_unitaire' => round((float) $v, 2),
            'inclus_paie' => (bool) $v,
            'annees_experience', 'temps_travail' => (int) $v,
            'date_embauche' => Carbon::parse($v)->toDateString(),
            default => trim((string) $v),
        };
    }
}
