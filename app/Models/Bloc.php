<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\StatutDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bloc extends Model
{
    protected $fillable = ['nom', 'code', 'type', 'description', 'capacite', 'etage', 'couleur', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'capacite' => 'integer'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function medecins(): HasMany
    {
        return $this->hasMany(User::class)->where('role', Role::Medecin->value)->where('actif', true);
    }

    public function dossiers(): HasMany
    {
        return $this->hasMany(Dossier::class);
    }

    public function lits(): HasMany
    {
        return $this->hasMany(Lit::class);
    }

    public function journal(): HasMany
    {
        return $this->hasMany(JournalActivite::class);
    }

    /** Patients actuellement orientés ou en cours de traitement dans ce bloc. */
    public function dossiersOccupants(): HasMany
    {
        return $this->dossiers()->whereIn('statut', array_map(fn ($s) => $s->value, StatutDossier::occupants()));
    }

    public function occupation(): int
    {
        return $this->dossiersOccupants()->count();
    }

    /** Taux d'occupation en pourcentage (0-100+). */
    public function tauxOccupation(): int
    {
        if ($this->capacite <= 0) {
            return 100;
        }

        return (int) round($this->occupation() / $this->capacite * 100);
    }

    /** Médecins du bloc actuellement en garde (arrivée pointée). */
    public function medecinsActifs(): int
    {
        return $this->medecins()->whereHas('gardes', fn ($q) => $q->whereNull('depart_at'))->count();
    }

    public function placesDisponibles(): int
    {
        return max(0, $this->capacite - $this->occupation());
    }
}
