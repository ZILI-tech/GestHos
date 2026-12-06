<?php

namespace App\Models;

use App\Enums\Gravite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Symptome extends Model
{
    protected $fillable = ['dossier_id', 'description', 'date_apparition', 'gravite', 'source'];

    protected function casts(): array
    {
        return [
            'date_apparition' => 'date',
            'gravite' => Gravite::class,
        ];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }
}
