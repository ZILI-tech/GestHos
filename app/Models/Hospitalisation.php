<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Séjour d'un patient dans un lit (du moment où le médecin attribue le lit à sa libération).
 * Facturation : nombre de nuits × tarif de la nuitée en vigueur à l'entrée.
 */
class Hospitalisation extends Model
{
    protected $fillable = ['dossier_id', 'lit_id', 'bloc_id', 'lit_numero', 'debut_at', 'fin_at', 'tarif_nuitee'];

    protected function casts(): array
    {
        return ['debut_at' => 'datetime', 'fin_at' => 'datetime', 'tarif_nuitee' => 'decimal:2'];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function lit(): BelongsTo
    {
        return $this->belongsTo(Lit::class);
    }

    public function bloc(): BelongsTo
    {
        return $this->belongsTo(Bloc::class);
    }

    public function enCours(): bool
    {
        return $this->fin_at === null;
    }

    /**
     * Nombre de nuitées : nuits passées dans le lit (chaque passage de minuit compte une nuit),
     * jusqu'à la sortie, ou jusqu'à maintenant si le séjour est en cours.
     */
    public function nuits(): int
    {
        $debut = $this->debut_at->copy()->startOfDay();
        $fin = ($this->fin_at ?? now())->copy()->startOfDay();

        return max(0, (int) round($debut->diffInDays($fin)));
    }
}
