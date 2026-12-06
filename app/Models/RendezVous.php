<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rendez-vous de suivi d'un dossier. */
class RendezVous extends Model
{
    /** Nombre maximal de reprogrammations après une absence ; au-delà, le suivi s'arrête. */
    public const REPROGRAMMATIONS_MAX = 2;

    public const STATUTS = [
        'prevu' => ['label' => 'Prévu', 'color' => 'brand'],
        'honore' => ['label' => 'Honoré', 'color' => 'emerald'],
        'manque' => ['label' => 'Patient absent', 'color' => 'red'],
        'reprogramme' => ['label' => 'Absent — reprogrammé', 'color' => 'amber'],
        'annule' => ['label' => 'Remplacé', 'color' => 'slate'],
    ];

    protected $table = 'rendez_vous';

    protected $fillable = ['dossier_id', 'medecin_id', 'date_prevue', 'statut', 'reprogrammation', 'precedent_id', 'honore_at', 'honore_par',
        'manque_at', 'communique_at', 'communique_par', 'communique_mode', 'cree_par'];

    protected function casts(): array
    {
        return ['date_prevue' => 'datetime', 'honore_at' => 'datetime', 'manque_at' => 'datetime', 'communique_at' => 'datetime', 'reprogrammation' => 'integer'];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function medecin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'medecin_id');
    }

    public function precedent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'precedent_id');
    }

    public function communiquePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'communique_par');
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut]['label'] ?? $this->statut;
    }

    public function statutColor(): string
    {
        return self::STATUTS[$this->statut]['color'] ?? 'slate';
    }

    /** Le patient peut être reçu pour ce RDV (dès le jour du RDV ; aussi s'il a été noté absent puis arrive). */
    public function peutEtreHonore(): bool
    {
        return in_array($this->statut, ['prevu', 'manque'], true) && $this->date_prevue->copy()->startOfDay()->lte(now());
    }

    public function peutEtreReprogramme(): bool
    {
        return $this->statut === 'manque' && $this->reprogrammation < self::REPROGRAMMATIONS_MAX;
    }

    /** 3e absence (RDV d'origine + 2 reprogrammations manqués) : le suivi s'arrête. */
    public function suiviArrete(): bool
    {
        return $this->statut === 'manque' && $this->reprogrammation >= self::REPROGRAMMATIONS_MAX;
    }

    /** « RDV initial », « 1re reprogrammation », « 2e reprogrammation ». */
    public function rangLibelle(): string
    {
        return match ($this->reprogrammation) {
            0 => 'Rendez-vous',
            1 => '1re reprogrammation',
            default => $this->reprogrammation.'e reprogrammation',
        };
    }
}
