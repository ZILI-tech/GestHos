<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lit extends Model
{
    public const STATUTS = [
        'libre' => ['label' => 'Libre', 'color' => 'emerald'],
        'occupe' => ['label' => 'Occupé', 'color' => 'red'],
        'desinfection' => ['label' => 'En désinfection', 'color' => 'amber'],
        'maintenance' => ['label' => 'En maintenance', 'color' => 'slate'],
    ];

    protected $fillable = ['bloc_id', 'numero', 'chambre', 'categorie_hospitalisation_id', 'statut', 'dossier_id', 'occupe_depuis'];

    protected function casts(): array
    {
        return ['occupe_depuis' => 'datetime'];
    }

    public function bloc(): BelongsTo
    {
        return $this->belongsTo(Bloc::class);
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieHospitalisation::class, 'categorie_hospitalisation_id');
    }

    /** Catégorie appliquée au lit : la sienne si elle est active, sinon la catégorie par défaut. */
    public function categorieAppliquee(): ?CategorieHospitalisation
    {
        $c = $this->categorie;

        return ($c && $c->actif) ? $c : CategorieHospitalisation::parDefaut();
    }

    /** Tarif de la nuitée pour ce lit (catégorie du lit, sinon catégorie par défaut, sinon GESTHOS_TARIF_NUITEE). */
    public function tarifNuitee(): float
    {
        return (float) ($this->categorieAppliquee()?->tarif_nuitee ?? config('gesthos.tarif_nuitee', 15000));
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut]['label'] ?? $this->statut;
    }

    public function statutColor(): string
    {
        return self::STATUTS[$this->statut]['color'] ?? 'slate';
    }
}
