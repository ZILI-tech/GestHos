<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DemandeExamen extends Model
{
    protected $table = 'demandes_examens';

    public const TYPES = [
        'laboratoire' => 'Laboratoire d\'analyses',
        'radiologie' => 'Imagerie / Radiologie',
    ];

    public const STATUTS = [
        'en_attente' => ['label' => 'En attente', 'color' => 'amber'],
        'en_cours' => ['label' => 'En cours d\'analyse', 'color' => 'blue'],
        'publiee' => ['label' => 'Compte-rendu publié', 'color' => 'emerald'],
        'annulee' => ['label' => 'Annulée', 'color' => 'slate'],
    ];

    /** Catalogue d'examens courants avec tarif indicatif (FCFA). */
    public const CATALOGUE = [
        'laboratoire' => [
            'NFS (Numération Formule Sanguine)' => 5000,
            'Glycémie à jeun' => 2000,
            'Goutte épaisse / Test paludisme' => 2500,
            'CRP' => 4000,
            'Bilan rénal (créatinine, urée)' => 6000,
            'Bilan hépatique' => 8000,
            'Groupe sanguin + Rhésus' => 3000,
            'Sérologie VIH' => 3000,
            'ECBU (analyse d\'urine)' => 5000,
            'Test de grossesse (β-HCG)' => 3000,
        ],
        'radiologie' => [
            'Radiographie thorax' => 10000,
            'Radiographie membre' => 8000,
            'Échographie abdominale' => 15000,
            'Échographie obstétricale' => 15000,
            'Scanner (TDM)' => 60000,
            'ECG' => 7000,
        ],
    ];

    protected $fillable = [
        'dossier_id', 'medecin_id', 'type', 'libelle', 'details', 'priorite', 'statut', 'prix',
        'resultat', 'interpretation', 'fichier_path', 'laborantin_id', 'prise_en_charge_at', 'publiee_at',
    ];

    protected function casts(): array
    {
        return [
            'prix' => 'decimal:2',
            'prise_en_charge_at' => 'datetime',
            'publiee_at' => 'datetime',
        ];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function medecin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'medecin_id');
    }

    public function laborantin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'laborantin_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut]['label'] ?? $this->statut;
    }

    public function statutColor(): string
    {
        return self::STATUTS[$this->statut]['color'] ?? 'slate';
    }

    public function estUrgente(): bool
    {
        return $this->priorite === 'urgente';
    }

    public function scopeEnAttente(Builder $q): Builder
    {
        return $q->whereIn('statut', ['en_attente', 'en_cours']);
    }

    public function scopePriorise(Builder $q): Builder
    {
        return $q->orderByRaw("FIELD(priorite, 'urgente', 'normale')")->orderBy('created_at');
    }
}
