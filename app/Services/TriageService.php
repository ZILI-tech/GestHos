<?php

namespace App\Services;

use App\Enums\Gravite;
use App\Models\Bloc;
use App\Models\Dossier;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Moteur de triage assisté (cahier des charges §5.2).
 *
 * Aide à la décision uniquement : il analyse le texte des symptômes déclarés,
 * calcule un score de gravité (0-100) et suggère le bloc optimal en tenant compte
 * de la disponibilité réelle (occupation, médecins en garde). Le secrétariat
 * valide ou ajuste toujours la suggestion ; la responsabilité médicale reste au médecin.
 */
class TriageService
{
    /**
     * Mots-clés de gravité : poids ajouté au score lorsque le terme apparaît.
     * Les termes sont comparés sans accents ni casse.
     */
    protected const GRAVITE_MOTS = [
        // Urgences vitales
        'inconscient' => 45, 'inconscience' => 45, 'coma' => 50, 'convulsion' => 40, 'crise convulsive' => 40,
        'arret cardiaque' => 60, 'douleur thoracique' => 35, 'douleur poitrine' => 35, 'oppression thoracique' => 30,
        'difficulte respiratoire' => 35, 'difficultes respiratoires' => 35, 'etouffe' => 35, 'ne respire' => 45,
        'essoufflement' => 20, 'hemorragie' => 40, 'saigne beaucoup' => 35, 'saignement abondant' => 35,
        'accident' => 25, 'fracture' => 25, 'traumatisme' => 25, 'chute' => 12, 'brulure' => 20,
        'paralysie' => 35, 'avc' => 45, 'bouche tordue' => 30, 'perte de connaissance' => 35, 'evanoui' => 25,
        'empoisonnement' => 35, 'intoxication' => 30, 'overdose' => 40, 'morsure de serpent' => 40,
        // Signes de sévérité
        'fievre elevee' => 20, 'forte fievre' => 20, '40' => 8, '39' => 6, 'frissons' => 8,
        'vomissement' => 10, 'vomit' => 10, 'vomissements' => 12, 'diarrhee' => 8, 'deshydratation' => 20,
        'sang' => 15, 'crache du sang' => 30, 'urine sang' => 20, 'selles noires' => 20,
        'douleur intense' => 20, 'douleur insupportable' => 25, 'douleur violente' => 22, 'insupportable' => 15,
        'depuis plusieurs jours' => 5, 'depuis une semaine' => 8, 'aggrave' => 10, 'empire' => 10,
        'enceinte' => 15, 'grossesse' => 12, 'contractions' => 25, 'perte des eaux' => 30, 'accouchement' => 35,
        'bebe' => 10, 'nourrisson' => 15, 'enfant' => 8, 'personne agee' => 8,
        'confusion' => 15, 'desorient' => 15, 'raideur de la nuque' => 30, 'raideur nuque' => 30,
        'gonflement' => 8, 'oedeme' => 10, 'allergie' => 12, 'gorge enflee' => 25, 'urticaire' => 8,
        'palpitations' => 12, 'malaise' => 12, 'vertige' => 8, 'vertiges' => 8, 'faiblesse' => 8,
        // Signes légers
        'toux' => 4, 'rhume' => 2, 'nez qui coule' => 2, 'mal de gorge' => 3, 'mal de tete' => 5, 'maux de tete' => 5,
        'fatigue' => 4, 'courbatures' => 3, 'demangeaison' => 3, 'legere' => -5, 'leger' => -5, 'supportable' => -8,
        'controle' => -10, 'renouvellement' => -10, 'certificat' => -15, 'visite de routine' => -15, 'suivi' => -5,
    ];

    /**
     * Mots-clés d'orientation : type de bloc → termes.
     */
    protected const BLOC_MOTS = [
        'urgences' => ['inconscient', 'coma', 'convulsion', 'arret cardiaque', 'hemorragie', 'saigne', 'accident', 'traumatisme',
            'fracture', 'brulure', 'empoisonnement', 'intoxication', 'overdose', 'morsure', 'ne respire', 'etouffe', 'avc',
            'paralysie', 'perte de connaissance', 'evanoui', 'douleur insupportable', 'douleur violente', 'urgence', 'grave'],
        'cardiologie' => ['coeur', 'cardiaque', 'douleur thoracique', 'douleur poitrine', 'oppression', 'palpitations',
            'tension', 'hypertension', 'essoufflement', 'oedeme', 'jambes gonflees', 'infarctus'],
        'pediatrie' => ['bebe', 'nourrisson', 'enfant', 'mon fils', 'ma fille', 'ans', 'mois', 'vaccin', 'ecolier'],
        'maternite' => ['enceinte', 'grossesse', 'contractions', 'perte des eaux', 'accouchement', 'regles', 'saignement vaginal',
            'fausse couche', 'allaitement', 'post-partum', 'gynec'],
        'pneumologie' => ['toux', 'respir', 'asthme', 'crache', 'poumon', 'bronchite', 'essouffl', 'tuberculose'],
        'gastro' => ['ventre', 'abdomen', 'abdominale', 'vomi', 'diarrhee', 'estomac', 'constipation', 'selles', 'nausee',
            'digestion', 'foie', 'jaunisse'],
        'neurologie' => ['tete', 'migraine', 'cephalee', 'vertige', 'convulsion', 'paralysie', 'engourdissement', 'confusion',
            'desorient', 'raideur de la nuque', 'trouble de la vision', 'memoire'],
        'traumatologie' => ['fracture', 'entorse', 'chute', 'os', 'genou', 'cheville', 'epaule', 'dos', 'lombaire', 'articulation',
            'accident', 'plaie', 'blessure'],
        'infectiologie' => ['fievre', 'paludisme', 'palu', 'frissons', 'infection', 'typhoide', 'cholera', 'sueurs', 'eruption'],
        'dermatologie' => ['peau', 'eruption', 'bouton', 'demangeaison', 'urticaire', 'eczema', 'plaque', 'tache'],
        'ophtalmologie' => ['oeil', 'yeux', 'vision', 'vue', 'conjonctivite'],
        'orl' => ['oreille', 'gorge', 'nez', 'sinus', 'otite', 'angine', 'audition'],
        'medecine_generale' => ['fatigue', 'controle', 'certificat', 'renouvellement', 'suivi', 'bilan', 'malaise', 'courbatures', 'rhume'],
    ];

    /**
     * Analyse un dossier : renvoie score, gravité, bloc suggéré et justification.
     *
     * @return array{score:int, gravite:Gravite, gravite_humaine:?Gravite, gravite_orientation:Gravite, bloc:?Bloc, justification:string, termes:array, scores_blocs:array}
     */
    public function analyser(Dossier $dossier): array
    {
        $dossier->loadMissing('symptomes', 'patient');
        $texte = $this->normaliser($dossier->symptomesTexte().' '.$dossier->motif_admission);

        // 1. Score de gravité
        $score = 10; // base
        $termes = [];
        foreach (self::GRAVITE_MOTS as $mot => $poids) {
            if (str_contains($texte, $this->normaliser($mot))) {
                $score += $poids;
                if ($poids >= 8) {
                    $termes[] = $mot;
                }
            }
        }

        // Gravité auto-déclarée par le patient : ajustement
        $score += match ($dossier->gravite_declaree) {
            Gravite::Critique => 25,
            Gravite::Elevee => 15,
            Gravite::Moyenne => 5,
            default => 0,
        };

        // Facteurs patient : âge extrême
        $age = $dossier->patient?->age();
        if ($age !== null && ($age < 5 || $age >= 70)) {
            $score += 10;
            $termes[] = $age < 5 ? 'jeune enfant' : 'personne âgée';
        }

        // Mode d'admission urgence imposé par le secrétariat
        if ($dossier->mode_admission === 'urgence') {
            $score += 30;
            $termes[] = 'protocole urgence';
        }

        $score = max(0, min(100, $score));
        $gravite = Gravite::fromScore($score);

        // Gravité choisie par un humain (secrétariat à l'accueil, ou patient en ligne) : elle sert de
        // plancher pour l'orientation — un patient n'est jamais orienté comme moins grave que ce qui a été choisi.
        $graviteHumaine = $dossier->gravite_retenue ?? $dossier->gravite_declaree;
        $graviteOrientation = ($graviteHumaine && $graviteHumaine->weight() > $gravite->weight()) ? $graviteHumaine : $gravite;

        // 2. Orientation : score par type de bloc
        $scoresTypes = [];
        foreach (self::BLOC_MOTS as $type => $mots) {
            $s = 0;
            foreach ($mots as $m) {
                if (str_contains($texte, $this->normaliser($m))) {
                    $s += 10;
                }
            }
            if ($s > 0) {
                $scoresTypes[$type] = $s;
            }
        }
        if ($graviteOrientation === Gravite::Critique) {
            $scoresTypes['urgences'] = ($scoresTypes['urgences'] ?? 0) + 40;
        } elseif ($graviteOrientation === Gravite::Elevee) {
            $scoresTypes['urgences'] = ($scoresTypes['urgences'] ?? 0) + 15;
        }
        if ($age !== null && $age < 15) {
            $scoresTypes['pediatrie'] = ($scoresTypes['pediatrie'] ?? 0) + 25;
        }
        if (empty($scoresTypes)) {
            $scoresTypes['medecine_generale'] = 10;
        }

        // 3. Disponibilité réelle des blocs actifs
        $blocs = Bloc::where('actif', true)->get();
        $classement = $this->classerBlocs($blocs, $scoresTypes, $graviteOrientation);
        $meilleur = $classement->first();
        $bloc = $meilleur['bloc'] ?? null;

        // 4. Justification lisible
        $justification = $this->justifier($score, $gravite, $termes, $meilleur, $classement, $graviteHumaine);

        return [
            'score' => $score,
            'gravite' => $gravite,
            'gravite_humaine' => $graviteHumaine,
            'gravite_orientation' => $graviteOrientation,
            'bloc' => $bloc,
            'justification' => $justification,
            'termes' => array_values(array_unique($termes)),
            'scores_blocs' => $classement->map(fn ($c) => [
                'bloc' => $c['bloc']->nom,
                'score' => $c['score'],
                'occupation' => $c['occupation'],
                'medecins' => $c['medecins'],
            ])->values()->all(),
        ];
    }

    /** Applique le résultat de l'analyse au dossier (sans le sauvegarder). */
    public function appliquer(Dossier $dossier): array
    {
        $r = $this->analyser($dossier);
        $dossier->gravite_ia = $r['gravite'];
        $dossier->score_ia = $r['score'];
        $dossier->bloc_suggere_id = $r['bloc']?->id;
        $dossier->justification_ia = $r['justification'];

        return $r;
    }

    /**
     * Classe les blocs par pertinence : affinité clinique + disponibilité.
     */
    protected function classerBlocs(Collection $blocs, array $scoresTypes, Gravite $gravite): Collection
    {
        $saturation = (int) config('gesthos.bloc_saturation', 90);

        return $blocs->map(function (Bloc $bloc) use ($scoresTypes, $gravite, $saturation) {
            $affinite = $scoresTypes[$bloc->type] ?? 0;
            // "general" / "medecine_generale" accueille tout le monde avec une affinité de repli
            if (in_array($bloc->type, ['general', 'medecine_generale'], true)) {
                $affinite = max($affinite, 8);
            }
            $occupation = $bloc->tauxOccupation();
            $medecins = $bloc->medecinsActifs();
            $totalMedecins = $bloc->medecins()->count();

            $score = $affinite;
            // Pénalité d'occupation progressive
            $score -= (int) round($occupation / 10);
            if ($occupation >= $saturation) {
                $score -= 20;
            }
            // Bonus si des médecins sont présents en garde, pénalité si aucun médecin affecté
            if ($medecins > 0) {
                $score += 5;
            } elseif ($totalMedecins === 0) {
                $score -= 15;
            }
            // Un patient critique va aux urgences même saturées
            if ($gravite === Gravite::Critique && $bloc->type === 'urgences') {
                $score += 30;
            }

            return compact('bloc', 'score', 'affinite', 'occupation', 'medecins');
        })->sortByDesc('score')->values();
    }

    protected function justifier(int $score, Gravite $gravite, array $termes, ?array $meilleur, Collection $classement, ?Gravite $graviteHumaine = null): string
    {
        $parts = [];
        $parts[] = sprintf('Score de gravité %d/100 → estimation IA : %s.', $score, $gravite->label());
        if ($graviteHumaine && $graviteHumaine !== $gravite) {
            $parts[] = sprintf('Gravité choisie à l\'accueil : %s%s.', $graviteHumaine->label(),
                $graviteHumaine->weight() > $gravite->weight() ? ' (prise en compte pour l\'orientation)' : '');
        }
        if ($termes) {
            $parts[] = 'Signes relevés : '.implode(', ', array_slice(array_unique($termes), 0, 6)).'.';
        } else {
            $parts[] = 'Aucun signe d\'alerte majeur détecté dans la description.';
        }
        if ($meilleur) {
            $b = $meilleur['bloc'];
            $parts[] = sprintf(
                'Bloc suggéré : %s (occupation %d%%, %d médecin(s) en garde).',
                $b->nom, $meilleur['occupation'], $meilleur['medecins']
            );
            $second = $classement->get(1);
            if ($second && $second['score'] > 0) {
                $parts[] = sprintf('Alternative : %s.', $second['bloc']->nom);
            }
        }
        $parts[] = 'Suggestion à valider par le secrétariat.';

        return implode(' ', $parts);
    }

    protected function normaliser(string $s): string
    {
        return Str::lower(Str::ascii($s));
    }
}
