<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConstanteVitale extends Model
{
    protected $table = 'constantes_vitales';

    protected $fillable = [
        'dossier_id', 'user_id', 'tension_systolique', 'tension_diastolique', 'temperature',
        'pouls', 'glycemie', 'saturation', 'poids', 'note',
    ];

    protected function casts(): array
    {
        return [
            'temperature' => 'decimal:1',
            'glycemie' => 'decimal:2',
            'poids' => 'decimal:1',
        ];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tension(): ?string
    {
        if (! $this->tension_systolique && ! $this->tension_diastolique) {
            return null;
        }

        return ($this->tension_systolique ?? '?').'/'.($this->tension_diastolique ?? '?');
    }
}
