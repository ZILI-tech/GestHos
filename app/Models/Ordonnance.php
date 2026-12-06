<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ordonnance extends Model
{
    public const STATUTS = [
        'en_attente' => ['label' => 'En attente pharmacie', 'color' => 'amber'],
        'partielle' => ['label' => 'Délivrée partiellement', 'color' => 'orange'],
        'delivree' => ['label' => 'Délivrée', 'color' => 'emerald'],
        'annulee' => ['label' => 'Annulée', 'color' => 'slate'],
    ];

    protected $fillable = ['dossier_id', 'medecin_id', 'statut', 'notes', 'delivree_par', 'delivree_at', 'modifiee_at', 'modifiee_par',
        'allergie_alertes', 'allergie_confirmee_par', 'allergie_confirmee_at'];

    protected function casts(): array
    {
        return ['delivree_at' => 'datetime', 'modifiee_at' => 'datetime', 'allergie_alertes' => 'array', 'allergie_confirmee_at' => 'datetime'];
    }

    /** Médecin qui a maintenu la prescription malgré une alerte d'allergie. */
    public function allergieConfirmeePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allergie_confirmee_par');
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function medecin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'medecin_id');
    }

    public function pharmacien(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivree_par');
    }

    public function modificateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modifiee_par');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(OrdonnanceLigne::class);
    }

    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementStock::class);
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut]['label'] ?? $this->statut;
    }

    public function statutColor(): string
    {
        return self::STATUTS[$this->statut]['color'] ?? 'slate';
    }

    public function estEnAttente(): bool
    {
        return in_array($this->statut, ['en_attente', 'partielle'], true);
    }

    /** Le médecin peut encore la modifier (tant qu'elle n'est pas annulée ; les quantités déjà délivrées restent acquises). */
    public function estModifiable(): bool
    {
        return $this->statut !== 'annulee';
    }

    /** Annulable seulement si rien n'a encore été délivré. */
    public function estAnnulable(): bool
    {
        return $this->statut !== 'annulee' && $this->lignes->every(fn (OrdonnanceLigne $l) => $l->quantite_delivree === 0);
    }

    /** Montant total facturable (quantités délivrées × prix unitaire). */
    public function montantDelivre(): float
    {
        return (float) $this->lignes->sum(fn (OrdonnanceLigne $l) => $l->totalDelivre());
    }

    /** Montant total de l'ordonnance telle que prescrite (quantités prescrites × prix unitaire). */
    public function montantPrescrit(): float
    {
        return (float) $this->lignes->sum(fn (OrdonnanceLigne $l) => $l->totalPrescrit());
    }

    /** Montant restant à délivrer. */
    public function montantRestant(): float
    {
        return max(0, $this->montantPrescrit() - $this->montantDelivre());
    }
}
