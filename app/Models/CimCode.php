<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Référentiel CIM-11 (Classification Internationale des Maladies, OMS, 11e révision).
 */
class CimCode extends Model
{
    protected $table = 'cim_codes';

    protected $fillable = ['code', 'libelle', 'chapitre', 'mots_cles', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /**
     * Recherche tolérante : chaque mot du terme doit apparaître dans le code, le libellé ou les mots-clés.
     * "palu" trouve "Paludisme", "1F40" trouve le code, "fievre typh" trouve la fièvre typhoïde.
     */
    public function scopeRecherche(Builder $q, string $terme): Builder
    {
        $mots = array_filter(preg_split('/\s+/', Str::lower(Str::ascii(trim($terme)))));

        foreach ($mots as $mot) {
            $q->where(function (Builder $w) use ($mot) {
                $w->where('code', 'like', $mot.'%')
                    ->orWhere('libelle', 'like', '%'.$mot.'%')
                    ->orWhere('mots_cles', 'like', '%'.$mot.'%');
            });
        }

        return $q->where('actif', true);
    }

    /** Ordonne : correspondance de code d'abord, puis libellé commençant par le terme, puis alphabétique. */
    public function scopeOrdonnePour(Builder $q, string $terme): Builder
    {
        $t = Str::lower(Str::ascii(trim($terme)));

        return $q->orderByRaw('CASE WHEN LOWER(code) LIKE ? THEN 0 WHEN LOWER(libelle) LIKE ? THEN 1 ELSE 2 END', [$t.'%', $t.'%'])
            ->orderBy('libelle');
    }
}
