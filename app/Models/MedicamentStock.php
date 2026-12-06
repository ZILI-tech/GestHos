<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicamentStock extends Model
{
    protected $fillable = [
        'code_barre', 'nom_molecule', 'forme_dosage', 'categorie', 'qte_stock_centrale',
        'seuil_alerte_rupture', 'prix_unitaire', 'visibilite_medecin', 'remboursable',
    ];

    /** Un nouveau médicament est remboursable tant que le pharmacien ne dit pas le contraire. */
    protected $attributes = ['remboursable' => true];

    protected function casts(): array
    {
        return [
            'visibilite_medecin' => 'boolean',
            'remboursable' => 'boolean',
            'prix_unitaire' => 'decimal:2',
            'qte_stock_centrale' => 'integer',
            'seuil_alerte_rupture' => 'integer',
        ];
    }

    public function lots(): HasMany
    {
        return $this->hasMany(MedicamentLot::class);
    }

    /** Mutuelles qui ne remboursent pas ce médicament (saisi par le pharmacien). */
    public function mutuellesExcluantes(): BelongsToMany
    {
        return $this->belongsToMany(Mutuelle::class, 'mutuelle_medicament_exclus', 'medicament_stock_id', 'mutuelle_id')
            ->withPivot('created_by')->withTimestamps();
    }

    /** Remboursé par cette mutuelle (ou par une assurance saisie librement, sans mutuelle configurée) ? */
    public function estRemboursePar(?int $mutuelleId, ?\Illuminate\Support\Collection $exclusions = null): bool
    {
        if (! $this->remboursable) {
            return false;
        }
        if (! $mutuelleId) {
            return true;
        }
        $exclusions ??= $this->mutuellesExcluantes->pluck('id');

        return ! $exclusions->contains($mutuelleId);
    }

    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementStock::class)->latest();
    }

    /** Lots encore disponibles, classés FEFO (premier périmé, premier sorti). */
    public function lotsDisponibles(): HasMany
    {
        return $this->lots()->where('quantite', '>', 0)->orderBy('date_expiration');
    }

    public function lotLePlusProche(): ?MedicamentLot
    {
        return $this->lotsDisponibles()->first();
    }

    /** Quantité réellement délivrable (lots non périmés). */
    public function quantiteUtilisable(): int
    {
        return (int) $this->lots()->where('quantite', '>', 0)->whereDate('date_expiration', '>', today())->sum('quantite');
    }

    public function enRupture(): bool
    {
        return $this->qte_stock_centrale <= 0;
    }

    public function estSousSeuil(): bool
    {
        return ! $this->enRupture() && $this->qte_stock_centrale <= $this->seuil_alerte_rupture;
    }

    public function libelle(): string
    {
        return $this->nom_molecule.($this->forme_dosage ? ' — '.$this->forme_dosage : '');
    }

    public function scopeVisiblesMedecin(Builder $q): Builder
    {
        return $q->where('visibilite_medecin', true);
    }

    public function scopeSousSeuil(Builder $q): Builder
    {
        return $q->whereColumn('qte_stock_centrale', '<=', 'seuil_alerte_rupture');
    }

    /** Recalcule le stock central à partir des lots (source de vérité). */
    public function recalculerStock(): void
    {
        $this->forceFill(['qte_stock_centrale' => (int) $this->lots()->sum('quantite')])->save();
    }
}
