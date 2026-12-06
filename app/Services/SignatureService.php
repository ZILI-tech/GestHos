<?php

namespace App\Services;

use App\Models\AvanceSalaire;
use App\Models\BulletinPaie;
use App\Models\DemandeAbsence;
use App\Models\Dossier;
use App\Models\Paiement;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Signatures électroniques manuscrites : le signataire trace sa signature à l'écran (ou réutilise celle qu'il a
 * mémorisée). La signature est définitive, horodatée, rattachée au compte qui l'a recueillie, accompagnée d'une
 * empreinte SHA-256 et inscrite au journal d'activité.
 */
class SignatureService
{
    /** Types de documents signables (clé utilisée dans les adresses). */
    public const DOCUMENTS = [
        'avance' => AvanceSalaire::class,
        'absence' => DemandeAbsence::class,
        'bulletin' => BulletinPaie::class,
        'dossier' => Dossier::class,
        'paiement' => Paiement::class,
    ];

    /** Taille maximale d'une image de signature (octets décodés). */
    public const TAILLE_MAX = 400 * 1024;

    public function __construct(protected JournalService $journal) {}

    public static function cle(Model $document): string
    {
        return array_search($document::class, self::DOCUMENTS, true) ?: throw new RuntimeException('Document non signable.');
    }

    /** Vérifie qu'une donnée est bien une image PNG encodée (data URL) de taille raisonnable. */
    public static function imageValide(?string $image): bool
    {
        if (! $image || ! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $image, $m)) {
            return false;
        }
        $binaire = base64_decode($m[1], true);
        if ($binaire === false || strlen($binaire) < 100 || strlen($binaire) > self::TAILLE_MAX) {
            return false;
        }
        $info = @getimagesizefromstring($binaire);

        return $info !== false && $info[2] === IMAGETYPE_PNG;
    }

    public function signer(Model $document, string $role, User $par, string $image, ?string $nom = null, bool $memoriser = false, ?string $ip = null): Signature
    {
        $roles = $document->rolesSignature();
        if (! isset($roles[$role])) {
            throw new RuntimeException('Signataire inconnu pour ce document.');
        }
        if ($document->signature($role)) {
            throw new RuntimeException('Ce document est déjà signé à cet emplacement.');
        }
        $autorisation = $document->autorisationSignature($par, $role);
        if ($autorisation !== true) {
            throw new RuntimeException(is_string($autorisation) ? $autorisation : 'Vous ne pouvez pas signer à cet emplacement.');
        }
        if (! self::imageValide($image)) {
            throw new RuntimeException('Signature illisible : tracez votre signature puis validez.');
        }

        // Le nom du signataire : le compte connecté, sauf pour une signature recueillie à l'écran (patient, proche)
        $pourAutrui = in_array($role, ['patient'], true);
        $signataire = $pourAutrui ? trim((string) ($nom ?: $roles[$role]['nom'])) : ($role === 'medecin' ? 'Dr '.$par->name : $par->name);
        if ($signataire === '') {
            throw new RuntimeException('Indiquez le nom de la personne qui signe.');
        }

        return DB::transaction(function () use ($document, $role, $par, $image, $signataire, $memoriser, $pourAutrui, $ip, $roles) {
            $maintenant = now();
            $signature = $document->signatures()->create([
                'role' => $role,
                'user_id' => $par->id,
                'signataire_nom' => mb_substr($signataire, 0, 150),
                'image' => $image,
                'empreinte' => hash('sha256', implode('|', [$document::class, $document->getKey(), $role, $par->id, $signataire, $maintenant->toIso8601String(), $image])),
                'ip' => $ip,
                'signe_at' => $maintenant,
            ]);
            if ($memoriser && ! $pourAutrui) {
                $par->forceFill(['signature_image' => $image, 'signature_enregistree_at' => $maintenant])->save();
            }
            $this->journal->log('signature.ajoutee', sprintf('%s signé(e) : %s — %s%s',
                ucfirst($document->libelleDocument()), $roles[$role]['libelle'], $signataire, $pourAutrui ? ' (signature recueillie par '.$par->name.')' : ''),
                $document instanceof Dossier ? $document : null, $par, ['signature_id' => $signature->id, 'empreinte' => $signature->empreinte]);
            $document->unsetRelation('signatures');

            return $signature;
        });
    }
}
