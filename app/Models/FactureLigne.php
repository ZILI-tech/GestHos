<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FactureLigne extends Model
{
    public const TYPES = [
        'consultation' => 'Consultation',
        'suivi' => 'Consultation de suivi',
        'medicament' => 'Médicament',
        'examen' => 'Examen',
        'hospitalisation' => 'Hospitalisation',
        'acte' => 'Acte médical',
    ];

    protected $fillable = ['facture_id', 'type', 'categorie', 'medicament_id', 'libelle', 'quantite', 'prix_unitaire', 'montant',
        'taux_assurance', 'part_assurance', 'ajoutee_at'];

    protected function casts(): array
    {
        return ['prix_unitaire' => 'decimal:2', 'montant' => 'decimal:2', 'quantite' => 'integer', 'ajoutee_at' => 'datetime',
            'taux_assurance' => 'integer', 'part_assurance' => 'decimal:2'];
    }

    /** Catégorie de prise en charge par l'assurance (consultation, hospitalisation, laboratoire, imagerie, medicament). */
    public static function categorieDuType(string $type, ?string $typeExamen = null, ?string $libelle = null): string
    {
        return match ($type) {
            'hospitalisation' => 'hospitalisation',
            'medicament' => 'medicament',
            'examen' => ($typeExamen === 'radiologie' || ($typeExamen === null && $libelle && str_ends_with($libelle, '(Imagerie / Radiologie)'))) ? 'imagerie' : 'laboratoire',
            default => 'consultation',
        };
    }

    public function categorieAssurance(): string
    {
        return $this->categorie ?? self::categorieDuType($this->type, null, $this->libelle);
    }

    /** Part restant à la charge du patient pour cette ligne. */
    public function partPatient(): float
    {
        return (float) $this->montant - (float) $this->part_assurance;
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
