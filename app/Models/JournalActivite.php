<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Journal d'activité immuable : chaque événement est écrit une seule fois,
 * horodaté côté serveur, et ne peut être ni modifié ni supprimé.
 */
class JournalActivite extends Model
{
    protected $table = 'journal_activites';

    public $timestamps = false;

    protected $fillable = [
        'bloc_id', 'dossier_id', 'user_id', 'action', 'description', 'patient_nom', 'medecin_nom',
        'statut_patient', 'meta', 'ip', 'created_at',
    ];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Le journal d\'activité est immuable : modification interdite.'));
        static::deleting(fn () => throw new LogicException('Le journal d\'activité est immuable : suppression interdite.'));
    }

    public function bloc(): BelongsTo
    {
        return $this->belongsTo(Bloc::class);
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePourBloc(Builder $q, int $blocId): Builder
    {
        return $q->where('bloc_id', $blocId);
    }

    /** Famille d'action (partie avant le point) pour la coloration. */
    public function famille(): string
    {
        return explode('.', $this->action)[0] ?? 'autre';
    }

    public function color(): string
    {
        return match ($this->famille()) {
            'dossier' => 'sky',
            'statut' => 'emerald',
            'ordonnance', 'pharmacie' => 'cyan',
            'examen' => 'amber',
            'facture', 'paiement', 'caisse' => 'orange',
            'admin', 'personnel', 'bloc' => 'violet',
            'paie', 'avance', 'salaire', 'absence' => 'teal',
            'reglages', 'signature' => 'indigo',
            'auth' => 'slate',
            default => 'gray',
        };
    }
}
