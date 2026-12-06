<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Assurance / mutuelle configurée par le Directeur (« Tarifs & réglages › Assurances ») : un taux de prise en charge
 * par catégorie d'actes. Le pharmacien y ajoute les médicaments qu'elle ne rembourse pas.
 */
class Mutuelle extends Model
{
    /** Catégories de prise en charge, dans l'ordre d'affichage. */
    public const CATEGORIES = [
        'consultation' => 'Consultations',
        'hospitalisation' => 'Hospitalisation',
        'laboratoire' => 'Analyses de laboratoire',
        'imagerie' => 'Imagerie / radiologie',
        'medicament' => 'Médicaments',
    ];

    public const CATEGORIES_COURTES = [
        'consultation' => 'consult.',
        'hospitalisation' => 'hospit.',
        'laboratoire' => 'labo',
        'imagerie' => 'imagerie',
        'medicament' => 'médic.',
    ];

    protected $fillable = [
        'nom', 'description', 'taux_consultation', 'taux_hospitalisation', 'taux_laboratoire', 'taux_imagerie',
        'taux_medicament', 'actif', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'taux_consultation' => 'integer',
            'taux_hospitalisation' => 'integer',
            'taux_laboratoire' => 'integer',
            'taux_imagerie' => 'integer',
            'taux_medicament' => 'integer',
        ];
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Médicaments que cette mutuelle ne rembourse pas. */
    public function medicamentsExclus(): BelongsToMany
    {
        return $this->belongsToMany(MedicamentStock::class, 'mutuelle_medicament_exclus', 'mutuelle_id', 'medicament_stock_id')
            ->withPivot('created_by')->withTimestamps();
    }

    public function factures(): HasMany
    {
        return $this->hasMany(Facture::class);
    }

    public function patients(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function scopeActives(Builder $q): Builder
    {
        return $q->where('actif', true)->orderBy('nom');
    }

    /** @return array<string, int> taux (0-100) par catégorie */
    public function taux(): array
    {
        $taux = [];
        foreach (array_keys(self::CATEGORIES) as $c) {
            $taux[$c] = (int) $this->{'taux_'.$c};
        }

        return $taux;
    }

    /** « consult. 80 % · hospit. 80 % · labo 75 % · imagerie 0 % · médic. 50 % » (ou « 80 % sur tout »). */
    public static function resumeTaux(array $taux): string
    {
        $valeurs = array_map('intval', array_intersect_key($taux + array_fill_keys(array_keys(self::CATEGORIES), 0), self::CATEGORIES));
        if (count(array_unique($valeurs)) === 1) {
            return reset($valeurs).' % sur tout';
        }
        $morceaux = [];
        foreach (self::CATEGORIES_COURTES as $c => $court) {
            $morceaux[] = $court.' '.$valeurs[$c].' %';
        }

        return implode(' · ', $morceaux);
    }
}
