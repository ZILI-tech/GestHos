<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdonnanceLigne extends Model
{
    protected $fillable = ['ordonnance_id', 'medicament_stock_id', 'quantite', 'quantite_delivree', 'posologie', 'duree'];

    protected function casts(): array
    {
        return ['quantite' => 'integer', 'quantite_delivree' => 'integer'];
    }

    public function ordonnance(): BelongsTo
    {
        return $this->belongsTo(Ordonnance::class);
    }

    public function medicament(): BelongsTo
    {
        return $this->belongsTo(MedicamentStock::class, 'medicament_stock_id');
    }

    public function resteADelivrer(): int
    {
        return max(0, $this->quantite - $this->quantite_delivree);
    }

    public function estComplete(): bool
    {
        return $this->quantite_delivree >= $this->quantite;
    }

    /** Prix unitaire de vente du médicament (celui repris sur la facture du patient). */
    public function prixUnitaire(): float
    {
        return (float) ($this->medicament?->prix_unitaire ?? 0);
    }

    /** Prix total de la ligne prescrite : quantité prescrite × prix unitaire. */
    public function totalPrescrit(): float
    {
        return $this->quantite * $this->prixUnitaire();
    }

    /** Montant déjà délivré (facturable) : quantité délivrée × prix unitaire. */
    public function totalDelivre(): float
    {
        return $this->quantite_delivree * $this->prixUnitaire();
    }
}
