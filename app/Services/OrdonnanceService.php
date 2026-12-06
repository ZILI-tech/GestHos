<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Ordonnance;
use App\Models\User;
use App\Notifications\EvenementDossier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Modification d'une ordonnance par le médecin après sa validation.
 *
 * Tant qu'elle n'est pas annulée, le médecin peut changer quantités, posologies et durées, ajouter ou retirer des
 * lignes. Ce qui a déjà été délivré par la pharmacie reste acquis (et facturé) : une ligne délivrée ne peut pas être
 * retirée ni descendre sous la quantité délivrée, et son médicament ne change plus. La pharmacie est notifiée et
 * l'ordonnance revient dans sa file s'il reste quelque chose à délivrer.
 */
class OrdonnanceService
{
    public function __construct(protected JournalService $journal) {}

    /**
     * @param  array<int, array{id?:int|string|null, medicament_stock_id:int|string, quantite:int|string, posologie?:?string, duree?:?string}>  $lignes
     */
    public function modifier(Ordonnance $ordonnance, array $lignes, ?string $notes, User $medecin): Ordonnance
    {
        if (! $ordonnance->estModifiable()) {
            throw new RuntimeException('Une ordonnance annulée ne peut plus être modifiée.');
        }
        if ($lignes === []) {
            throw new RuntimeException('L\'ordonnance doit garder au moins une ligne. Pour l\'abandonner, annulez-la.');
        }

        return DB::transaction(function () use ($ordonnance, $lignes, $notes, $medecin) {
            $ordonnance->load('lignes.medicament', 'dossier.patient');
            $existantes = $ordonnance->lignes->keyBy('id');
            $gardees = [];
            $changements = [];

            foreach ($lignes as $saisie) {
                $id = isset($saisie['id']) && $saisie['id'] !== '' ? (int) $saisie['id'] : null;
                $qte = (int) $saisie['quantite'];
                $donnees = [
                    'medicament_stock_id' => (int) $saisie['medicament_stock_id'],
                    'quantite' => $qte,
                    'posologie' => filled($saisie['posologie'] ?? null) ? trim($saisie['posologie']) : null,
                    'duree' => filled($saisie['duree'] ?? null) ? trim($saisie['duree']) : null,
                ];

                if ($id !== null) {
                    $ligne = $existantes->get($id);
                    if (! $ligne) {
                        throw new RuntimeException('Ligne d\'ordonnance inconnue.');
                    }
                    $gardees[] = $id;
                    if ($ligne->quantite_delivree > 0 && $donnees['medicament_stock_id'] !== $ligne->medicament_stock_id) {
                        throw new RuntimeException($ligne->medicament->libelle().' a déjà été délivré : le médicament ne peut plus être changé (ajoutez une nouvelle ligne).');
                    }
                    if ($qte < $ligne->quantite_delivree) {
                        throw new RuntimeException(sprintf('%s : la pharmacie en a déjà délivré %d, la quantité ne peut pas être inférieure.', $ligne->medicament->libelle(), $ligne->quantite_delivree));
                    }
                    $avant = $ligne->only(['medicament_stock_id', 'quantite', 'posologie', 'duree']);
                    $ligne->fill($donnees);
                    if ($ligne->isDirty()) {
                        $ligne->save();
                        $libelle = $ligne->load('medicament')->medicament->libelle();
                        $changements[] = $avant['medicament_stock_id'] !== $ligne->medicament_stock_id
                            ? $libelle.' × '.$qte.' (remplace un autre médicament)'
                            : ($avant['quantite'] !== $qte ? sprintf('%s : %d → %d', $libelle, $avant['quantite'], $qte) : $libelle.' : posologie / durée');
                    }
                } else {
                    $nouvelle = $ordonnance->lignes()->create($donnees);
                    $changements[] = '+ '.$nouvelle->load('medicament')->medicament->libelle().' × '.$qte;
                }
            }

            foreach ($existantes as $id => $ligne) {
                if (in_array($id, $gardees, true)) {
                    continue;
                }
                if ($ligne->quantite_delivree > 0) {
                    throw new RuntimeException(sprintf('%s a déjà été délivré (%d) : la ligne ne peut pas être retirée.', $ligne->medicament->libelle(), $ligne->quantite_delivree));
                }
                $changements[] = '− '.$ligne->medicament->libelle();
                $ligne->delete();
            }

            $notes = filled($notes) ? trim($notes) : null;
            if ($notes !== $ordonnance->notes) {
                $changements[] = 'notes';
            }
            if ($changements === []) {
                throw new RuntimeException('Aucune modification à enregistrer.');
            }

            $ordonnance->load('lignes');
            $complete = $ordonnance->lignes->every(fn ($l) => $l->estComplete());
            $rien = $ordonnance->lignes->every(fn ($l) => $l->quantite_delivree === 0);
            $ordonnance->update([
                'notes' => $notes,
                'statut' => $complete ? 'delivree' : ($rien ? 'en_attente' : 'partielle'),
                'delivree_at' => $complete ? ($ordonnance->delivree_at ?? now()) : null,
                'modifiee_at' => now(),
                'modifiee_par' => $medecin->id,
            ]);

            $resume = implode(' ; ', $changements);
            $dossier = $ordonnance->dossier;
            $this->journal->log('ordonnance.modifiee', 'Ordonnance #'.$ordonnance->id.' modifiée par le Dr '.$medecin->name.' : '.$resume, $dossier, $medecin, ['ordonnance_id' => $ordonnance->id]);
            Notification::send(User::role(Role::Pharmacien)->actifs()->get(), EvenementDossier::pour($dossier, 'Ordonnance modifiée',
                'Ordonnance #'.$ordonnance->id.' de '.$dossier->patient->name.' ('.$dossier->code_acces.') modifiée par le Dr '.$medecin->name.' : '.$resume
                .($complete ? '' : '. À (re)délivrer.'), route('pharmacie.ordonnances.show', $ordonnance), 'warning'));

            return $ordonnance->fresh('lignes.medicament');
        });
    }

    /** Annule une ordonnance dont rien n'a encore été délivré. */
    public function annuler(Ordonnance $ordonnance, User $medecin): Ordonnance
    {
        $ordonnance->load('lignes', 'dossier.patient');
        if (! $ordonnance->estAnnulable()) {
            throw new RuntimeException('Cette ordonnance a déjà été (en partie) délivrée : modifiez-la au lieu de l\'annuler.');
        }
        $ordonnance->update(['statut' => 'annulee', 'modifiee_at' => now(), 'modifiee_par' => $medecin->id]);
        $dossier = $ordonnance->dossier;
        $this->journal->log('ordonnance.annulee', 'Ordonnance #'.$ordonnance->id.' annulée par le Dr '.$medecin->name, $dossier, $medecin, ['ordonnance_id' => $ordonnance->id]);
        Notification::send(User::role(Role::Pharmacien)->actifs()->get(), EvenementDossier::pour($dossier, 'Ordonnance annulée',
            'Ordonnance #'.$ordonnance->id.' de '.$dossier->patient->name.' ('.$dossier->code_acces.') annulée par le Dr '.$medecin->name.' : ne pas délivrer.', route('pharmacie.ordonnances.show', $ordonnance), 'warning'));

        return $ordonnance;
    }
}
