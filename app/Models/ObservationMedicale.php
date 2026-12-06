<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Observation clinique et diagnostic datés : le suivi du patient au fil des consultations. */
class ObservationMedicale extends Model
{
    protected $table = 'observations_medicales';

    protected $fillable = ['dossier_id', 'medecin_id', 'date_observation', 'observations', 'diagnostic', 'code_cim', 'libelle_cim'];

    protected function casts(): array
    {
        return ['date_observation' => 'datetime'];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function medecin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'medecin_id');
    }
}
