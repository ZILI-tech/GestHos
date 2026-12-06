<?php

namespace App\Models;

use App\Casts\PinChiffre;
use App\Models\Concerns\Signable;
use App\Enums\Gravite;
use App\Enums\StatutDossier;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Dossier extends Model
{
    use Signable;

    protected $fillable = [
        'patient_id', 'code_acces', 'pin', 'statut', 'mode_admission', 'motif_admission', 'accompagnant',
        'gravite_declaree', 'gravite_ia', 'gravite_retenue', 'score_ia', 'bloc_suggere_id', 'justification_ia',
        'bloc_id', 'medecin_id', 'secretaire_id',
        'observations', 'diagnostic', 'code_cim', 'libelle_cim', 'compte_rendu', 'prochain_rdv', 'consignes_sortie',
        'admitted_at', 'oriented_at', 'taken_at', 'statut_medical_at', 'closed_at', 'remis_at', 'remis_par', 'a_facturer_depuis', 'rdv_rappel_jour_at', 'rdv_rappel_heure_at',
    ];

    protected static function booted(): void
    {
        // Nouveau rendez-vous : les rappels (jour J, 1 h avant) repartent à zéro et le RDV est historisé
        static::saved(function (Dossier $d) {
            if ($d->wasChanged('prochain_rdv') || ($d->wasRecentlyCreated && $d->prochain_rdv)) {
                static::query()->whereKey($d->getKey())->update(['rdv_rappel_jour_at' => null, 'rdv_rappel_heure_at' => null]);
                $d->setRawAttributes(array_merge($d->getAttributes(), ['rdv_rappel_jour_at' => null, 'rdv_rappel_heure_at' => null]), true);
                // Le rendez-vous de suivi correspondant (historique des RDV)
                app(\App\Services\RendezVousService::class)->synchroniser($d);
            }
        });
    }

    protected function casts(): array
    {
        return [
            // Chiffré en base : lu et écrit en clair par l'application (affichage au patient, vérification au secrétariat)
            'pin' => PinChiffre::class,
            'statut' => StatutDossier::class,
            'gravite_declaree' => Gravite::class,
            'gravite_ia' => Gravite::class,
            'gravite_retenue' => Gravite::class,
            'score_ia' => 'integer',
            'prochain_rdv' => 'datetime',
            'admitted_at' => 'datetime',
            'oriented_at' => 'datetime',
            'taken_at' => 'datetime',
            'statut_medical_at' => 'datetime',
            'closed_at' => 'datetime',
            'remis_at' => 'datetime',
            'a_facturer_depuis' => 'datetime',
            'rdv_rappel_jour_at' => 'datetime',
            'rdv_rappel_heure_at' => 'datetime',
        ];
    }

    // ------------------------------------------------------------- Relations

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function medecin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'medecin_id');
    }

    public function secretaire(): BelongsTo
    {
        return $this->belongsTo(User::class, 'secretaire_id');
    }

    /** Agent du secrétariat qui a remis le dossier de sortie au patient. */
    public function remisPar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'remis_par');
    }

    public function bloc(): BelongsTo
    {
        return $this->belongsTo(Bloc::class);
    }

    public function blocSuggere(): BelongsTo
    {
        return $this->belongsTo(Bloc::class, 'bloc_suggere_id');
    }

    public function symptomes(): HasMany
    {
        return $this->hasMany(Symptome::class);
    }

    public function constantes(): HasMany
    {
        return $this->hasMany(ConstanteVitale::class)->latest();
    }

    public function ordonnances(): HasMany
    {
        return $this->hasMany(Ordonnance::class)->latest();
    }

    public function examens(): HasMany
    {
        return $this->hasMany(DemandeExamen::class)->latest();
    }

    public function facture(): HasOne
    {
        return $this->hasOne(Facture::class)->latestOfMany();
    }

    /** Rendez-vous de suivi, du plus ancien au plus récent. */
    public function rendezVous(): HasMany
    {
        return $this->hasMany(RendezVous::class)->orderBy('date_prevue')->orderBy('id');
    }

    /** Observations et diagnostics datés, du plus récent au plus ancien. */
    public function observationsMedicales(): HasMany
    {
        return $this->hasMany(ObservationMedicale::class)->orderByDesc('date_observation')->orderByDesc('id');
    }

    public function factures(): HasMany
    {
        return $this->hasMany(Facture::class);
    }

    public function lit(): HasOne
    {
        return $this->hasOne(Lit::class);
    }

    /** Séjours d'hospitalisation (historique des lits occupés, conservé après libération). */
    public function hospitalisations(): HasMany
    {
        return $this->hasMany(Hospitalisation::class)->orderBy('debut_at');
    }

    public function journal(): HasMany
    {
        return $this->hasMany(JournalActivite::class)->latest('created_at');
    }

    // ---------------------------------------------------------------- Scopes

    public function scopeActifs(Builder $q): Builder
    {
        return $q->whereIn('statut', array_map(fn ($s) => $s->value, StatutDossier::actifs()));
    }

    public function scopeStatut(Builder $q, StatutDossier ...$statuts): Builder
    {
        return $q->whereIn('statut', array_map(fn ($s) => $s->value, $statuts));
    }

    /**
     * Dossiers à remettre au patient : soins terminés (guéri en suivi, guéri / libéré, décédé) et dossier de sortie pas
     * encore remis — ou remis avant une nouvelle qualification du médecin (consultation de suivi).
     */
    public function scopeARemettre(Builder $q): Builder
    {
        return $q->statut(StatutDossier::GueriSuivi, StatutDossier::GueriLibere, StatutDossier::Decede)
            ->where(fn ($q) => $q->whereNull('remis_at')->orWhereColumn('remis_at', '<', 'statut_medical_at'));
    }

    /** File d'attente priorisée : gravité retenue décroissante puis ancienneté. */
    public function scopePriorise(Builder $q): Builder
    {
        return $q->orderByRaw("CASE COALESCE(gravite_retenue, gravite_declaree, gravite_ia)
                WHEN 'critique' THEN 1 WHEN 'elevee' THEN 2 WHEN 'moyenne' THEN 3 WHEN 'faible' THEN 4 ELSE 5 END ASC")
            ->orderBy('oriented_at')
            ->orderBy('created_at');
    }

    // --------------------------------------------------------------- Helpers

    /**
     * Gravité affichée partout (secrétariat, médecin, caisse) : celle choisie par un humain prime
     * — gravité retenue par le secrétariat, sinon gravité déclarée par le patient ou à l'accueil.
     * L'estimation du moteur de triage n'est utilisée qu'à défaut.
     */
    public function gravite(): ?Gravite
    {
        return $this->gravite_retenue ?? $this->gravite_declaree ?? $this->gravite_ia;
    }

    /** L'estimation du moteur de triage est-elle plus grave que la gravité retenue ? (alerte de sécurité) */
    public function iaPlusGrave(): bool
    {
        $retenue = $this->gravite();

        return $retenue && $this->gravite_ia && $this->gravite_ia->weight() > $retenue->weight();
    }

    public function estActif(): bool
    {
        return $this->statut->isActif();
    }

    public function estClos(): bool
    {
        return in_array($this->statut, [StatutDossier::Clos, StatutDossier::GueriLibere, StatutDossier::Decede], true);
    }

    /** Le médecin a-t-il qualifié un statut médical final (autre que "en cours") ? */
    public function statutMedicalFinal(): bool
    {
        return in_array($this->statut, [StatutDossier::GueriSuivi, StatutDossier::GueriLibere, StatutDossier::Decede, StatutDossier::Clos], true);
    }

    /** Peut être remis au patient par le secrétariat (le médecin a terminé). */
    public function peutEtreRemis(): bool
    {
        return in_array($this->statut, [StatutDossier::GueriSuivi, StatutDossier::GueriLibere, StatutDossier::Decede], true);
    }

    /** Le dossier de sortie a-t-il été remis au patient depuis la dernière qualification du médecin ? */
    public function estRemis(): bool
    {
        if (! $this->remis_at) {
            return false;
        }

        return ! $this->statut_medical_at || $this->remis_at->greaterThanOrEqualTo($this->statut_medical_at);
    }

    /** Soins terminés et dossier de sortie encore à remettre au patient (même règle que scopeARemettre). */
    public function estARemettre(): bool
    {
        return $this->peutEtreRemis() && ! $this->estRemis();
    }

    public function dureeAttente(): ?string
    {
        $debut = $this->oriented_at ?? $this->admitted_at ?? $this->created_at;
        $fin = $this->taken_at ?? now();

        return $debut ? $debut->diffForHumans($fin, ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) : null;
    }

    public function symptomesTexte(): string
    {
        return $this->symptomes->pluck('description')->implode(' ; ');
    }

    /**
     * Code d'accès partiellement masqué (PAT-••••7Q) pour les listes du secrétariat :
     * le code complet ou le PIN doivent être fournis par le patient pour ouvrir le dossier.
     */
    public function codeMasque(): string
    {
        $code = (string) $this->code_acces;
        $prefixe = str_contains($code, '-') ? strstr($code, '-', true).'-' : '';
        $corps = str_contains($code, '-') ? substr($code, strpos($code, '-') + 1) : $code;

        return $prefixe.str_repeat('•', max(0, strlen($corps) - 2)).substr($corps, -2);
    }

    // ---------------------------------------------------------------- Signatures du dossier de sortie

    public function rolesSignature(): array
    {
        return [
            'medecin' => ['libelle' => 'Le médecin traitant', 'nom' => $this->medecin ? 'Dr '.$this->medecin->name : ''],
            'patient' => ['libelle' => $this->statut === StatutDossier::Decede ? 'Le proche / l\'accompagnant (remise du dossier)' : 'Le patient (remise du dossier)',
                'nom' => $this->statut === StatutDossier::Decede ? ($this->accompagnant ?? '') : ($this->patient?->name ?? '')],
            'secretariat' => ['libelle' => 'Le secrétariat', 'nom' => ''],
        ];
    }

    public function autorisationSignature(User $user, string $role): bool|string
    {
        if (! $this->statutMedicalFinal()) {
            return 'Le dossier de sortie se signe une fois les soins terminés.';
        }

        return match ($role) {
            'medecin' => $user->id === $this->medecin_id ?: 'Seul le médecin traitant signe ici.',
            // Signature recueillie sur l'écran du secrétariat au moment de la remise du dossier
            'patient', 'secretariat' => $user->hasRole('secretaire') && ! $user->isSuperAdmin() ?: 'Signature recueillie au secrétariat.',
            default => 'Signataire inconnu.',
        };
    }

    public function libelleDocument(): string
    {
        return 'dossier de sortie '.$this->code_acces;
    }
}
