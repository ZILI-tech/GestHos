<?php

namespace App\Services;

use App\Models\CategorieHospitalisation;
use App\Models\Parametre;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Paramètres généraux modifiables par le Directeur (page « Tarifs & réglages »).
 *
 * Les valeurs enregistrées en base remplacent celles du fichier .env / config/gesthos.php au démarrage de chaque
 * requête : le reste de l'application continue de lire config('gesthos.…'). Supprimer une valeur (« Réinitialiser »)
 * revient à la valeur par défaut du fichier .env. Chaque changement est inscrit au journal d'activité.
 */
class ReglagesService
{
    /** Paramètres modifiables : libellé, type (texte | entier | montant), bornes, aide et groupe d'affichage. */
    public const PARAMETRES = [
        'tarif_consultation' => ['libelle' => 'Tarif de la consultation', 'type' => 'montant', 'min' => 0, 'max' => 10000000, 'groupe' => 'tarifs',
            'aide' => 'Facturé une fois par dossier, dès la prise en charge par un médecin.', 'env' => 'GESTHOS_TARIF_CONSULTATION'],
        'tarif_consultation_suivi' => ['libelle' => 'Tarif de la consultation de suivi (rendez-vous)', 'type' => 'montant', 'min' => 0, 'max' => 10000000, 'groupe' => 'tarifs',
            'aide' => 'Facturé à chaque rendez-vous honoré (patient reçu par le médecin). 0 = consultation de contrôle gratuite.', 'env' => 'GESTHOS_TARIF_CONSULTATION_SUIVI'],
        'hospitalisation_minimum_nuitees' => ['libelle' => 'Minimum facturé par hospitalisation', 'type' => 'entier', 'min' => 0, 'max' => 10, 'unite' => 'nuitée(s)', 'groupe' => 'hospitalisation',
            'aide' => 'Nombre de nuitées facturées au minimum, même si le patient ne passe pas la nuit (0 = aucun minimum).', 'env' => 'GESTHOS_HOSPITALISATION_MINIMUM_NUITEES'],
        'garde_heures_minimum' => ['libelle' => 'Minimum d\'heures pour une garde payée', 'type' => 'entier', 'min' => 0, 'max' => 24, 'unite' => 'heures', 'groupe' => 'paie',
            'aide' => 'Une journée de garde n\'est comptée (et payée) que si l\'employé a pointé au moins ce nombre d\'heures (arrivée → départ). 0 = toute journée pointée compte.', 'env' => 'GESTHOS_GARDE_HEURES_MINIMUM'],
        'devise' => ['libelle' => 'Devise', 'type' => 'texte', 'max' => 10, 'groupe' => 'general',
            'aide' => 'Affichée sur les factures, reçus, bulletins et tableaux de bord.', 'env' => 'GESTHOS_DEVISE'],
        'etablissement' => ['libelle' => 'Nom de l\'établissement', 'type' => 'texte', 'max' => 120, 'groupe' => 'general',
            'aide' => 'Affiché en pied de page et sur les documents imprimés.', 'env' => 'GESTHOS_ETABLISSEMENT'],
        'secretariat_acces_minutes' => ['libelle' => 'Accès du secrétariat à un dossier', 'type' => 'entier', 'min' => 5, 'max' => 720, 'unite' => 'minutes', 'groupe' => 'securite',
            'aide' => 'Durée pendant laquelle un dossier reste ouvert après la saisie du code d\'accès ou du PIN.', 'env' => 'GESTHOS_SECRETARIAT_ACCES_MINUTES'],
        'notifications_intervalle' => ['libelle' => 'Vérification des notifications', 'type' => 'entier', 'min' => 5, 'max' => 300, 'unite' => 'secondes', 'groupe' => 'securite',
            'aide' => 'Fréquence à laquelle chaque écran vérifie les nouvelles notifications (alerte et son).', 'env' => 'GESTHOS_NOTIFICATIONS_INTERVALLE'],
        'peremption_alerte_jours' => ['libelle' => 'Alerte de péremption', 'type' => 'entier', 'min' => 1, 'max' => 365, 'unite' => 'jours', 'groupe' => 'pharmacie',
            'aide' => 'La pharmacie est alertée pour les lots qui périment dans ce délai.'],
        'peremption_critique_jours' => ['libelle' => 'Péremption critique', 'type' => 'entier', 'min' => 1, 'max' => 180, 'unite' => 'jours', 'groupe' => 'pharmacie',
            'aide' => 'En deçà de ce délai, l\'alerte de péremption passe en orange.'],
        'bloc_saturation' => ['libelle' => 'Seuil de saturation d\'un bloc', 'type' => 'entier', 'min' => 50, 'max' => 100, 'unite' => '%', 'groupe' => 'triage',
            'aide' => 'Au-delà de ce taux d\'occupation, le triage évite de suggérer le bloc.'],
    ];

    public const GROUPES = [
        'tarifs' => 'Tarifs', 'hospitalisation' => 'Hospitalisation', 'general' => 'Établissement', 'securite' => 'Accès et notifications',
        'paie' => 'Paie & gardes', 'pharmacie' => 'Pharmacie', 'triage' => 'Triage',
    ];

    /** Valeurs du fichier .env / config avant application des réglages enregistrés. */
    protected static array $defauts = [];

    public function __construct(protected JournalService $journal) {}

    /** Applique les réglages enregistrés à la configuration (appelé au démarrage de l'application). */
    public function appliquer(): void
    {
        foreach (array_keys(self::PARAMETRES) as $cle) {
            if (! array_key_exists($cle, self::$defauts)) {
                self::$defauts[$cle] = config('gesthos.'.$cle);
            }
        }
        if (! array_key_exists('tarif_nuitee', self::$defauts)) {
            self::$defauts['tarif_nuitee'] = config('gesthos.tarif_nuitee');
        }

        try {
            $valeurs = Parametre::pluck('valeur', 'cle')->all();
            $tarifNuitee = CategorieHospitalisation::where('par_defaut', true)->value('tarif_nuitee');
        } catch (Throwable) {
            return; // base pas encore à jour (avant « php artisan migrate ») : on garde le fichier .env
        }

        foreach (self::PARAMETRES as $cle => $meta) {
            config(['gesthos.'.$cle => array_key_exists($cle, $valeurs) ? $this->convertir($valeurs[$cle], $meta) : self::$defauts[$cle]]);
        }
        // Le tarif de nuitée « standard » est celui de la catégorie d'hospitalisation par défaut
        config(['gesthos.tarif_nuitee' => $tarifNuitee !== null ? (int) round((float) $tarifNuitee) : self::$defauts['tarif_nuitee']]);
    }

    public function defaut(string $cle): mixed
    {
        return self::$defauts[$cle] ?? config('gesthos.'.$cle);
    }

    public function valeur(string $cle): mixed
    {
        return config('gesthos.'.$cle);
    }

    /** Liste prête pour l'affichage : valeur appliquée, valeur par défaut, dernière modification. */
    public function liste(): array
    {
        $enregistres = Parametre::with('auteur')->get()->keyBy('cle');
        $liste = [];
        foreach (self::PARAMETRES as $cle => $meta) {
            $p = $enregistres->get($cle);
            $liste[$cle] = $meta + [
                'cle' => $cle,
                'valeur' => $this->valeur($cle),
                'defaut' => $this->defaut($cle),
                'personnalise' => (bool) $p,
                'modifie_le' => $p?->updated_at,
                'modifie_par' => $p?->auteur?->name,
            ];
        }

        return $liste;
    }

    /** Règles de validation Laravel pour les paramètres envoyés. */
    public function regles(array $cles): array
    {
        $regles = [];
        foreach ($cles as $cle) {
            $m = self::PARAMETRES[$cle] ?? null;
            if (! $m) {
                continue;
            }
            $regles['parametres.'.$cle] = match ($m['type']) {
                'texte' => ['required', 'string', 'max:'.$m['max']],
                default => ['required', 'integer', 'min:'.$m['min'], 'max:'.$m['max']],
            };
        }

        return $regles;
    }

    /**
     * Enregistre les paramètres modifiés. Ne crée une ligne que si la valeur diffère de la valeur appliquée.
     *
     * @return array<string, array{avant:mixed, apres:mixed}> changements effectués
     */
    public function modifier(array $valeurs, User $par): array
    {
        $changements = [];
        DB::transaction(function () use ($valeurs, $par, &$changements) {
            foreach ($valeurs as $cle => $brut) {
                $meta = self::PARAMETRES[$cle] ?? null;
                if (! $meta) {
                    continue;
                }
                $nouvelle = $this->convertir($brut, $meta);
                $avant = $this->valeur($cle);
                if ((string) $nouvelle === (string) $avant) {
                    continue;
                }
                Parametre::updateOrCreate(['cle' => $cle], ['valeur' => (string) $nouvelle, 'updated_by' => $par->id]);
                config(['gesthos.'.$cle => $nouvelle]);
                $changements[$cle] = ['avant' => $avant, 'apres' => $nouvelle];
                $this->journal->log('reglages.parametre', sprintf('Réglage « %s » : %s → %s', $meta['libelle'], $this->formater($avant, $meta), $this->formater($nouvelle, $meta)), null, $par, ['cle' => $cle]);
            }
        });

        return $changements;
    }

    /** Supprime la valeur enregistrée : la valeur par défaut du fichier .env s'applique de nouveau. */
    public function reinitialiser(string $cle, User $par): bool
    {
        $meta = self::PARAMETRES[$cle] ?? null;
        $p = $meta ? Parametre::where('cle', $cle)->first() : null;
        if (! $p) {
            return false;
        }
        $avant = $this->valeur($cle);
        $p->delete();
        config(['gesthos.'.$cle => $this->defaut($cle)]);
        $this->journal->log('reglages.parametre', sprintf('Réglage « %s » réinitialisé : %s → %s (valeur par défaut)', $meta['libelle'], $this->formater($avant, $meta), $this->formater($this->defaut($cle), $meta)), null, $par, ['cle' => $cle]);

        return true;
    }

    public function formater(mixed $valeur, array $meta): string
    {
        return match ($meta['type']) {
            'montant' => number_format((float) $valeur, 0, ',', ' ').' '.config('gesthos.devise'),
            'entier' => $valeur.(isset($meta['unite']) ? ' '.$meta['unite'] : ''),
            default => (string) $valeur,
        };
    }

    protected function convertir(mixed $valeur, array $meta): mixed
    {
        return match ($meta['type']) {
            'texte' => trim((string) $valeur),
            default => (int) round((float) $valeur),
        };
    }
}
