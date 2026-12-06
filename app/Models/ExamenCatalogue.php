<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Throwable;

/**
 * Catalogue des examens (laboratoire et imagerie) proposé aux médecins, avec le prix facturé.
 * Une demande d'examen garde son propre libellé et son prix : modifier ou supprimer un examen du catalogue
 * ne change pas les demandes déjà faites.
 */
class ExamenCatalogue extends Model
{
    protected $table = 'examens_catalogue';

    protected $fillable = ['type', 'libelle', 'prix', 'actif', 'updated_by'];

    protected function casts(): array
    {
        return ['prix' => 'decimal:2', 'actif' => 'boolean'];
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActifs(Builder $q): Builder
    {
        return $q->where('actif', true);
    }

    public function typeLabel(): string
    {
        return DemandeExamen::TYPES[$this->type] ?? $this->type;
    }

    /**
     * Examens actifs pour le formulaire du médecin : ['laboratoire' => [libellé => prix], 'radiologie' => [...]].
     * Avant la mise à jour de la base (table absente), le catalogue d'origine s'applique.
     */
    public static function pourFormulaire(): array
    {
        try {
            $liste = ['laboratoire' => [], 'radiologie' => []];
            foreach (static::actifs()->orderBy('libelle')->get(['type', 'libelle', 'prix']) as $e) {
                $liste[$e->type][$e->libelle] = (float) $e->prix;
            }

            return $liste;
        } catch (Throwable) {
            return DemandeExamen::CATALOGUE;
        }
    }

    /** Prix d'un examen du catalogue (0 si l'examen a été saisi hors catalogue). */
    public static function prixDe(string $type, string $libelle): float
    {
        try {
            return (float) (static::actifs()->where('type', $type)->where('libelle', $libelle)->value('prix') ?? 0);
        } catch (Throwable) {
            return (float) (DemandeExamen::CATALOGUE[$type][$libelle] ?? 0);
        }
    }
}
