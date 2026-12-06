<?php

namespace App\Models\Concerns;

use App\Models\Signature;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Document qui se signe à l'écran. Le modèle déclare ses signataires (rolesSignature) et qui peut signer
 * pour chacun (autorisationSignature : true, ou la raison du refus).
 */
trait Signable
{
    public function signatures(): MorphMany
    {
        return $this->morphMany(Signature::class, 'signable');
    }

    public function signature(string $role): ?Signature
    {
        return $this->relationLoaded('signatures')
            ? $this->signatures->firstWhere('role', $role)
            : $this->signatures()->where('role', $role)->first();
    }

    /** @return array<string, array{libelle:string, nom:string}> */
    abstract public function rolesSignature(): array;

    /** true si l'utilisateur peut signer ce rôle, sinon la raison. */
    abstract public function autorisationSignature(User $user, string $role): bool|string;

    public function peutSigner(?User $user, string $role): bool
    {
        return $user !== null && ! $this->signature($role) && $this->autorisationSignature($user, $role) === true;
    }

    /** Libellé du document pour le journal (« demande d'avance AVS-2026-0001 »). */
    abstract public function libelleDocument(): string;
}
