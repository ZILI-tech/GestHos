<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Dossier;
use App\Models\User;
use Illuminate\Support\Str;

class CodeGenerator
{
    /** Alphabet sans caractères ambigus (0/O, 1/I/L). */
    protected const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** Code d'accès patient unique, ex. PAT-7K3X9Q. */
    public function codeAccesPatient(): string
    {
        $len = (int) config('gesthos.code_acces_longueur', 6);
        do {
            $code = 'PAT-'.$this->random($len);
        } while (Dossier::where('code_acces', $code)->exists());

        return $code;
    }

    /** PIN numérique à 4 chiffres. */
    public function pin(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** Code unique d'accès du personnel, ex. MED-4WZEZJ. */
    public function codeAccesPersonnel(Role $role): string
    {
        do {
            $code = $role->codePrefix().'-'.$this->random(6);
        } while (User::where('code_unique_acces', $code)->exists());

        return $code;
    }

    /** Mot de passe provisoire lisible. */
    public function motDePasseProvisoire(): string
    {
        return Str::lower($this->random(4)).'-'.random_int(1000, 9999);
    }

    protected function random(int $len): string
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < $len; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }
}
