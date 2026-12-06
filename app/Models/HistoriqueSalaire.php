<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Historique immuable des modifications de la grille salariale : qui a changé quoi, et quand
 * (horodatage serveur). Ni modification ni suppression possibles.
 */
class HistoriqueSalaire extends Model
{
    protected $table = 'historique_salaires';

    public $timestamps = false;

    protected $fillable = ['user_id', 'modifie_par', 'changements', 'motif', 'source', 'created_at'];

    protected function casts(): array
    {
        return ['changements' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('L\'historique des salaires est immuable : modification interdite.'));
        static::deleting(fn () => throw new LogicException('L\'historique des salaires est immuable : suppression interdite.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modifie_par');
    }

    /** Lignes lisibles : « Salaire de base : 150 000 FCFA → 180 000 FCFA ». */
    public function lignes(): array
    {
        $lignes = [];
        foreach ((array) $this->changements as $champ => [$avant, $apres]) {
            $libelle = ProfilSalarial::CHAMPS_HISTORISES[$champ] ?? $champ;
            $lignes[] = $libelle.' : '.ProfilSalarial::formater($champ, $avant).' → '.ProfilSalarial::formater($champ, $apres);
        }

        return $lignes;
    }
}
