<?php

namespace App\Models;

use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Paiement extends Model
{
    use Signable;

    public const MODES = [
        'especes' => 'Espèces',
        'carte' => 'Carte bancaire',
        'mobile_money' => 'Mobile Money',
        'cheque' => 'Chèque',
        'virement' => 'Virement',
    ];

    protected $fillable = ['numero_recu', 'facture_id', 'session_caisse_id', 'caissier_id', 'montant', 'mode', 'reference', 'total_facture_apres', 'reste_du_apres'];

    protected function casts(): array
    {
        return ['montant' => 'decimal:2', 'total_facture_apres' => 'decimal:2', 'reste_du_apres' => 'decimal:2'];
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(SessionCaisse::class, 'session_caisse_id');
    }

    public function caissier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caissier_id');
    }

    public function modeLabel(): string
    {
        return self::MODES[$this->mode] ?? $this->mode;
    }

    public static function prochainNumero(): string
    {
        $annee = now()->year;
        $dernier = static::where('numero_recu', 'like', "REC-{$annee}-%")->orderByDesc('id')->value('numero_recu');
        $seq = $dernier ? ((int) substr($dernier, -6)) + 1 : 1;

        return sprintf('REC-%d-%06d', $annee, $seq);
    }

    // ---------------------------------------------------------------- Signatures du reçu

    public function rolesSignature(): array
    {
        return [
            'caissier' => ['libelle' => 'Le caissier', 'nom' => $this->caissier?->name ?? ''],
            'patient' => ['libelle' => $this->facture?->estComptoir() ? 'Le client (pour acquit)' : 'Le patient (pour acquit)',
                'nom' => $this->facture ? ($this->facture->nomClient() === '—' ? '' : $this->facture->nomClient()) : ''],
        ];
    }

    public function autorisationSignature(User $user, string $role): bool|string
    {
        return match ($role) {
            'caissier' => $user->id === $this->caissier_id ?: 'Seul le caissier qui a encaissé signe ici.',
            // Le patient signe sur l'écran de la caisse
            'patient' => $user->hasRole('caissier') && ! $user->isSuperAdmin() ?: 'La signature du patient se recueille à la caisse.',
            default => 'Signataire inconnu.',
        };
    }

    public function libelleDocument(): string
    {
        return 'reçu '.$this->numero_recu;
    }
}
