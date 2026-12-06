<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\StatutDossier;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'code_unique_acces', 'bloc_id',
        'telephone', 'date_naissance', 'sexe', 'adresse', 'piece_identite',
        'groupe_sanguin', 'allergies', 'antecedents',
        'assurance_nom', 'numero_assurance', 'taux_couverture', 'mutuelle_id',
        'actif', 'derniere_connexion_at',
    ];

    protected $hidden = ['password', 'remember_token', 'signature_image'];

    protected function casts(): array
    {
        return [
            'signature_enregistree_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'derniere_connexion_at' => 'datetime',
            'date_naissance' => 'date',
            'password' => 'hashed',
            'actif' => 'boolean',
            'taux_couverture' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // L'organisme saisi change (fiche patient, admission) : la mutuelle mémorisée ne s'applique plus
        static::saving(function (User $user) {
            if ($user->mutuelle_id && $user->isDirty('assurance_nom') && ! $user->isDirty('mutuelle_id')) {
                $nom = Mutuelle::whereKey($user->mutuelle_id)->value('nom');
                if (mb_strtolower(trim((string) $user->assurance_nom)) !== mb_strtolower(trim((string) $nom))) {
                    $user->mutuelle_id = null;
                }
            }
        });
    }

    // ------------------------------------------------------------------ Assurance

    public function mutuelle(): BelongsTo
    {
        return $this->belongsTo(Mutuelle::class);
    }

    /** « CNSS (taux par catégorie) » si une mutuelle est configurée, sinon « INAM (80 %) » ; null sans assurance. */
    public function assuranceResume(): ?string
    {
        if (! $this->assurance_nom) {
            return null;
        }
        $mutuelle = $this->mutuelle_id ? $this->mutuelle : null;
        if ($mutuelle?->actif) {
            return $mutuelle->nom.' ('.Mutuelle::resumeTaux($mutuelle->taux()).')';
        }

        return $this->assurance_nom.' ('.(int) $this->taux_couverture.' %)';
    }

    // ------------------------------------------------------------------ Rôles

    public function roleEnum(): ?Role
    {
        return Role::fromLoose($this->role);
    }

    public function hasRole(Role|string ...$roles): bool
    {
        $mine = $this->roleEnum();
        if (! $mine) {
            return false;
        }
        foreach ($roles as $role) {
            $r = $role instanceof Role ? $role : Role::fromLoose($role);
            if ($r === $mine) {
                return true;
            }
        }

        return false;
    }

    public function isPatient(): bool
    {
        return $this->roleEnum() === Role::Patient;
    }

    public function isStaff(): bool
    {
        return $this->roleEnum()?->isStaff() ?? false;
    }

    public function isSuperAdmin(): bool
    {
        return $this->roleEnum() === Role::SuperAdmin;
    }

    public function roleLabel(): string
    {
        return $this->roleEnum()?->label() ?? ucfirst((string) $this->role);
    }

    /** Route du tableau de bord correspondant au rôle. */
    public function dashboardRoute(): string
    {
        return $this->roleEnum()?->dashboardRoute() ?? 'home';
    }

    public function age(): ?int
    {
        return $this->date_naissance?->age;
    }

    /** Le profil patient est-il suffisamment renseigné pour une admission ? */
    public function profilComplet(): bool
    {
        return filled($this->telephone) && filled($this->date_naissance) && filled($this->sexe);
    }

    // ------------------------------------------------------------- Relations

    public function bloc(): BelongsTo
    {
        return $this->belongsTo(Bloc::class);
    }

    /** Dossiers en tant que patient. */
    public function dossiers(): HasMany
    {
        return $this->hasMany(Dossier::class, 'patient_id');
    }

    /** Dossiers pris en charge en tant que médecin. */
    public function dossiersTraites(): HasMany
    {
        return $this->hasMany(Dossier::class, 'medecin_id');
    }

    public function gardes(): HasMany
    {
        return $this->hasMany(Garde::class);
    }

    public function sessionsCaisse(): HasMany
    {
        return $this->hasMany(SessionCaisse::class, 'caissier_id');
    }

    /** Dossier salarial (grille salariale fixée par le Directeur). */
    public function profilSalarial(): HasOne
    {
        return $this->hasOne(ProfilSalarial::class);
    }

    public function bulletinsPaie(): HasMany
    {
        return $this->hasMany(BulletinPaie::class);
    }

    public function avancesSalaire(): HasMany
    {
        return $this->hasMany(AvanceSalaire::class);
    }

    public function demandesAbsence(): HasMany
    {
        return $this->hasMany(DemandeAbsence::class);
    }

    public function historiqueSalaire(): HasMany
    {
        return $this->hasMany(HistoriqueSalaire::class)->latest('created_at');
    }

    /** Jours de garde pointés sur un mois (dates distinctes d'arrivée). */
    /**
     * Bilan des gardes d'un mois : par journée (date d'arrivée), durée totale pointée (arrivée → départ, gardes
     * terminées). Une journée est une garde payable si elle atteint le minimum d'heures fixé par le Directeur.
     *
     * @return array{pointees:int, validees:int, minutes:int, minimum:int, jours: array<int, array{date:string, minutes:int, valide:bool}>}
     */
    public function bilanGardes(\DateTimeInterface $mois): array
    {
        $debut = \Illuminate\Support\Carbon::parse($mois)->startOfMonth();
        $minimum = max(0, (int) config('gesthos.garde_heures_minimum', 0));
        $jours = [];
        foreach ($this->gardes()->whereBetween('arrivee_at', [$debut, $debut->copy()->endOfMonth()])->whereNotNull('depart_at')->orderBy('arrivee_at')->get() as $g) {
            $cle = $g->arrivee_at->toDateString();
            $jours[$cle] = ($jours[$cle] ?? 0) + $g->dureeMinutes();
        }
        $detail = [];
        foreach ($jours as $date => $minutes) {
            $detail[] = ['date' => $date, 'minutes' => $minutes, 'valide' => $minutes >= $minimum * 60];
        }

        return [
            'pointees' => count($detail),
            'validees' => count(array_filter($detail, fn ($j) => $j['valide'])),
            'minutes' => array_sum($jours),
            'minimum' => $minimum,
            'jours' => $detail,
        ];
    }

    /** Gardes payables du mois (journées atteignant le minimum d'heures). */
    public function joursDeGarde(\DateTimeInterface $mois): int
    {
        return $this->bilanGardes($mois)['validees'];
    }

    /** Dossier actif (non clos) le plus récent du patient. */
    public function dossierActif(): ?Dossier
    {
        return $this->dossiers()
            ->whereIn('statut', array_map(fn ($s) => $s->value, StatutDossier::actifs()))
            ->latest()
            ->first();
    }

    /** Garde en cours (arrivée pointée, pas de départ). */
    public function gardeEnCours(): ?Garde
    {
        return $this->gardes()->whereNull('depart_at')->latest('arrivee_at')->first();
    }

    // ---------------------------------------------------------------- Scopes

    public function scopeRole(Builder $query, Role|string $role): Builder
    {
        $r = $role instanceof Role ? $role : Role::fromLoose($role);

        return $query->where('role', $r?->value ?? $role);
    }

    public function scopeStaff(Builder $query): Builder
    {
        return $query->where('role', '!=', Role::Patient->value);
    }

    public function scopeActifs(Builder $query): Builder
    {
        return $query->where('actif', true);
    }
}
