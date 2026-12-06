<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicamentLot extends Model
{
    protected $fillable = [
        'medicament_stock_id', 'numero_lot', 'quantite_initiale', 'quantite', 'date_expiration', 'prix_achat', 'fournisseur',
    ];

    protected function casts(): array
    {
        return [
            'date_expiration' => 'date',
            'quantite' => 'integer',
            'quantite_initiale' => 'integer',
            'prix_achat' => 'decimal:2',
        ];
    }

    public function medicament(): BelongsTo
    {
        return $this->belongsTo(MedicamentStock::class, 'medicament_stock_id');
    }

    public function estPerime(): bool
    {
        return $this->date_expiration->isPast() && ! $this->date_expiration->isToday();
    }

    public function joursAvantPeremption(): int
    {
        return (int) today()->diffInDays($this->date_expiration, false);
    }

    /** Périme dans moins de N jours (par défaut 90) sans être encore périmé. */
    public function perimeBientot(int $jours = 90): bool
    {
        $d = $this->joursAvantPeremption();

        return $d >= 0 && $d <= $jours;
    }

    public function scopeDisponibles(Builder $q): Builder
    {
        return $q->where('quantite', '>', 0);
    }

    public function scopePerimes(Builder $q): Builder
    {
        return $q->where('quantite', '>', 0)->whereDate('date_expiration', '<', today());
    }

    public function scopeExpirantAvant(Builder $q, int $jours): Builder
    {
        return $q->where('quantite', '>', 0)
            ->whereDate('date_expiration', '>=', today())
            ->whereDate('date_expiration', '<=', today()->addDays($jours));
    }
}
