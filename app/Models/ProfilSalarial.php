<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dossier salarial d'un employé (grille salariale) : salaire de base, prime par jour de garde,
 * paramètres de qualification utilisés par l'assistant IA. Seul le Super Admin le modifie ;
 * le comptable le consulte en lecture seule. Chaque modification est historisée (HistoriqueSalaire).
 */
class ProfilSalarial extends Model
{
    protected $table = 'profils_salariaux';

    public const NIVEAUX = [
        'aucun' => 'Sans diplôme',
        'cepd' => 'CEPD (primaire)',
        'bepc' => 'BEPC',
        'bac' => 'BAC',
        'bac2' => 'BAC+2 (BTS, DUT, DEUG)',
        'licence' => 'Licence (BAC+3)',
        'master' => 'Master (BAC+5)',
        'doctorat' => 'Doctorat (BAC+7/8)',
        'specialisation' => 'Spécialisation (DES, agrégation…)',
    ];

    public const STATUTS = [
        'stagiaire' => 'Stagiaire',
        'vacataire' => 'Vacataire / prestataire',
        'cdd' => 'Contractuel (CDD)',
        'cdi' => 'Permanent (CDI)',
        'fonctionnaire' => 'Fonctionnaire / détaché',
    ];

    public const RESPONSABILITES = [
        'aucune' => 'Aucune',
        'encadrement' => 'Encadrement d\'équipe',
        'chef_service' => 'Chef de service / de bloc',
        'direction' => 'Direction',
    ];

    public const MODES_VERSEMENT = [
        'virement' => 'Virement bancaire',
        'mobile_money' => 'Mobile Money',
        'especes' => 'Espèces (à retirer)',
    ];

    /** Champs suivis dans l'historique, avec leur libellé. */
    public const CHAMPS_HISTORISES = [
        'salaire_base' => 'Salaire de base',
        'prime_garde_unitaire' => 'Prime par jour de garde',
        'inclus_paie' => 'Inclus dans la paie',
        'niveau_etude' => 'Niveau d\'études',
        'diplomes' => 'Diplômes',
        'statut_emploi' => 'Statut',
        'annees_experience' => 'Années d\'expérience',
        'date_embauche' => 'Date d\'embauche',
        'responsabilite' => 'Responsabilités',
        'temps_travail' => 'Temps de travail',
        'specialite' => 'Spécialité',
        'mode_versement' => 'Mode de versement',
        'coordonnees_versement' => 'Coordonnées de versement',
    ];

    protected $fillable = [
        'user_id', 'salaire_base', 'prime_garde_unitaire', 'inclus_paie', 'niveau_etude', 'diplomes', 'statut_emploi',
        'annees_experience', 'date_embauche', 'responsabilite', 'temps_travail', 'specialite', 'mode_versement',
        'coordonnees_versement', 'notes', 'modifie_par',
    ];

    protected function casts(): array
    {
        return [
            'salaire_base' => 'decimal:2',
            'prime_garde_unitaire' => 'decimal:2',
            'inclus_paie' => 'boolean',
            'annees_experience' => 'integer',
            'temps_travail' => 'integer',
            'date_embauche' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function modifiePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modifie_par');
    }

    /** Ancienneté dans l'établissement, en années entières. */
    public function ancienneteAnnees(): int
    {
        return $this->date_embauche ? max(0, (int) floor($this->date_embauche->diffInYears(now()))) : 0;
    }

    /** Nombre de diplômes / certifications listés (un par ligne ou séparés par des virgules). */
    public function nombreDiplomes(): int
    {
        return count(array_filter(array_map('trim', preg_split('/[,;\n]+/', (string) $this->diplomes))));
    }

    public function niveauLibelle(): string
    {
        return self::NIVEAUX[$this->niveau_etude] ?? '—';
    }

    public function statutLibelle(): string
    {
        return self::STATUTS[$this->statut_emploi] ?? '—';
    }

    public function responsabiliteLibelle(): string
    {
        return self::RESPONSABILITES[$this->responsabilite] ?? '—';
    }

    public function modeVersementLibelle(): string
    {
        return self::MODES_VERSEMENT[$this->mode_versement] ?? '—';
    }

    /** Formatage lisible d'une valeur de champ pour l'historique. */
    public static function formater(string $champ, mixed $valeur): string
    {
        if ($valeur === null || $valeur === '') {
            return '—';
        }

        return match ($champ) {
            'salaire_base', 'prime_garde_unitaire' => number_format((float) $valeur, 0, ',', ' ').' '.config('gesthos.devise'),
            'inclus_paie' => $valeur ? 'oui' : 'non',
            'niveau_etude' => self::NIVEAUX[$valeur] ?? (string) $valeur,
            'statut_emploi' => self::STATUTS[$valeur] ?? (string) $valeur,
            'responsabilite' => self::RESPONSABILITES[$valeur] ?? (string) $valeur,
            'mode_versement' => self::MODES_VERSEMENT[$valeur] ?? (string) $valeur,
            'temps_travail' => $valeur.' %',
            'annees_experience' => $valeur.' an(s)',
            'date_embauche' => $valeur instanceof \DateTimeInterface ? $valeur->format('d/m/Y') : \Illuminate\Support\Carbon::parse($valeur)->format('d/m/Y'),
            default => (string) $valeur,
        };
    }
}
