<?php

namespace App\Services;

use App\Models\Dossier;
use Illuminate\Support\Str;

/**
 * Accès du secrétariat à un dossier patient : le dossier n'est consultable qu'après saisie
 * du code d'accès du patient (PAT-XXXXXX, QR code) ou de son PIN à 4 chiffres.
 *
 * Le déverrouillage est mémorisé dans la session de l'agent, dossier par dossier, pour une durée
 * limitée (config gesthos.secretariat_acces_minutes). Le Super Admin (supervision) n'est pas concerné.
 */
class AccesDossierSecretariat
{
    public const SESSION_KEY = 'secretariat.dossiers_deverrouilles';

    /** Clé de session propre à l'agent connecté (un autre agent sur le même poste repart de zéro). */
    protected function cle(): string
    {
        return self::SESSION_KEY.'.'.(auth()->id() ?? 'invite');
    }

    public function estDeverrouille(Dossier $dossier): bool
    {
        if (auth()->user()?->isSuperAdmin()) {
            return true;
        }
        $horodatage = $this->acces()[$dossier->id] ?? null;

        return $horodatage !== null && (now()->timestamp - $horodatage) <= $this->dureeSecondes();
    }

    public function deverrouiller(Dossier $dossier): void
    {
        $acces = $this->acces();
        $acces[$dossier->id] = now()->timestamp;
        session([$this->cle() => $acces]);
    }

    public function verrouiller(Dossier $dossier): void
    {
        $acces = $this->acces();
        unset($acces[$dossier->id]);
        session([$this->cle() => $acces]);
    }

    /**
     * Vérifie la saisie : code d'accès complet (avec ou sans « PAT- », insensible à la casse) ou PIN.
     *
     * @return 'code'|'pin'|null le type de preuve reconnu, ou null si la saisie est incorrecte
     */
    public function verifier(Dossier $dossier, ?string $saisie): ?string
    {
        $s = Str::upper(preg_replace('/\s+/', '', (string) $saisie));
        if ($s === '') {
            return null;
        }
        $code = Str::upper((string) $dossier->code_acces);
        if (hash_equals($code, $s) || (! str_starts_with($s, 'PAT-') && hash_equals($code, 'PAT-'.$s))) {
            return 'code';
        }
        if (preg_match('/^\d{4}$/', $s) && hash_equals((string) $dossier->pin, $s)) {
            return 'pin';
        }

        return null;
    }

    public function dureeMinutes(): int
    {
        return max(1, (int) config('gesthos.secretariat_acces_minutes', 60));
    }

    protected function dureeSecondes(): int
    {
        return $this->dureeMinutes() * 60;
    }

    /** Accès encore valides (les accès expirés sont purgés). */
    protected function acces(): array
    {
        $limite = now()->timestamp - $this->dureeSecondes();

        return array_filter((array) session($this->cle(), []), fn ($ts) => (int) $ts >= $limite);
    }
}
