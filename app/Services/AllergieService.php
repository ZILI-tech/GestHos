<?php

namespace App\Services;

use App\Models\MedicamentStock;
use Illuminate\Support\Str;

/**
 * Contrôle des allergies médicamenteuses.
 *
 * Les allergies du patient sont du texte libre (« pénicilline ; sulfamides », « allergie à l'aspirine »). Chaque
 * allergie est comparée au médicament prescrit ou vendu :
 *  - même molécule : « paracétamol » ↔ Paracétamol 500 mg (danger) ;
 *  - même famille : « pénicilline » ↔ Amoxicilline, Ampicilline, Augmentin… (danger) ;
 *  - allergie croisée possible : « pénicilline » ↔ Ceftriaxone (céphalosporine) (précaution).
 * La comparaison ignore les accents, la casse et le pluriel, et se fait mot à mot (« sulfa » ne touche pas le sulfate).
 */
class AllergieService
{
    /**
     * Familles de médicaments : termes qui désignent la famille dans une allergie déclarée, molécules (DCI et noms de
     * marque courants) et préfixes de DCI propres à la famille.
     */
    public const FAMILLES = [
        'penicillines' => [
            'libelle' => 'pénicillines',
            'termes' => ['penicilline', 'betalactamine', 'beta lactamine'],
            'molecules' => ['penicilline', 'amoxicilline', 'ampicilline', 'bacampicilline', 'pivampicilline', 'cloxacilline', 'oxacilline',
                'flucloxacilline', 'dicloxacilline', 'benzylpenicilline', 'phenoxymethylpenicilline', 'extencilline', 'benzathine',
                'piperacilline', 'ticarcilline', 'mecillinam', 'pivmecillinam', 'temocilline', 'augmentin', 'clamoxyl', 'totapen',
                'orbenine', 'oracilline', 'bristopen', 'tazocilline', 'claventin'],
        ],
        'cephalosporines' => [
            'libelle' => 'céphalosporines',
            'termes' => ['cephalosporine', 'cefalosporine', 'betalactamine', 'beta lactamine'],
            'molecules' => ['rocephine', 'oroken', 'zinnat', 'keforal', 'claforan', 'fortum', 'axepim', 'orelox', 'cefacidal'],
            'prefixes' => ['cef', 'ceph'],
        ],
        'carbapenemes' => [
            'libelle' => 'carbapénèmes',
            'termes' => ['carbapeneme', 'betalactamine', 'beta lactamine'],
            'molecules' => ['imipenem', 'meropenem', 'ertapenem', 'doripenem', 'tienam', 'meronem', 'invanz'],
        ],
        'sulfamides' => [
            'libelle' => 'sulfamides antibactériens',
            'termes' => ['sulfamide', 'sulfonamide', 'sulfa'],
            'molecules' => ['sulfamethoxazole', 'cotrimoxazole', 'co trimoxazole', 'sulfadiazine', 'sulfadoxine', 'sulfasalazine',
                'sulfaguanidine', 'sulfacetamide', 'sulfamethoxypyridazine', 'bactrim', 'eusaprim', 'fansidar', 'salazopyrine'],
        ],
        'ains' => [
            'libelle' => 'anti-inflammatoires (AINS, aspirine)',
            'termes' => ['ains', 'anti inflammatoire', 'antiinflammatoire', 'anti inflammatoire non steroidien'],
            'molecules' => ['ibuprofene', 'ketoprofene', 'dexketoprofene', 'diclofenac', 'aceclofenac', 'naproxene', 'piroxicam', 'meloxicam',
                'tenoxicam', 'indometacine', 'acide mefenamique', 'acide niflumique', 'flurbiprofene', 'nimesulide', 'celecoxib',
                'etoricoxib', 'ketorolac', 'phenylbutazone', 'acide acetylsalicylique', 'aspirine', 'aspegic', 'kardegic', 'voltarene',
                'profenid', 'brufen', 'advil', 'nurofen', 'feldene', 'mobic', 'ponstyl', 'apranax', 'celebrex', 'indocid'],
        ],
        'quinolones' => [
            'libelle' => 'quinolones',
            'termes' => ['quinolone', 'fluoroquinolone'],
            'molecules' => ['ciprofloxacine', 'ofloxacine', 'levofloxacine', 'norfloxacine', 'moxifloxacine', 'pefloxacine', 'lomefloxacine',
                'acide nalidixique', 'ciflox', 'oflocet', 'tavanic', 'noroxine', 'izilox', 'peflacine'],
        ],
        'macrolides' => [
            'libelle' => 'macrolides',
            'termes' => ['macrolide'],
            'molecules' => ['erythromycine', 'azithromycine', 'clarithromycine', 'roxithromycine', 'spiramycine', 'josamycine', 'zithromax',
                'zeclar', 'rulid', 'rovamycine', 'josacine'],
        ],
        'tetracyclines' => [
            'libelle' => 'tétracyclines',
            'termes' => ['tetracycline', 'cycline'],
            'molecules' => ['doxycycline', 'tetracycline', 'minocycline', 'oxytetracycline', 'lymecycline', 'vibramycine', 'tolexine'],
        ],
        'aminosides' => [
            'libelle' => 'aminosides',
            'termes' => ['aminoside', 'aminoglycoside'],
            'molecules' => ['gentamicine', 'amikacine', 'streptomycine', 'tobramycine', 'kanamycine', 'neomycine', 'netilmicine', 'gentalline'],
        ],
        'nitroimidazoles' => [
            'libelle' => 'nitro-imidazolés',
            'termes' => ['nitroimidazole', 'nitro imidazole'],
            'molecules' => ['metronidazole', 'tinidazole', 'secnidazole', 'ornidazole', 'flagyl'],
        ],
        'artemisinine' => [
            'libelle' => 'dérivés de l\'artémisinine',
            'termes' => ['artemisinine'],
            'molecules' => ['artemether', 'artesunate', 'dihydroartemisinine', 'artemisinine', 'arteether', 'coartem', 'artequin'],
        ],
        'opioides' => [
            'libelle' => 'morphiniques (opioïdes)',
            'termes' => ['opioide', 'opiace', 'morphinique'],
            'molecules' => ['morphine', 'codeine', 'dihydrocodeine', 'tramadol', 'pethidine', 'fentanyl', 'oxycodone', 'hydromorphone',
                'nalbuphine', 'buprenorphine', 'topalgic', 'contramal'],
        ],
        'anesthesiques_locaux' => [
            'libelle' => 'anesthésiques locaux',
            'termes' => ['anesthesique local', 'anesthesique locaux', 'anesthesie locale'],
            'molecules' => ['lidocaine', 'xylocaine', 'bupivacaine', 'mepivacaine', 'ropivacaine', 'articaine', 'prilocaine'],
        ],
        'paracetamol' => [
            'libelle' => 'paracétamol',
            'meme_molecule' => true,
            'termes' => ['paracetamol', 'acetaminophene'],
            'molecules' => ['paracetamol', 'acetaminophene', 'doliprane', 'efferalgan', 'dafalgan', 'panadol', 'perfalgan'],
        ],
        'iode' => [
            'libelle' => 'produits iodés',
            'termes' => ['iode', 'produit iode'],
            'molecules' => ['povidone iodee', 'polyvidone iodee', 'betadine', 'lugol'],
        ],
    ];

    /** Allergies croisées possibles (précaution) : famille de l'allergie déclarée → familles du médicament. */
    public const CROISEES = [
        'penicillines' => ['cephalosporines', 'carbapenemes'],
        'cephalosporines' => ['penicillines', 'carbapenemes'],
        'carbapenemes' => ['penicillines', 'cephalosporines'],
    ];

    /** Mots sans valeur dans une allergie déclarée (« allergie à la … », « intolérance aux … »). */
    protected const MOTS_VIDES = ['allergie', 'allergique', 'allergies', 'intolerance', 'intolerant', 'intolerante', 'reaction', 'a', 'au', 'aux',
        'la', 'le', 'les', 'l', 'de', 'des', 'du', 'd', 'un', 'une', 'et', 'ou', 'connue', 'connu', 'medicamenteuse', 'medicament', 'medicaments'];

    /** Mots trop généraux pour désigner à eux seuls une molécule (formes, sels, unités…). */
    protected const GENERIQUES = ['acide', 'vitamine', 'sodium', 'sodique', 'potassium', 'potassique', 'calcium', 'calcique', 'magnesium',
        'chlorure', 'sulfate', 'phosphate', 'carbonate', 'chlorhydrate', 'citrate', 'gluconate', 'comprime', 'gelule', 'sirop', 'injectable',
        'injection', 'solution', 'buvable', 'pommade', 'creme', 'suppositoire', 'ampoule', 'flacon', 'sachet', 'poudre', 'collyre', 'goutte',
        'forte', 'enfant', 'adulte', 'nourrisson', 'dispersible', 'effervescent', 'orale', 'cutanee', 'retard', 'perfusion', 'serum', 'glucose',
        'sucre', 'aliment', 'alimentaire', 'cutane', 'oedeme', 'urticaire', 'choc', 'eruption', 'bouton', 'grave', 'severe', 'legere'];

    /** Réponses qui signifient « pas d'allergie ». */
    protected const AUCUNE = ['aucune', 'aucun', 'rien', 'neant', 'non', 'ras', 'pas', 'nil', 'na', 'sans'];

    /**
     * Alertes pour une liste de médicaments.
     *
     * @param  iterable<MedicamentStock|string>  $medicaments
     * @return list<array{niveau:string, type:string, allergie:string, medicament:string, famille:?string, message:string}>
     */
    public function conflits(?string $allergies, iterable $medicaments): array
    {
        $alertes = [];
        foreach ($medicaments as $m) {
            foreach ($this->pourMedicament($allergies, $m) as $a) {
                $alertes[$a['message']] = $a;
            }
        }

        return array_values($alertes);
    }

    /**
     * Alertes pour un médicament : la plus forte par allergie déclarée (molécule › famille › allergie croisée).
     *
     * @return list<array{niveau:string, type:string, allergie:string, medicament:string, famille:?string, message:string}>
     */
    public function pourMedicament(?string $allergies, MedicamentStock|string $medicament): array
    {
        $libelle = $medicament instanceof MedicamentStock ? $medicament->libelle() : $medicament;
        $nom = $medicament instanceof MedicamentStock ? $medicament->nom_molecule : $medicament;
        $mots = $this->mots($nom);
        if ($mots === []) {
            return [];
        }
        $famillesMedicament = $this->famillesDe($mots);

        $alertes = [];
        foreach ($this->allergies($allergies) as [$texte, $motsAllergie]) {
            $famillesAllergie = $this->famillesDe($motsAllergie, true);

            if ($this->contient($mots, $motsAllergie) || $this->motCommun($mots, $motsAllergie)) {
                $alertes[] = $this->alerte('danger', 'molecule', $texte, $libelle, null,
                    'Allergie déclarée « '.$texte.' » : '.$libelle.' contient cette molécule.');

                continue;
            }
            $communes = array_values(array_intersect($famillesAllergie, $famillesMedicament));
            if ($communes !== []) {
                $f = self::FAMILLES[$communes[0]];
                $alertes[] = ($f['meme_molecule'] ?? false)
                    ? $this->alerte('danger', 'molecule', $texte, $libelle, $f['libelle'],
                        'Allergie déclarée « '.$texte.' » : '.$libelle.' contient la même molécule ('.$f['libelle'].').')
                    : $this->alerte('danger', 'famille', $texte, $libelle, $f['libelle'],
                        'Allergie déclarée « '.$texte.' » : '.$libelle.' appartient à la même famille ('.$f['libelle'].').');

                continue;
            }
            foreach ($famillesAllergie as $fa) {
                $croisees = array_values(array_intersect(self::CROISEES[$fa] ?? [], $famillesMedicament));
                if ($croisees !== []) {
                    $famille = self::FAMILLES[$croisees[0]]['libelle'];
                    $alertes[] = $this->alerte('warning', 'croisee', $texte, $libelle, $famille,
                        'Allergie déclarée « '.$texte.' » : allergie croisée possible avec '.$libelle.' ('.$famille.'). Prescrire avec prudence.');

                    break;
                }
            }
        }

        return $alertes;
    }

    /** Messages des alertes, pour un affichage ou une erreur de formulaire. */
    public static function messages(array $alertes): array
    {
        return array_values(array_unique(array_map(fn ($a) => $a['message'], $alertes)));
    }

    // ------------------------------------------------------------------ Outils

    /**
     * Allergies déclarées, découpées (virgule, point-virgule, retour à la ligne, « et ») et normalisées.
     *
     * @return list<array{0:string, 1:list<string>}> [texte affiché, mots normalisés]
     */
    public function allergies(?string $texte): array
    {
        if (blank($texte)) {
            return [];
        }
        $resultat = [];
        foreach (preg_split('/[,;\n\/+]+|\s+et\s+|\s+ou\s+/iu', (string) $texte) as $morceau) {
            $morceau = trim($morceau, " \t\r.:-");
            $mots = array_values(array_filter($this->mots($morceau), fn ($m) => ! in_array($m, self::MOTS_VIDES, true)));
            if ($mots === [] || in_array($mots[0], self::AUCUNE, true) || mb_strlen(implode('', $mots)) < 3) {
                continue;
            }
            $resultat[] = [$morceau, $mots];
        }

        return $resultat;
    }

    /** Mots normalisés : minuscules, sans accents ni ponctuation, au singulier. */
    public function mots(?string $texte): array
    {
        $t = Str::lower(Str::ascii((string) $texte));
        $t = preg_replace('/[^a-z0-9]+/', ' ', $t);

        return array_values(array_map(fn ($m) => $this->singulier($m), array_filter(explode(' ', trim($t)), fn ($m) => $m !== '')));
    }

    protected function singulier(string $mot): string
    {
        if (mb_strlen($mot) > 4 && str_ends_with($mot, 'aux')) {
            return substr($mot, 0, -3).'al';
        }
        if (mb_strlen($mot) > 4 && str_ends_with($mot, 's') && ! str_ends_with($mot, 'ss')) {
            return substr($mot, 0, -1);
        }

        return $mot;
    }

    /**
     * Familles reconnues dans une suite de mots (molécules, préfixes de DCI et, pour une allergie déclarée, les termes
     * qui désignent la famille elle-même).
     *
     * @return list<string>
     */
    protected function famillesDe(array $mots, bool $avecTermes = false): array
    {
        $familles = [];
        foreach ($this->famillesNormalisees() as $cle => $f) {
            $expressions = $avecTermes ? array_merge($f['molecules'], $f['termes']) : $f['molecules'];
            foreach ($expressions as $e) {
                if ($this->contient($mots, $e)) {
                    $familles[] = $cle;

                    continue 2;
                }
            }
            foreach ($f['prefixes'] ?? [] as $prefixe) {
                foreach ($mots as $m) {
                    if (strlen($m) >= 6 && str_starts_with($m, $prefixe)) {
                        $familles[] = $cle;

                        continue 3;
                    }
                }
            }
        }

        return $familles;
    }

    /** Molécules et termes des familles, déjà découpés en mots normalisés (calculé une fois). */
    protected function famillesNormalisees(): array
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            foreach (self::FAMILLES as $cle => $f) {
                $cache[$cle] = [
                    'molecules' => array_map(fn ($e) => $this->mots($e), $f['molecules']),
                    'termes' => array_map(fn ($e) => $this->mots($e), $f['termes']),
                    'prefixes' => $f['prefixes'] ?? [],
                ];
            }
        }

        return $cache;
    }

    /** Un mot significatif (nom de molécule, au moins 5 lettres) commun au médicament et à l'allergie ? */
    protected function motCommun(array $motsMedicament, array $motsAllergie): bool
    {
        $significatifs = fn (array $mots) => array_filter($mots, fn ($m) => strlen($m) >= 5 && ! ctype_digit($m)
            && ! in_array($m, self::GENERIQUES, true) && ! in_array($m, self::MOTS_VIDES, true));

        return array_intersect($significatifs($motsMedicament), $significatifs($motsAllergie)) !== [];
    }

    /** La suite de mots $aiguille figure-t-elle telle quelle (mots consécutifs) dans $meule ? */
    protected function contient(array $meule, array $aiguille): bool
    {
        $n = count($aiguille);
        if ($n === 0 || $n > count($meule)) {
            return false;
        }
        for ($i = 0; $i + $n <= count($meule); $i++) {
            if (array_slice($meule, $i, $n) === $aiguille) {
                return true;
            }
        }

        return false;
    }

    protected function alerte(string $niveau, string $type, string $allergie, string $medicament, ?string $famille, string $message): array
    {
        return compact('niveau', 'type', 'allergie', 'medicament', 'famille', 'message');
    }
}
