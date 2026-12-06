<?php

namespace App\Models;

use App\Models\Concerns\Signable;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ligne de paie d'un employé pour un mois :
 * net = salaire de base + prime de garde (jours de garde × prime unitaire) + prime − retenue − avances.
 */
class BulletinPaie extends Model
{
    use Signable;

    protected $table = 'bulletins_paie';

    public const STATUTS = [
        'calcule' => ['label' => 'Calculé', 'color' => 'slate'],
        'valide' => ['label' => 'Validé', 'color' => 'blue'],
        'annonce' => ['label' => 'Annoncé', 'color' => 'emerald'],
    ];

    protected $fillable = [
        'periode_paie_id', 'user_id', 'fonction', 'salaire_base', 'jours_garde', 'prime_garde_unitaire', 'prime_garde',
        'prime', 'prime_motif', 'retenue', 'retenue_motif', 'avances', 'net_a_payer', 'date_disponibilite', 'statut',
        'mode_versement', 'ajuste_par', 'ajuste_at', 'annonce_par', 'annonce_at',
        'gardes_pointees', 'gardes_validees', 'heures_garde', 'detail_gardes', 'gardes_ajustees',
    ];

    protected function casts(): array
    {
        return [
            'salaire_base' => 'decimal:2',
            'prime_garde_unitaire' => 'decimal:2',
            'prime_garde' => 'decimal:2',
            'prime' => 'decimal:2',
            'retenue' => 'decimal:2',
            'avances' => 'decimal:2',
            'net_a_payer' => 'decimal:2',
            'jours_garde' => 'integer',
            'gardes_pointees' => 'integer',
            'gardes_validees' => 'integer',
            'heures_garde' => 'decimal:1',
            'detail_gardes' => 'array',
            'gardes_ajustees' => 'boolean',
            'date_disponibilite' => 'date',
            'ajuste_at' => 'datetime',
            'annonce_at' => 'datetime',
        ];
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePaie::class, 'periode_paie_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function annoncePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'annonce_par');
    }

    public function ajustePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ajuste_par');
    }

    /** Avances sur salaire défalquées sur ce bulletin. */
    public function avancesRetenues(): HasMany
    {
        return $this->hasMany(AvanceSalaire::class, 'bulletin_paie_id');
    }

    public function calculerNet(): float
    {
        return round((float) $this->salaire_base + (float) $this->prime_garde + (float) $this->prime
            - (float) $this->retenue - (float) $this->avances, 2);
    }

    public function brut(): float
    {
        return (float) $this->salaire_base + (float) $this->prime_garde + (float) $this->prime;
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut]['label'] ?? $this->statut;
    }

    public function statutColor(): string
    {
        return self::STATUTS[$this->statut]['color'] ?? 'slate';
    }

    public function fonctionLibelle(): string
    {
        return Role::tryFrom((string) $this->fonction)?->label() ?? ($this->user?->roleLabel() ?? '—');
    }

    public function estAnnonce(): bool
    {
        return $this->statut === 'annonce';
    }

    /** Le comptable peut-il annoncer ce salaire aujourd'hui ? (paie validée et date de disponibilité atteinte) */
    public function estAnnoncable(): bool
    {
        return $this->statut === 'valide'
            && $this->date_disponibilite !== null
            && $this->date_disponibilite->lte(today());
    }

    public function modeVersementLibelle(): string
    {
        return ProfilSalarial::MODES_VERSEMENT[$this->mode_versement] ?? '—';
    }

    /** État du versement annoncé : « Viré », « Envoyé » (Mobile Money) ou « Prêt » (espèces à retirer). */
    public function etatVersement(): string
    {
        return match ($this->mode_versement) {
            'especes' => 'Prêt',
            'mobile_money' => 'Envoyé',
            default => 'Viré',
        };
    }

    /** Phrase d'annonce adaptée au mode de versement : viré, envoyé, ou prêt à être retiré. */
    public function phraseAnnonce(): string
    {
        $net = number_format((float) $this->net_a_payer, 0, ',', ' ').' '.config('gesthos.devise');

        return match ($this->mode_versement) {
            'especes' => 'Votre salaire net de '.$net.' est prêt : vous pouvez le retirer en espèces auprès de la comptabilité.',
            'mobile_money' => 'Votre salaire net de '.$net.' a été envoyé sur votre compte Mobile Money.',
            default => 'Votre salaire net de '.$net.' a été viré sur votre compte bancaire.',
        };
    }

    // ---------------------------------------------------------------- Signatures du document

    public function rolesSignature(): array
    {
        return [
            'comptable' => ['libelle' => 'Le comptable', 'nom' => $this->annoncePar?->name ?? 'Service de la comptabilité'],
            'employe' => ['libelle' => 'L\'employé (pour acquit)', 'nom' => $this->user?->name ?? ''],
        ];
    }

    public function autorisationSignature(User $user, string $role): bool|string
    {
        return match ($role) {
            'employe' => $user->id !== $this->user_id ? 'Seul l\'employé concerné signe ici.' : ($this->estAnnonce() ? true : 'Le bulletin se signe une fois le salaire annoncé.'),
            'comptable' => $user->hasRole('comptable') && ! $user->isSuperAdmin() ?: 'Réservé au comptable.',
            default => 'Signataire inconnu.',
        };
    }

    public function libelleDocument(): string
    {
        return 'bulletin de salaire de '.$this->user?->name.' ('.$this->periode?->libelle().')';
    }
}
