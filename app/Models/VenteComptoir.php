<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Vente au comptoir de la pharmacie : médicaments sans ordonnance, pour un patient ou toute autre personne.
 *
 * Circuit : le pharmacien prépare la vente (sortie de stock FEFO) → la caisse encaisse la facture « comptoir » →
 * le pharmacien remet les médicaments. Une vente non payée peut être annulée (retour des quantités dans leurs lots).
 */
class VenteComptoir extends Model
{
    protected $table = 'ventes_comptoir';

    public const STATUTS = [
        'a_payer' => ['label' => 'À encaisser à la caisse', 'color' => 'amber'],
        'payee' => ['label' => 'Payée — à remettre', 'color' => 'sky'],
        'remise' => ['label' => 'Remise au client', 'color' => 'emerald'],
        'annulee' => ['label' => 'Annulée', 'color' => 'slate'],
    ];

    protected $fillable = [
        'numero', 'facture_id', 'pharmacien_id', 'client_nom', 'client_telephone', 'allergies', 'alertes_allergie', 'total', 'statut',
        'payee_at', 'remise_at', 'remise_par', 'annulee_at', 'annulee_par', 'motif_annulation',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'alertes_allergie' => 'array',
            'payee_at' => 'datetime',
            'remise_at' => 'datetime',
            'annulee_at' => 'datetime',
        ];
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    public function pharmacien(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pharmacien_id');
    }

    public function remisePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'remise_par');
    }

    public function annuleePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'annulee_par');
    }

    /** Sorties (et retours) de stock de la vente, lot par lot. */
    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementStock::class)->orderBy('id');
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut]['label'] ?? $this->statut;
    }

    public function statutColor(): string
    {
        return self::STATUTS[$this->statut]['color'] ?? 'slate';
    }

    public function estAnnulable(): bool
    {
        return $this->statut === 'a_payer' && (float) ($this->facture?->montant_paye ?? 0) <= 0;
    }

    /** Génère le prochain numéro séquentiel VTE-AAAA-000001. */
    public static function prochainNumero(): string
    {
        $annee = now()->year;
        $dernier = static::where('numero', 'like', "VTE-{$annee}-%")->orderByDesc('id')->value('numero');
        $seq = $dernier ? ((int) substr($dernier, -6)) + 1 : 1;

        return sprintf('VTE-%d-%06d', $annee, $seq);
    }
}
