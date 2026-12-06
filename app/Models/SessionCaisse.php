<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SessionCaisse extends Model
{
    protected $table = 'sessions_caisse';

    protected $fillable = [
        'caissier_id', 'statut', 'fond_initial', 'total_encaisse', 'montant_compte', 'ecart', 'notes', 'ouverte_at', 'fermee_at', 'alerte_vue_at', 'alerte_vue_par',
    ];

    protected function casts(): array
    {
        return [
            'alerte_vue_at' => 'datetime',
            'fond_initial' => 'decimal:2',
            'total_encaisse' => 'decimal:2',
            'montant_compte' => 'decimal:2',
            'ecart' => 'decimal:2',
            'ouverte_at' => 'datetime',
            'fermee_at' => 'datetime',
        ];
    }

    public function caissier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caissier_id');
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    public function estOuverte(): bool
    {
        return $this->statut === 'ouverte';
    }

    /** Total encaissé par mode de paiement. */
    public function totauxParMode(): array
    {
        return $this->paiements()
            ->selectRaw('mode, SUM(montant) as total')
            ->groupBy('mode')
            ->pluck('total', 'mode')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    /** Espèces théoriques en caisse = fond initial + encaissements espèces. */
    public function especesTheoriques(): float
    {
        return (float) $this->fond_initial + (float) $this->paiements()->where('mode', 'especes')->sum('montant');
    }

    /** Espèces comptées à la fermeture inférieures au fond de caisse de départ. */
    public function sousFondInitial(): bool
    {
        return ! $this->estOuverte() && $this->montant_compte !== null && (float) $this->montant_compte < (float) $this->fond_initial;
    }

    /** Sessions fermées sous le fond initial dont l'alerte n'a pas encore été traitée. */
    public function scopeAlertesNonTraitees($q)
    {
        return $q->where('statut', 'fermee')->whereNotNull('montant_compte')->whereColumn('montant_compte', '<', 'fond_initial')->whereNull('alerte_vue_at');
    }

    public function alerteVuePar(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'alerte_vue_par');
    }
}
