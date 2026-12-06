<?php

namespace App\Models;

use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande de congé ou de permission : remplie par l'employé et envoyée directement au Directeur,
 * qui l'accorde ou la refuse. Une permission qui commence aujourd'hui ou demain est urgente (alerte rouge).
 */
class DemandeAbsence extends Model
{
    use Signable;

    protected $table = 'demandes_absence';

    public const TYPES = ['conge' => 'Congé', 'permission' => 'Permission'];

    public const NATURES = [
        'conge' => [
            'annuel' => 'Congé annuel',
            'maladie' => 'Congé maladie',
            'maternite' => 'Congé de maternité',
            'paternite' => 'Congé de paternité',
            'formation' => 'Congé de formation',
            'sans_solde' => 'Congé sans solde',
            'autre' => 'Autre congé',
        ],
        'permission' => [
            'evenement_familial' => 'Événement familial (mariage, naissance, décès…)',
            'sante' => 'Rendez-vous médical / santé',
            'administrative' => 'Démarche administrative',
            'personnelle' => 'Raison personnelle',
            'autre' => 'Autre motif',
        ],
    ];

    public const STATUTS = [
        'en_attente' => ['label' => 'En attente du Directeur', 'color' => 'amber'],
        'approuvee' => ['label' => 'Accordée', 'color' => 'emerald'],
        'refusee' => ['label' => 'Refusée', 'color' => 'red'],
        'annulee' => ['label' => 'Annulée', 'color' => 'slate'],
    ];

    /** Une permission au-delà de cette durée doit faire l'objet d'une demande de congé. */
    public const PERMISSION_JOURS_MAX = 10;

    protected $fillable = [
        'numero', 'user_id', 'type', 'nature', 'date_debut', 'date_fin', 'heure_debut', 'heure_fin', 'nb_jours', 'motif',
        'interim', 'contact', 'urgente', 'statut', 'decision_par', 'decision_at', 'decision_commentaire', 'annulee_at',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'nb_jours' => 'decimal:1',
            'urgente' => 'boolean',
            'decision_at' => 'datetime',
            'annulee_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decision_par');
    }

    public function scopeEnAttente(Builder $q): Builder
    {
        return $q->where('statut', 'en_attente');
    }

    /** Absences accordées qui couvrent au moins une partie de la période. */
    public function scopeAccordeesSur(Builder $q, $debut, $fin): Builder
    {
        return $q->where('statut', 'approuvee')->whereDate('date_debut', '<=', $fin)->whereDate('date_fin', '>=', $debut);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function natureLabel(): string
    {
        return self::NATURES[$this->type][$this->nature] ?? $this->nature;
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut]['label'] ?? $this->statut;
    }

    public function statutColor(): string
    {
        return self::STATUTS[$this->statut]['color'] ?? 'slate';
    }

    public function estEnAttente(): bool
    {
        return $this->statut === 'en_attente';
    }

    /** « du 24/10/2026 au 28/10/2026 » ou « le 24/10/2026 de 10:00 à 12:00 ». */
    public function periodeLibelle(): string
    {
        $heures = $this->heure_debut && $this->heure_fin ? ' de '.substr($this->heure_debut, 0, 5).' à '.substr($this->heure_fin, 0, 5) : '';
        if ($this->date_debut->isSameDay($this->date_fin)) {
            return 'le '.$this->date_debut->format('d/m/Y').$heures;
        }

        return 'du '.$this->date_debut->format('d/m/Y').' au '.$this->date_fin->format('d/m/Y');
    }

    public function dureeLibelle(): string
    {
        if ($this->heure_debut && $this->heure_fin && $this->date_debut->isSameDay($this->date_fin)) {
            $min = (strtotime($this->heure_fin) - strtotime($this->heure_debut)) / 60;

            return intdiv((int) $min, 60).' h'.($min % 60 ? sprintf(' %02d', $min % 60) : '');
        }
        $n = (float) $this->nb_jours;

        return rtrim(rtrim(number_format($n, 1, ',', ''), '0'), ',').' jour'.($n > 1 ? 's' : '');
    }

    /** Délai avant le début de l'absence, pour l'alerte du Directeur. */
    public function echeanceLibelle(): string
    {
        $j = (int) today()->diffInDays($this->date_debut, false);

        return match (true) {
            $j < 0 => 'déjà commencée',
            $j === 0 => 'commence aujourd\'hui',
            $j === 1 => 'commence demain',
            default => 'commence dans '.$j.' jours',
        };
    }

    public static function prochainNumero(): string
    {
        $annee = now()->year;
        $dernier = static::where('numero', 'like', "ABS-{$annee}-%")->orderByDesc('id')->value('numero');
        $seq = $dernier ? ((int) substr($dernier, -4)) + 1 : 1;

        return sprintf('ABS-%d-%04d', $annee, $seq);
    }

    // ---------------------------------------------------------------- Signatures du document

    public function rolesSignature(): array
    {
        return [
            'employe' => ['libelle' => 'L\'employé', 'nom' => $this->user?->name ?? ''],
            'directeur' => ['libelle' => 'Le Directeur', 'nom' => $this->decideur?->name ?? ''],
        ];
    }

    public function autorisationSignature(User $user, string $role): bool|string
    {
        if ($this->statut === 'annulee') {
            return 'Demande annulée.';
        }

        return match ($role) {
            'employe' => $user->id === $this->user_id ?: 'Seul l\'employé concerné signe ici.',
            'directeur' => ! $user->isSuperAdmin() ? 'Réservé au Directeur.' : ($this->estEnAttente() ? 'Le Directeur signe après sa décision.' : true),
            default => 'Signataire inconnu.',
        };
    }

    public function libelleDocument(): string
    {
        return 'demande de '.mb_strtolower($this->typeLabel()).' '.$this->numero;
    }
}
