<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MouvementStock extends Model
{
    protected $table = 'mouvements_stock';

    public const TYPES = [
        'entree' => ['label' => 'Entrée', 'color' => 'emerald', 'sign' => '+'],
        'sortie' => ['label' => 'Sortie', 'color' => 'red', 'sign' => '-'],
        'perime' => ['label' => 'Périmé retiré', 'color' => 'orange', 'sign' => '-'],
        'ajustement' => ['label' => 'Ajustement', 'color' => 'amber', 'sign' => '±'],
        'retour' => ['label' => 'Retour en stock', 'color' => 'sky', 'sign' => '+'],
    ];

    protected $fillable = [
        'medicament_stock_id', 'medicament_lot_id', 'ordonnance_id', 'vente_comptoir_id', 'user_id', 'type_mouvement', 'quantite', 'motif',
    ];

    public function medicament(): BelongsTo
    {
        return $this->belongsTo(MedicamentStock::class, 'medicament_stock_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(MedicamentLot::class, 'medicament_lot_id');
    }

    public function ordonnance(): BelongsTo
    {
        return $this->belongsTo(Ordonnance::class);
    }

    public function venteComptoir(): BelongsTo
    {
        return $this->belongsTo(VenteComptoir::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type_mouvement]['label'] ?? $this->type_mouvement;
    }

    public function typeColor(): string
    {
        return self::TYPES[$this->type_mouvement]['color'] ?? 'slate';
    }

    public function sign(): string
    {
        return self::TYPES[$this->type_mouvement]['sign'] ?? '';
    }
}
