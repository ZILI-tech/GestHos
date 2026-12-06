<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Historique d'une facture : émission, nouveaux actes ajoutés, paiements, changement d'assurance.
 * Chaque événement garde la situation de la facture juste après l'opération (total, payé, reste à payer).
 */
class FactureEvenement extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'emission' => ['label' => 'Facture émise', 'color' => 'brand'],
        'ajout' => ['label' => 'Nouveaux actes', 'color' => 'amber'],
        'paiement' => ['label' => 'Paiement', 'color' => 'emerald'],
        'assurance' => ['label' => 'Assurance', 'color' => 'indigo'],
        'regroupement' => ['label' => 'Regroupement', 'color' => 'slate'],
        'annulation' => ['label' => 'Annulation', 'color' => 'slate'],
    ];

    protected $table = 'facture_evenements';

    protected $fillable = ['facture_id', 'type', 'libelle', 'montant', 'total_apres', 'part_assurance_apres', 'paye_apres', 'reste_du_apres',
        'details', 'paiement_id', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return [
            'montant' => 'decimal:2', 'total_apres' => 'decimal:2', 'part_assurance_apres' => 'decimal:2',
            'paye_apres' => 'decimal:2', 'reste_du_apres' => 'decimal:2', 'details' => 'array', 'created_at' => 'datetime',
        ];
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function paiement(): BelongsTo
    {
        return $this->belongsTo(Paiement::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type]['label'] ?? $this->type;
    }

    public function typeColor(): string
    {
        return self::TYPES[$this->type]['color'] ?? 'slate';
    }
}
