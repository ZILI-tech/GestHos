<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * PIN du dossier chiffré en base (AES-256, clé APP_KEY de l'application).
 *
 * Le code lit et écrit `$dossier->pin` en clair comme avant ; la base ne contient que la valeur chiffrée.
 * Un PIN encore en clair (installation pas encore migrée) est lu tel quel ; une valeur indéchiffrable
 * (clé de l'application changée) est traitée comme « pas de PIN » au lieu de faire planter la page.
 */
class PinChiffre implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (preg_match('/^\d{1,8}$/', (string) $value)) {
            return (string) $value;
        }
        try {
            return Crypt::decryptString((string) $value);
        } catch (DecryptException) {
            Log::warning('PIN illisible pour le dossier #'.$model->getKey().' (clé de l\'application modifiée ?)');

            return null;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Crypt::encryptString((string) $value);
    }
}
