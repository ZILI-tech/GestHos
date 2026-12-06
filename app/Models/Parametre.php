<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paramètre général modifié par le Directeur (page « Tarifs & réglages »).
 * Sans ligne pour une clé, la valeur du fichier .env / config/gesthos.php s'applique.
 */
class Parametre extends Model
{
    protected $table = 'parametres';

    protected $fillable = ['cle', 'valeur', 'updated_by'];

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
