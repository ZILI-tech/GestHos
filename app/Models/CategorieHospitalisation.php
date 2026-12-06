<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Throwable;

/**
 * Catégorie d'hospitalisation (salle commune, chambre individuelle, VIP, soins intensifs…) et son tarif par nuitée.
 * Chaque lit peut être rattaché à une catégorie ; sinon la catégorie par défaut s'applique.
 */
class CategorieHospitalisation extends Model
{
    protected $table = 'categories_hospitalisation';

    protected $fillable = ['nom', 'tarif_nuitee', 'description', 'par_defaut', 'actif', 'updated_by'];

    protected function casts(): array
    {
        return ['tarif_nuitee' => 'decimal:2', 'par_defaut' => 'boolean', 'actif' => 'boolean'];
    }

    public function lits(): HasMany
    {
        return $this->hasMany(Lit::class, 'categorie_hospitalisation_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActives(Builder $q): Builder
    {
        return $q->where('actif', true);
    }

    public static function parDefaut(): ?self
    {
        try {
            return static::where('par_defaut', true)->first();
        } catch (Throwable) {
            return null;
        }
    }

    /** Tarif de la nuitée sans catégorie particulière : catégorie par défaut, sinon le réglage GESTHOS_TARIF_NUITEE. */
    public static function tarifParDefaut(): float
    {
        return (float) (static::parDefaut()?->tarif_nuitee ?? config('gesthos.tarif_nuitee', 15000));
    }
}
