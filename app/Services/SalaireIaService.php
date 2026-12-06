<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\ProfilSalarial;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Assistant IA de suggestion de salaire (aide à la décision du Directeur, qui reste seul décideur).
 *
 * Le modèle est local et explicable — aucune donnée salariale ne quitte l'établissement :
 *  1. estimation référentielle : salaire de référence de la fonction ajusté selon le niveau d'études,
 *     les diplômes, l'expérience dans le métier, l'ancienneté, les responsabilités, le statut et le temps de travail ;
 *  2. apprentissage de la politique salariale de l'établissement : l'estimation est recalée sur les salaires
 *     que le Directeur a déjà fixés pour la même fonction (médiane des écarts, pondérée par le nombre de comparables).
 */
class SalaireIaService
{
    /**
     * @param  array  $p  paramètres saisis (niveau_etude, diplomes, statut_emploi, annees_experience, date_embauche, responsabilite, temps_travail)
     * @return array{montant:int, min:int, max:int, reference:int, estimation_referentielle:int, prime_garde:int,
     *               details:array<int, array{libelle:string, detail:string, effet:string}>, confiance:string,
     *               comparables:int, collegues:?array{min:int, mediane:int, max:int}, salaire_actuel:?int, explication:string}
     */
    public function suggerer(User $employe, array $p): array
    {
        $cfg = config('gesthos.paie');
        $role = $this->role($employe);
        ['montant' => $estimation, 'details' => $details] = $this->estimationReferentielle($role, $p, true);

        // 2. Calage sur les salaires déjà fixés dans l'établissement pour la même fonction
        $collegues = $this->collegues($employe, $role);
        $ratios = $collegues->map(function (ProfilSalarial $ps) use ($role) {
            $ref = $this->estimationReferentielle($role, $ps->only(array_keys(ProfilSalarial::CHAMPS_HISTORISES)))['montant'];

            return $ref > 0 ? (float) $ps->salaire_base / $ref : null;
        })->filter(fn ($r) => $r !== null && $r > 0.2 && $r < 5)->sort()->values();
        $n = $ratios->count();

        $montant = $estimation;
        if ($n > 0) {
            $mediane = $this->mediane($ratios);
            $poids = min(0.6, 0.15 + 0.15 * $n); // 1 comparable : 30 %, 2 : 45 %, 3 et plus : 60 %
            $facteur = max(0.6, min(1.6, 1 + ($mediane - 1) * $poids));
            if (abs($facteur - 1) >= 0.005) {
                $details[] = [
                    'libelle' => 'Politique salariale de l\'établissement',
                    'detail' => 'recalage sur '.$n.' salaire(s) déjà fixé(s) pour la fonction',
                    'effet' => $this->pourcentage($facteur - 1),
                ];
            }
            $montant *= $facteur;
        }

        $arrondi = max(1, (int) $cfg['arrondi']);
        $montant = (int) (round($montant / $arrondi) * $arrondi);
        $marge = $n >= 3 ? 0.05 : ($n >= 1 ? 0.08 : 0.12);

        $salaires = $collegues->pluck('salaire_base')->map(fn ($s) => (float) $s)->sort()->values();
        $actuel = $employe->profilSalarial && (float) $employe->profilSalarial->salaire_base > 0 ? (int) $employe->profilSalarial->salaire_base : null;

        return [
            'montant' => $montant,
            'min' => (int) (floor($montant * (1 - $marge) / $arrondi) * $arrondi),
            'max' => (int) (ceil($montant * (1 + $marge) / $arrondi) * $arrondi),
            'reference' => (int) ($cfg['reference_fonction'][$role] ?? 150000),
            'estimation_referentielle' => (int) round($estimation),
            'prime_garde' => $this->primeGardeSuggeree($collegues),
            'details' => $details,
            'confiance' => $n >= 3 ? 'élevée' : ($n >= 1 ? 'moyenne' : 'indicative'),
            'comparables' => $n,
            'collegues' => $salaires->isEmpty() ? null : [
                'min' => (int) $salaires->first(), 'mediane' => (int) $this->mediane($salaires), 'max' => (int) $salaires->last(),
            ],
            'salaire_actuel' => $actuel,
            'explication' => $this->explication($employe, $montant, $n, $actuel),
        ];
    }

    /**
     * Étape 1 : salaire de référence de la fonction ajusté selon la qualification.
     *
     * @return array{montant: float, details: array}
     */
    public function estimationReferentielle(string $role, array $p, bool $avecDetails = false): array
    {
        $cfg = config('gesthos.paie');
        $reference = (float) ($cfg['reference_fonction'][$role] ?? 150000);
        $details = [];
        if ($avecDetails) {
            $details[] = [
                'libelle' => 'Référence — '.(Role::tryFrom($role)?->label() ?? $role),
                'detail' => 'débutant, permanent, temps plein, niveau d\'études habituel du poste',
                'effet' => number_format($reference, 0, ',', ' ').' '.config('gesthos.devise'),
            ];
        }

        $coef = 1.0;

        // Niveau d'études par rapport au niveau habituel du poste
        $niveaux = array_keys(ProfilSalarial::NIVEAUX);
        $niveau = $p['niveau_etude'] ?? null;
        $habituel = $cfg['niveau_habituel'][$role] ?? 'bac';
        if ($niveau && in_array($niveau, $niveaux, true)) {
            $ecart = max(-3, min(3, array_search($niveau, $niveaux, true) - array_search($habituel, $niveaux, true)));
            if ($ecart !== 0) {
                $f = $ecart * (float) $cfg['pas_niveau_etude'];
                $coef += $f;
                $details[] = ['libelle' => 'Niveau d\'études : '.ProfilSalarial::NIVEAUX[$niveau],
                    'detail' => ($ecart > 0 ? $ecart.' niveau(x) au-dessus' : abs($ecart).' niveau(x) en dessous').' du niveau habituel ('.ProfilSalarial::NIVEAUX[$habituel].')',
                    'effet' => $this->pourcentage($f)];
            }
        }

        // Diplômes et certifications complémentaires
        $nbDiplomes = count(array_filter(array_map('trim', preg_split('/[,;\n]+/', (string) ($p['diplomes'] ?? '')))));
        if ($nbDiplomes > 1) {
            $f = min((float) $cfg['diplome_plafond'], ($nbDiplomes - 1) * (float) $cfg['diplome_pct']);
            $coef += $f;
            $details[] = ['libelle' => 'Diplômes / certifications', 'detail' => $nbDiplomes.' déclaré(s), '.($nbDiplomes - 1).' complémentaire(s)', 'effet' => $this->pourcentage($f)];
        }

        // Expérience dans le métier
        $exp = max(0, (int) ($p['annees_experience'] ?? 0));
        if ($exp > 0) {
            $f = min((float) $cfg['experience_plafond'], min($exp, 10) * (float) $cfg['experience_pct_10_ans'] + max(0, $exp - 10) * (float) $cfg['experience_pct_au_dela']);
            $coef += $f;
            $details[] = ['libelle' => 'Expérience dans le métier', 'detail' => $exp.' an(s)', 'effet' => $this->pourcentage($f)];
        }

        // Ancienneté dans l'établissement
        $anciennete = 0;
        if (! empty($p['date_embauche'])) {
            $anciennete = max(0, (int) floor(Carbon::parse($p['date_embauche'])->diffInYears(now())));
        }
        if ($anciennete > 0) {
            $f = min((float) $cfg['anciennete_plafond'], $anciennete * (float) $cfg['anciennete_pct']);
            $coef += $f;
            $details[] = ['libelle' => 'Ancienneté dans l\'établissement', 'detail' => $anciennete.' an(s)', 'effet' => $this->pourcentage($f)];
        }

        // Responsabilités
        $resp = $p['responsabilite'] ?? 'aucune';
        $f = (float) ($cfg['majoration_responsabilite'][$resp] ?? 0);
        if ($f > 0) {
            $coef += $f;
            $details[] = ['libelle' => 'Responsabilités', 'detail' => ProfilSalarial::RESPONSABILITES[$resp] ?? $resp, 'effet' => $this->pourcentage($f)];
        }

        $montant = $reference * max(0.3, $coef);

        // Statut d'emploi (coefficient multiplicateur)
        $statut = $p['statut_emploi'] ?? 'cdi';
        $c = (float) ($cfg['coef_statut'][$statut] ?? 1.0);
        if (abs($c - 1) > 0.001) {
            $montant *= $c;
            $details[] = ['libelle' => 'Statut', 'detail' => ProfilSalarial::STATUTS[$statut] ?? $statut, 'effet' => $this->pourcentage($c - 1)];
        }

        // Temps de travail
        $temps = max(10, min(100, (int) ($p['temps_travail'] ?? 100)));
        if ($temps < 100) {
            $montant *= $temps / 100;
            $details[] = ['libelle' => 'Temps de travail', 'detail' => $temps.' %', 'effet' => $this->pourcentage($temps / 100 - 1)];
        }

        return ['montant' => $montant, 'details' => $details];
    }

    protected function role(User $employe): string
    {
        return $employe->roleEnum()?->value ?? Role::Secretaire->value;
    }

    /** Collègues de même fonction dont le salaire a déjà été fixé par le Directeur. */
    protected function collegues(User $employe, string $role): Collection
    {
        return ProfilSalarial::query()
            ->where('user_id', '!=', $employe->id)
            ->where('salaire_base', '>', 0)
            ->whereHas('user', fn ($q) => $q->where('role', $role)->where('actif', true))
            ->get();
    }

    protected function primeGardeSuggeree(Collection $collegues): int
    {
        $primes = $collegues->pluck('prime_garde_unitaire')->map(fn ($v) => (float) $v)->filter(fn ($v) => $v > 0);

        return $primes->isEmpty()
            ? (int) config('gesthos.paie.prime_garde_defaut', 5000)
            : (int) (round($primes->avg() / 500) * 500);
    }

    protected function mediane(Collection $valeurs): float
    {
        $v = $valeurs->sort()->values();
        $n = $v->count();
        if ($n === 0) {
            return 0;
        }

        return $n % 2 ? (float) $v[intdiv($n, 2)] : ((float) $v[$n / 2 - 1] + (float) $v[$n / 2]) / 2;
    }

    protected function pourcentage(float $f): string
    {
        $v = round(abs($f) * 100, 1);
        $texte = fmod($v, 1.0) == 0.0 ? number_format($v, 0, ',', ' ') : number_format($v, 1, ',', ' ');

        return ($f >= 0 ? '+' : '−').$texte.' %';
    }

    protected function explication(User $employe, int $montant, int $comparables, ?int $actuel): string
    {
        $devise = config('gesthos.devise');
        $texte = 'Pour '.$employe->name.' ('.$employe->roleLabel().'), l\'IA suggère '.number_format($montant, 0, ',', ' ').' '.$devise.' par mois';
        $texte .= $comparables > 0
            ? ', en tenant compte de '.$comparables.' salaire(s) déjà fixé(s) pour la même fonction.'
            : '. Aucun salaire n\'est encore fixé pour cette fonction : la suggestion repose uniquement sur le référentiel.';
        if ($actuel) {
            $ecart = $montant - $actuel;
            $texte .= ' Salaire actuel : '.number_format($actuel, 0, ',', ' ').' '.$devise.' ('.($ecart >= 0 ? '+' : '−').number_format(abs($ecart), 0, ',', ' ').').';
        }

        return $texte.' Vous restez seul décideur.';
    }
}
