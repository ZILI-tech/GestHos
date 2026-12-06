<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Facture;
use App\Models\FactureLigne;
use App\Models\MedicamentStock;
use App\Models\Paiement;
use App\Models\User;
use App\Models\VenteComptoir;
use App\Notifications\NotificationInterne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Vente au comptoir de la pharmacie (sans ordonnance).
 *
 * 1. Le pharmacien prépare la vente : les médicaments sortent du stock (FEFO, lots périmés exclus) et une facture
 *    « comptoir » (sans dossier patient, sans tiers-payant) est émise ; les caissiers sont prévenus.
 * 2. La caisse encaisse la facture dans sa session : la vente passe « payée » et la pharmacie est prévenue.
 * 3. Le pharmacien remet les médicaments au client.
 * Tant que rien n'est payé, la vente peut être annulée : les quantités reviennent dans leurs lots.
 */
class VenteComptoirService
{
    public function __construct(protected StockService $stock, protected FacturationService $facturation, protected JournalService $journal) {}

    /**
     * @param  array{client_nom:string, client_telephone?:?string, allergies?:?string}  $client
     * @param  array<int, array{medicament_stock_id:int|string, quantite:int|string}>  $lignes
     * @param  list<string>  $alertesAllergie  alertes d'allergie maintenues par le pharmacien
     */
    public function creer(array $client, array $lignes, User $pharmacien, array $alertesAllergie = []): VenteComptoir
    {
        // Un même médicament saisi sur deux lignes est regroupé
        $quantites = [];
        foreach ($lignes as $l) {
            $id = (int) $l['medicament_stock_id'];
            $quantites[$id] = ($quantites[$id] ?? 0) + (int) $l['quantite'];
        }
        $quantites = array_filter($quantites, fn ($q) => $q > 0);
        if ($quantites === []) {
            throw new RuntimeException('Ajoutez au moins un médicament à la vente.');
        }
        $medicaments = MedicamentStock::whereIn('id', array_keys($quantites))->get()->keyBy('id');

        return DB::transaction(function () use ($client, $quantites, $medicaments, $pharmacien, $alertesAllergie) {
            $maintenant = now();
            $facture = Facture::create([
                'numero' => Facture::prochainNumero(), 'dossier_id' => null, 'emise_par' => $pharmacien->id, 'statut' => 'emise',
                'total' => 0, 'taux_couverture' => 0, 'part_assurance' => 0, 'reste_a_charge' => 0, 'montant_paye' => 0, 'emise_at' => $maintenant,
            ]);
            $vente = VenteComptoir::create([
                'numero' => VenteComptoir::prochainNumero(), 'facture_id' => $facture->id, 'pharmacien_id' => $pharmacien->id,
                'client_nom' => trim($client['client_nom']), 'client_telephone' => filled($client['client_telephone'] ?? null) ? trim($client['client_telephone']) : null,
                'allergies' => filled($client['allergies'] ?? null) ? trim($client['allergies']) : null,
                'alertes_allergie' => $alertesAllergie ?: null, 'statut' => 'a_payer',
            ]);

            $total = 0.0;
            foreach ($quantites as $id => $q) {
                $m = $medicaments->get($id) ?? throw new RuntimeException('Médicament introuvable.');
                $prix = FacturationService::franc((float) $m->prix_unitaire);
                // Sortie FEFO immédiate : les médicaments sont mis de côté pour le client (refus si stock insuffisant)
                $this->stock->sortirFefo($m, $q, 'Vente au comptoir '.$vente->numero.' — '.$vente->client_nom, null, $pharmacien, $vente);
                FactureLigne::create([
                    'facture_id' => $facture->id, 'type' => 'medicament', 'categorie' => 'medicament', 'medicament_id' => $m->id,
                    'libelle' => $m->libelle(), 'quantite' => $q, 'prix_unitaire' => $prix, 'montant' => $prix * $q,
                    'taux_assurance' => null, 'part_assurance' => 0, 'ajoutee_at' => $maintenant,
                ]);
                $total += $prix * $q;
            }
            $facture->update(['total' => $total, 'reste_a_charge' => $total]);
            $vente->update(['total' => $total]);
            $this->facturation->evenement($facture, 'emission', 'Vente au comptoir '.$vente->numero.' préparée par la pharmacie', $total, $pharmacien,
                ['lignes' => $facture->lignes()->get()->map(fn ($l) => ['libelle' => $l->libelle, 'quantite' => $l->quantite, 'montant' => (float) $l->montant])->all()], null, $maintenant);

            $this->journal->log('pharmacie.vente_comptoir', sprintf('Vente au comptoir %s pour %s : %s (%s) — à encaisser à la caisse (facture %s)%s',
                $vente->numero, $vente->client_nom, $facture->lignes()->get()->map(fn ($l) => $l->libelle.' × '.$l->quantite)->implode(', '),
                FacturationService::montant($total), $facture->numero, $alertesAllergie ? ' — alerte d\'allergie maintenue : '.implode(' ', $alertesAllergie) : ''),
                null, $pharmacien, ['vente_id' => $vente->id, 'facture_id' => $facture->id]);

            Notification::send(User::role(Role::Caissier)->actifs()->get(), new NotificationInterne(
                'Vente au comptoir à encaisser',
                $vente->client_nom.' — '.$vente->numero.' : '.FacturationService::montant($total).' (pharmacie, '.$pharmacien->name.'). Facture '.$facture->numero.'.',
                route('caisse.factures.show', $facture), 'warning', 'comptoir'
            ));

            return $vente->refresh();
        });
    }

    /** Paiement encaissé à la caisse : une vente soldée passe « payée » et la pharmacie est prévenue de la remettre. */
    public function paiementEncaisse(Facture $facture, Paiement $paiement): void
    {
        $vente = VenteComptoir::where('facture_id', $facture->id)->first();
        if (! $vente || $vente->statut !== 'a_payer' || ! $facture->estSoldee()) {
            return;
        }
        $vente->update(['statut' => 'payee', 'payee_at' => now()]);
        Notification::send(User::role(Role::Pharmacien)->actifs()->get(), new NotificationInterne(
            'Vente payée — médicaments à remettre',
            $vente->client_nom.' a réglé la vente '.$vente->numero.' à la caisse (reçu '.$paiement->numero_recu.') : remettez-lui ses médicaments.',
            route('pharmacie.ventes.show', $vente), 'success', 'comptoir'
        ));
    }

    /** Remise des médicaments au client (après paiement). */
    public function remettre(VenteComptoir $vente, User $pharmacien): VenteComptoir
    {
        if ($vente->statut !== 'payee') {
            throw new RuntimeException($vente->statut === 'a_payer'
                ? 'Cette vente n\'est pas encore payée : le client doit d\'abord passer à la caisse.'
                : 'Cette vente est déjà '.($vente->statut === 'remise' ? 'remise au client.' : 'annulée.'));
        }
        $vente->update(['statut' => 'remise', 'remise_at' => now(), 'remise_par' => $pharmacien->id]);
        $this->journal->log('pharmacie.vente_remise', 'Vente au comptoir '.$vente->numero.' remise à '.$vente->client_nom, null, $pharmacien, ['vente_id' => $vente->id]);

        return $vente;
    }

    /** Annulation d'une vente pas encore payée : retour des médicaments dans leurs lots, facture annulée. */
    public function annuler(VenteComptoir $vente, User $pharmacien, ?string $motif = null): VenteComptoir
    {
        $vente->loadMissing('facture');
        if (! $vente->estAnnulable()) {
            throw new RuntimeException($vente->statut === 'a_payer'
                ? 'Un paiement a déjà été encaissé pour cette vente : elle ne peut plus être annulée.'
                : 'Seule une vente pas encore payée peut être annulée.');
        }

        return DB::transaction(function () use ($vente, $pharmacien, $motif) {
            $this->stock->reintegrerVente($vente, $pharmacien);
            if ($vente->facture) {
                $vente->facture->update(['statut' => 'annulee']);
                $this->facturation->evenement($vente->facture, 'annulation', 'Vente annulée par la pharmacie'.($motif ? ' — '.$motif : ''), (float) $vente->facture->total, $pharmacien);
            }
            $vente->update(['statut' => 'annulee', 'annulee_at' => now(), 'annulee_par' => $pharmacien->id, 'motif_annulation' => $motif]);
            $this->journal->log('pharmacie.vente_annulee', 'Vente au comptoir '.$vente->numero.' annulée ('.($motif ?: 'sans motif').') : médicaments remis en stock, facture '
                .$vente->facture?->numero.' annulée', null, $pharmacien, ['vente_id' => $vente->id]);
            Notification::send(User::role(Role::Caissier)->actifs()->get(), new NotificationInterne(
                'Vente au comptoir annulée',
                'La pharmacie a annulé la vente '.$vente->numero.' ('.$vente->client_nom.') : la facture '.$vente->facture?->numero.' n\'est plus à encaisser.',
                route('caisse.dashboard'), 'info', 'comptoir'
            ));

            return $vente;
        });
    }
}
