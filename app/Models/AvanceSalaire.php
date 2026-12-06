<?php

namespace App\Models;

use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Avance sur salaire : demande transmise par le comptable au Directeur (document généré),
 * accordée ou refusée, puis défalquée du salaire du mois de retenue.
 */
class AvanceSalaire extends Model
{
    use Signable;

    protected $table = 'avances_salaire';

    public const STATUTS = [
        'en_attente' => ['label' => 'En attente du Directeur', 'color' => 'amber'],
        'approuvee' => ['label' => 'Accordée', 'color' => 'blue'],
        'refusee' => ['label' => 'Refusée', 'color' => 'red'],
        'deduite' => ['label' => 'Défalquée du salaire', 'color' => 'emerald'],
    ];

    protected $fillable = [
        'numero', 'user_id', 'montant', 'motif', 'mois_retenue', 'salaire_reference', 'statut', 'demandee_par',
        'decision_par', 'decision_at', 'decision_commentaire', 'versee_par', 'versee_at', 'mode_versement', 'bulletin_paie_id',
    ];

    protected function casts(): array
    {
        return [
            'montant' => 'decimal:2',
            'salaire_reference' => 'decimal:2',
            'mois_retenue' => 'date',
            'decision_at' => 'datetime',
            'versee_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandee_par');
    }

    public function decideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decision_par');
    }

    public function verseePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'versee_par');
    }

    public function bulletin(): BelongsTo
    {
        return $this->belongsTo(BulletinPaie::class, 'bulletin_paie_id');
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

    public function moisRetenueLibelle(): string
    {
        return ucfirst($this->mois_retenue->locale('fr')->translatedFormat('F Y'));
    }

    /** « d'octobre 2026 » : à utiliser après « paie », « salaire »… */
    public function moisRetenueDe(): string
    {
        return PeriodePaie::de($this->mois_retenue);
    }

    /** Part du salaire de base représentée par l'avance (en %). */
    public function pourcentageSalaire(): ?int
    {
        return (float) $this->salaire_reference > 0 ? (int) round((float) $this->montant / (float) $this->salaire_reference * 100) : null;
    }

    public static function prochainNumero(): string
    {
        $annee = now()->year;
        $dernier = static::where('numero', 'like', "AVS-{$annee}-%")->orderByDesc('id')->value('numero');
        $seq = $dernier ? ((int) substr($dernier, -4)) + 1 : 1;

        return sprintf('AVS-%d-%04d', $annee, $seq);
    }

    // ---------------------------------------------------------------- Signatures du document

    public function rolesSignature(): array
    {
        return [
            'employe' => ['libelle' => 'L\'employé', 'nom' => $this->user?->name ?? ''],
            'comptable' => ['libelle' => 'Le comptable', 'nom' => $this->demandeur?->name ?? 'Service de la comptabilité'],
            'directeur' => ['libelle' => 'Le Directeur', 'nom' => $this->decideur?->name ?? ''],
        ];
    }

    public function autorisationSignature(User $user, string $role): bool|string
    {
        return match ($role) {
            'employe' => $user->id === $this->user_id ?: 'Seul l\'employé concerné signe ici.',
            'comptable' => $user->hasRole('comptable') && ! $user->isSuperAdmin() ?: 'Réservé au comptable.',
            'directeur' => ! $user->isSuperAdmin() ? 'Réservé au Directeur.' : ($this->estEnAttente() ? 'Le Directeur signe après sa décision.' : true),
            default => 'Signataire inconnu.',
        };
    }

    public function libelleDocument(): string
    {
        return 'demande d\'avance '.$this->numero;
    }
}
