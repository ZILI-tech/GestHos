<?php

namespace App\Services;

use App\Models\MedicamentLot;
use App\Models\MedicamentStock;
use App\Models\MouvementStock;
use App\Models\Ordonnance;
use App\Models\User;
use App\Models\VenteComptoir;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Gestion des stocks de la pharmacie centrale : entrées de lots, sorties FEFO,
 * retrait des périmés, ajustements. Chaque opération est tracée dans mouvements_stock.
 */
class StockService
{
    public function __construct(protected JournalService $journal) {}

    /** Réception d'un nouveau lot (réapprovisionnement). */
    public function entreeLot(MedicamentStock $medicament, array $data, ?User $user = null): MedicamentLot
    {
        return DB::transaction(function () use ($medicament, $data, $user) {
            $lot = $medicament->lots()->create([
                'numero_lot' => $data['numero_lot'],
                'quantite_initiale' => $data['quantite'],
                'quantite' => $data['quantite'],
                'date_expiration' => $data['date_expiration'],
                'prix_achat' => $data['prix_achat'] ?? null,
                'fournisseur' => $data['fournisseur'] ?? null,
            ]);

            MouvementStock::create([
                'medicament_stock_id' => $medicament->id,
                'medicament_lot_id' => $lot->id,
                'user_id' => $user?->id ?? auth()->id(),
                'type_mouvement' => 'entree',
                'quantite' => $data['quantite'],
                'motif' => $data['motif'] ?? 'Réception lot '.$data['numero_lot'],
            ]);

            $medicament->recalculerStock();

            $this->journal->log('pharmacie.entree', sprintf('Réception de %d × %s (lot %s)', $data['quantite'], $medicament->nom_molecule, $data['numero_lot']), null, $user, [
                'medicament_id' => $medicament->id, 'lot' => $data['numero_lot'],
            ]);

            return $lot;
        });
    }

    /**
     * Sortie de stock selon la règle FEFO (premier périmé, premier sorti), lots périmés exclus.
     *
     * @return int quantité réellement sortie
     */
    public function sortirFefo(MedicamentStock $medicament, int $quantite, string $motif, ?Ordonnance $ordonnance = null, ?User $user = null, ?VenteComptoir $vente = null): int
    {
        if ($quantite <= 0) {
            return 0;
        }

        return DB::transaction(function () use ($medicament, $quantite, $motif, $ordonnance, $user, $vente) {
            $medicament = MedicamentStock::lockForUpdate()->findOrFail($medicament->id);

            $lots = $medicament->lots()
                ->where('quantite', '>', 0)
                ->whereDate('date_expiration', '>=', today())
                ->orderBy('date_expiration')
                ->lockForUpdate()
                ->get();

            $disponible = (int) $lots->sum('quantite');
            if ($disponible < $quantite) {
                throw new RuntimeException(sprintf(
                    'Stock utilisable insuffisant pour %s : %d demandé(s), %d disponible(s) (lots non périmés).',
                    $medicament->nom_molecule, $quantite, $disponible
                ));
            }

            $reste = $quantite;
            foreach ($lots as $lot) {
                if ($reste <= 0) {
                    break;
                }
                $prise = min($lot->quantite, $reste);
                $lot->decrement('quantite', $prise);
                $reste -= $prise;

                MouvementStock::create([
                    'medicament_stock_id' => $medicament->id,
                    'medicament_lot_id' => $lot->id,
                    'ordonnance_id' => $ordonnance?->id,
                    'vente_comptoir_id' => $vente?->id,
                    'user_id' => $user?->id ?? auth()->id(),
                    'type_mouvement' => 'sortie',
                    'quantite' => $prise,
                    'motif' => $motif.' (lot '.$lot->numero_lot.')',
                ]);
            }

            $medicament->recalculerStock();

            return $quantite;
        });
    }

    /**
     * Vente au comptoir annulée avant paiement : chaque quantité sortie revient dans son lot d'origine (mouvement
     * « retour »), le stock central est recalculé.
     */
    public function reintegrerVente(VenteComptoir $vente, ?User $user = null): void
    {
        DB::transaction(function () use ($vente, $user) {
            $sorties = $vente->mouvements()->where('type_mouvement', 'sortie')->with('lot', 'medicament')->get();
            foreach ($sorties as $m) {
                if ($m->lot) {
                    MedicamentLot::whereKey($m->lot->id)->lockForUpdate()->first()?->increment('quantite', $m->quantite);
                }
                MouvementStock::create([
                    'medicament_stock_id' => $m->medicament_stock_id,
                    'medicament_lot_id' => $m->medicament_lot_id,
                    'vente_comptoir_id' => $vente->id,
                    'user_id' => $user?->id ?? auth()->id(),
                    'type_mouvement' => 'retour',
                    'quantite' => $m->quantite,
                    'motif' => 'Vente '.$vente->numero.' annulée — retour en stock'.($m->lot ? ' (lot '.$m->lot->numero_lot.')' : ''),
                ]);
            }
            foreach ($sorties->pluck('medicament')->filter()->unique('id') as $medicament) {
                $medicament->recalculerStock();
            }
        });
    }

    /** Retire du stock un lot périmé (traçabilité "perime"). */
    public function retirerPerime(MedicamentLot $lot, ?User $user = null): void
    {
        DB::transaction(function () use ($lot, $user) {
            $qte = $lot->quantite;
            if ($qte <= 0) {
                return;
            }
            $lot->update(['quantite' => 0]);
            MouvementStock::create([
                'medicament_stock_id' => $lot->medicament_stock_id,
                'medicament_lot_id' => $lot->id,
                'user_id' => $user?->id ?? auth()->id(),
                'type_mouvement' => 'perime',
                'quantite' => $qte,
                'motif' => 'Retrait lot périmé '.$lot->numero_lot.' (exp. '.$lot->date_expiration->format('d/m/Y').')',
            ]);
            $lot->medicament->recalculerStock();

            $this->journal->log('pharmacie.perime', sprintf('Retrait de %d × %s périmé(s) (lot %s)', $qte, $lot->medicament->nom_molecule, $lot->numero_lot), null, $user);
        });
    }

    /** Ajustement d'inventaire d'un lot (quantité réelle constatée). */
    public function ajusterLot(MedicamentLot $lot, int $nouvelleQuantite, string $motif, ?User $user = null): void
    {
        DB::transaction(function () use ($lot, $nouvelleQuantite, $motif, $user) {
            $delta = $nouvelleQuantite - $lot->quantite;
            if ($delta === 0) {
                return;
            }
            $lot->update(['quantite' => $nouvelleQuantite]);
            MouvementStock::create([
                'medicament_stock_id' => $lot->medicament_stock_id,
                'medicament_lot_id' => $lot->id,
                'user_id' => $user?->id ?? auth()->id(),
                'type_mouvement' => 'ajustement',
                'quantite' => $delta,
                'motif' => $motif,
            ]);
            $lot->medicament->recalculerStock();
        });
    }

    /**
     * Délivrance d'une ordonnance : chaque ligne est servie en FEFO, partiellement si nécessaire.
     *
     * @param  array<int,int>  $quantites  [ligne_id => quantité à délivrer maintenant]
     */
    public function delivrerOrdonnance(Ordonnance $ordonnance, array $quantites, User $pharmacien): Ordonnance
    {
        return DB::transaction(function () use ($ordonnance, $quantites, $pharmacien) {
            $ordonnance->load('lignes.medicament', 'dossier.patient');

            foreach ($ordonnance->lignes as $ligne) {
                $q = (int) ($quantites[$ligne->id] ?? 0);
                if ($q <= 0) {
                    continue;
                }
                $q = min($q, $ligne->resteADelivrer());
                if ($q <= 0) {
                    continue;
                }
                $this->sortirFefo(
                    $ligne->medicament,
                    $q,
                    sprintf('Ordonnance #%d — %s', $ordonnance->id, $ordonnance->dossier->patient->name),
                    $ordonnance,
                    $pharmacien
                );
                $ligne->increment('quantite_delivree', $q);
            }

            $ordonnance->refresh()->load('lignes');
            $complete = $ordonnance->lignes->every(fn ($l) => $l->estComplete());
            $rien = $ordonnance->lignes->every(fn ($l) => $l->quantite_delivree === 0);

            $ordonnance->update([
                'statut' => $complete ? 'delivree' : ($rien ? 'en_attente' : 'partielle'),
                'delivree_par' => $pharmacien->id,
                'delivree_at' => $complete ? now() : $ordonnance->delivree_at,
            ]);

            $this->journal->log(
                $complete ? 'ordonnance.delivree' : 'ordonnance.partielle',
                sprintf('Ordonnance #%d %s par la pharmacie', $ordonnance->id, $complete ? 'délivrée intégralement' : 'délivrée partiellement'),
                $ordonnance->dossier,
                $pharmacien
            );

            return $ordonnance;
        });
    }
}
