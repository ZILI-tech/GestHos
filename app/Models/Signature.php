<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Signature électronique manuscrite apposée sur un document (définitive, horodatée, avec empreinte). */
class Signature extends Model
{
    protected $fillable = ['signable_type', 'signable_id', 'role', 'user_id', 'signataire_nom', 'image', 'empreinte', 'ip', 'signe_at'];

    protected function casts(): array
    {
        return ['signe_at' => 'datetime'];
    }

    public function signable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Code court de vérification affiché sous la signature. */
    public function code(): string
    {
        return strtoupper(substr($this->empreinte, 0, 12));
    }
}
