<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Facture extends Model
{
    public const STATUTS = [
        'emise' => ['label' => 'Non payée', 'color' => 'amber'],
        'partielle' => ['label' => 'Partiellement payée', 'color' => 'orange'],
        'payee' => ['label' => 'Soldée', 'color' => 'emerald'],
        'annulee' => ['label' => 'Annulée', 'color' => 'slate'],
    ];

    protected $fillable = [
        'numero', 'dossier_id', 'emise_par', 'total', 'taux_couverture', 'part_assurance', 'reste_a_charge',
        'montant_paye', 'statut', 'assurance_nom', 'numero_assurance', 'mutuelle_id', 'assurance_mode', 'assurance_montant_fixe',
        'assurance_taux', 'assurance_saisie_par', 'assurance_saisie_at', 'emise_at', 'payee_at',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'part_assurance' => 'decimal:2',
            'reste_a_charge' => 'decimal:2',
            'montant_paye' => 'decimal:2',
            'assurance_montant_fixe' => 'decimal:2',
            'assurance_taux' => 'array',
            'taux_couverture' => 'integer',
            'emise_at' => 'datetime',
            'payee_at' => 'datetime',
            'assurance_saisie_at' => 'datetime',
        ];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    /** Vente au comptoir de la pharmacie réglée par cette facture (facture sans dossier patient). */
    public function venteComptoir(): HasOne
    {
        return $this->hasOne(VenteComptoir::class);
    }

    /** Facture d'une vente au comptoir (médicaments sans ordonnance) : pas de dossier, pas de tiers-payant. */
    public function estComptoir(): bool
    {
        return $this->dossier_id === null;
    }

    /** Nom du patient, ou du client d'une vente au comptoir. */
    public function nomClient(): string
    {
        return $this->dossier?->patient?->name ?? $this->venteComptoir?->client_nom ?? '—';
    }

    /** Code du dossier, ou numéro de la vente au comptoir. */
    public function reference(): string
    {
        return $this->dossier?->code_acces ?? $this->venteComptoir?->numero ?? '—';
    }

    public function emetteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emise_par');
    }

    public function mutuelle(): BelongsTo
    {
        return $this->belongsTo(Mutuelle::class);
    }

    public function assuranceSaisiePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assurance_saisie_par');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(FactureLigne::class);
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class)->latest();
    }

    public function evenements(): HasMany
    {
        return $this->hasMany(FactureEvenement::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * Lignes regroupées par lot d'ajout (émission, puis chaque ajout d'actes), dans l'ordre chronologique.
     *
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, FactureLigne>>
     */
    public function lots()
    {
        return $this->lignes->sortBy(fn ($l) => [($l->ajoutee_at ?? $this->emise_at)?->timestamp ?? 0, $l->id])
            ->groupBy(fn ($l) => ($l->ajoutee_at ?? $this->emise_at)?->format('Y-m-d H:i:s') ?? '');
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut]['label'] ?? $this->statut;
    }

    public function statutColor(): string
    {
        return self::STATUTS[$this->statut]['color'] ?? 'slate';
    }

    public function resteDu(): float
    {
        return max(0, (float) $this->reste_a_charge - (float) $this->montant_paye);
    }

    public function estSoldee(): bool
    {
        return $this->statut === 'payee';
    }

    /** Part déjà réglée par le patient (0-100 %) de son reste à charge. */
    public function pourcentagePaye(): int
    {
        $du = (float) $this->reste_a_charge;
        if ($du <= 0) {
            return 100;
        }

        return (int) min(100, round((float) $this->montant_paye / $du * 100));
    }

    /**
     * Description lisible de la prise en charge : « INAM — 80 % », « Mutuelle X — montant fixe 6 500 FCFA » ou
     * « CNSS — consult. 80 % · hospit. 80 % · labo 75 % · imagerie 0 % · médic. 50 % ».
     */
    public function assuranceLibelle(): string
    {
        if (! $this->assurance_nom) {
            return 'Aucune assurance';
        }

        return $this->assurance_nom.' — '.match ($this->assurance_mode) {
            'montant' => 'montant fixe '.number_format((float) $this->assurance_montant_fixe, 0, ',', ' ').' '.config('gesthos.devise'),
            'categories' => Mutuelle::resumeTaux($this->assurance_taux ?? []),
            default => $this->taux_couverture.' %',
        };
    }

    /** Taux (0-100) appliqué à une catégorie d'actes, selon la prise en charge de la facture. */
    public function tauxCategorie(string $categorie): int
    {
        if (! $this->assurance_nom) {
            return 0;
        }

        return match ($this->assurance_mode) {
            'categories' => max(0, min(100, (int) (($this->assurance_taux ?? [])[$categorie] ?? 0))),
            'montant' => 100,
            default => max(0, min(100, (int) $this->taux_couverture)),
        };
    }

    public function scopeImpayees(Builder $q): Builder
    {
        return $q->whereIn('statut', ['emise', 'partielle']);
    }

    /** Génère le prochain numéro séquentiel FAC-AAAA-000001. */
    public static function prochainNumero(): string
    {
        $annee = now()->year;
        $dernier = static::where('numero', 'like', "FAC-{$annee}-%")->orderByDesc('id')->value('numero');
        $seq = $dernier ? ((int) substr($dernier, -6)) + 1 : 1;

        return sprintf('FAC-%d-%06d', $annee, $seq);
    }
}
