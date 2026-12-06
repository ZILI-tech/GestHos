<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Paie d'un mois. Cycle : brouillon (généré par le comptable) → soumise (au Directeur)
 * → validee (primes, retenues et dates fixées par le Directeur) → cloturee (tous les salaires annoncés).
 */
class PeriodePaie extends Model
{
    protected $table = 'periodes_paie';

    public const STATUTS = [
        'brouillon' => ['label' => 'Brouillon (comptabilité)', 'color' => 'slate'],
        'soumise' => ['label' => 'En attente de validation', 'color' => 'amber'],
        'validee' => ['label' => 'Validée — annonces en cours', 'color' => 'blue'],
        'cloturee' => ['label' => 'Clôturée — tous annoncés', 'color' => 'emerald'],
    ];

    protected $fillable = [
        'mois', 'statut', 'generee_par', 'generee_at', 'soumise_par', 'soumise_at', 'validee_par', 'validee_at',
        'cloturee_at', 'commentaire',
    ];

    protected function casts(): array
    {
        return [
            'mois' => 'date',
            'generee_at' => 'datetime',
            'soumise_at' => 'datetime',
            'validee_at' => 'datetime',
            'cloturee_at' => 'datetime',
        ];
    }

    public function bulletins(): HasMany
    {
        return $this->hasMany(BulletinPaie::class);
    }

    public function generePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generee_par');
    }

    public function soumisePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'soumise_par');
    }

    public function valideePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validee_par');
    }

    public function libelle(): string
    {
        return ucfirst($this->mois->locale('fr')->translatedFormat('F Y'));
    }

    /** « d'octobre 2026 », « de janvier 2026 » : à utiliser après « Paie », « Salaire »… */
    public function deMois(): string
    {
        return self::de($this->mois);
    }

    /** Complément de nom d'un mois avec élision devant une voyelle (d'avril, d'août, d'octobre). */
    public static function de(\DateTimeInterface $date): string
    {
        $mois = \Illuminate\Support\Carbon::instance($date)->locale('fr')->translatedFormat('F Y');

        return (preg_match('/^[aeiouyàâéèêîôû]/iu', $mois) ? "d'" : 'de ').$mois;
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut]['label'] ?? $this->statut;
    }

    public function statutColor(): string
    {
        return self::STATUTS[$this->statut]['color'] ?? 'slate';
    }

    public function estModifiableParComptable(): bool
    {
        return $this->statut === 'brouillon';
    }

    public function estEnValidation(): bool
    {
        return $this->statut === 'soumise';
    }

    public function estValidee(): bool
    {
        return in_array($this->statut, ['validee', 'cloturee'], true);
    }

    public function masseSalariale(): float
    {
        return (float) $this->bulletins->sum('net_a_payer');
    }
}
