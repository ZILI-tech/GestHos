<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\FactureLigne;
use App\Models\MedicamentStock;
use App\Models\Mutuelle;
use App\Models\Paiement;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Notifications\EvenementDossier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Facturation unifiée et tiers-payant (Module 6).
 *
 * Tous les montants sont en francs entiers (le FCFA n'a pas de centimes) : chaque ligne, la part de l'assurance et le
 * reste à charge sont arrondis au franc le plus proche (0,5 → 1), ce qui garantit qu'un reste dû peut toujours être
 * réglé avec un montant entier.
 *
 * Assurance : chaque ligne porte sa propre part (`facture_lignes.part_assurance`), calculée au moment où elle entre sur
 * la facture avec le taux de sa catégorie (consultation, hospitalisation, laboratoire, imagerie, médicament) ; un
 * médicament que le pharmacien a déclaré non remboursable (pour toutes les assurances ou pour la mutuelle de la facture)
 * a une part nulle. La part de la facture est la somme des parts de ses lignes. Un nouvel acte ajouté après un paiement
 * a donc sa propre part, sans toucher aux actes déjà réglés.
 */
class FacturationService
{
    public function __construct(protected JournalService $journal, protected HospitalisationService $hospitalisation) {}

    /** Colonnes de la part d'assurance par ligne présentes (migration 2026_10_26_000001 passée) ? */
    public static function partsParLigne(): bool
    {
        static $present = null;

        return $present ??= Schema::hasColumn('facture_lignes', 'part_assurance');
    }

    /** Arrondi au franc le plus proche (0,5 → 1). */
    public static function franc(float $montant): float
    {
        return (float) round($montant, 0, PHP_ROUND_HALF_UP);
    }

    /**
     * Facture unique du dossier : consultation + médicaments délivrés + examens réalisés + nuitées.
     *
     * - Première facturation : la facture est émise avec tous les actes.
     * - Facture pas encore payée : elle est remise à jour (les actes déjà présents gardent leur date d'ajout).
     * - Facture déjà (partiellement) payée ou soldée : rien n'est retiré ; les actes ajoutés depuis (ex. médicaments
     *   délivrés après le paiement) sont ajoutés à la même facture, en un nouveau lot horodaté. Le total, le reste à
     *   payer et le statut sont recalculés, et l'historique garde « avait / payé / restait / nouvel acte / total ».
     */
    public function genererPourDossier(Dossier $dossier, User $caissier): Facture
    {
        return DB::transaction(function () use ($dossier, $caissier) {
            $dossier->load('patient', 'ordonnances.lignes.medicament', 'examens', 'bloc');
            $facture = $dossier->factures()->where('statut', '!=', 'annulee')->with('lignes')->orderBy('id')->first();
            $tous = $this->lignesDossier($dossier);
            $dossier->forceFill(['a_facturer_depuis' => null])->saveQuietly();
            $maintenant = now();

            // 1. Première facture du dossier
            if (! $facture) {
                $facture = new Facture(['numero' => Facture::prochainNumero(), 'dossier_id' => $dossier->id]);
                $facture->fill(['emise_par' => $caissier->id, 'emise_at' => $maintenant, 'statut' => 'emise', 'montant_paye' => 0,
                    'total' => 0, 'part_assurance' => 0, 'reste_a_charge' => 0] + $this->couverturePatient($dossier->patient));
                $facture->save();
                $this->creerLignes($facture, $tous, $maintenant);
                $this->recalculer($facture);
                $this->evenement($facture, 'emission', 'Facture émise', (float) $facture->total, $caissier, ['lignes' => $this->resumeLignes($tous)]);
                $this->journal->log('facture.emise', sprintf('Facture %s émise : %s (reste à charge %s)', $facture->numero, self::montant((float) $facture->total), self::montant((float) $facture->reste_a_charge)), $dossier, $caissier, ['facture_id' => $facture->id]);

                return $facture->fresh('lignes');
            }

            $avant = $this->situation($facture);

            // 2. Facture pas encore payée : reconstruite à l'identique des actes du dossier
            if (! self::estVerrouillee($facture)) {
                $dates = [];
                foreach ($facture->lignes as $l) {
                    $dates[self::cleLigne($l->type, $l->libelle)] ??= $l->ajoutee_at ?? $facture->emise_at;
                }
                $nouveaux = $this->soustraireDejaFacture($tous, collect([$facture]));
                $facture->lignes()->delete();
                foreach ($tous as $l) {
                    $this->creerLignes($facture, [$l], $dates[self::cleLigne($l['type'], $l['libelle'])] ?? $maintenant);
                }
                if (self::partsParLigne()) {
                    // Parts recalculées lot par lot (arrondi au franc sur chaque lot)
                    $facture->load('lignes');
                    $lignes = $this->lignesOrdonnees($facture);
                    $this->affecterParts($facture, $lignes, 0.0);
                    $lignes->each(fn ($l) => $l->isDirty() ? $l->save() : null);
                }
                $facture->emise_par = $caissier->id;
                $this->recalculer($facture->fresh('lignes'));
                $facture->refresh();
                $ecart = (float) $facture->total - $avant['total'];
                if (abs($ecart) > 0.009 || $nouveaux !== []) {
                    $this->evenement($facture, 'ajout', $ecart >= 0 ? 'Nouveaux actes ajoutés à la facture' : 'Facture mise à jour', $ecart, $caissier,
                        ['lignes' => $this->resumeLignes($nouveaux), 'avant' => $avant]);
                    $this->journal->log('facture.mise_a_jour', sprintf('Facture %s mise à jour : %s → %s', $facture->numero, self::montant($avant['total']), self::montant((float) $facture->total)), $dossier, $caissier, ['facture_id' => $facture->id]);
                }

                return $facture->fresh('lignes');
            }

            // 3. Facture déjà encaissée : on ajoute seulement les nouveaux actes, en un lot horodaté
            $nouveaux = $this->soustraireDejaFacture($tous, collect([$facture]));
            if ($nouveaux === []) {
                return $facture;
            }
            $this->creerLignes($facture, $nouveaux, $maintenant);
            $this->recalculer($facture->fresh('lignes'));
            $facture->refresh();
            $ajout = (float) $facture->total - $avant['total'];
            $this->evenement($facture, 'ajout', 'Nouveaux actes ajoutés à la facture', $ajout, $caissier, ['lignes' => $this->resumeLignes($nouveaux), 'avant' => $avant]);
            $this->journal->log('facture.ajout', sprintf(
                'Facture %s : nouveaux actes %s. Avant : total %s, payé %s, restait %s. Désormais : total %s, reste à payer %s',
                $facture->numero, self::montant($ajout), self::montant($avant['total']), self::montant($avant['paye']), self::montant($avant['reste_du']),
                self::montant((float) $facture->total), self::montant($facture->resteDu())
            ), $dossier, $caissier, ['facture_id' => $facture->id]);

            return $facture->fresh('lignes');
        });
    }

    /**
     * Regroupe dans la première facture du dossier les autres factures non annulées (factures complémentaires d'une
     * version précédente) : lignes et paiements déplacés (numéros de reçu conservés), totaux recalculés.
     */
    public function regrouperFactures(int $dossierId): ?Facture
    {
        return DB::transaction(function () use ($dossierId) {
            $factures = Facture::where('dossier_id', $dossierId)->where('statut', '!=', 'annulee')->orderBy('id')->get();
            $principale = $factures->shift();
            if (! $principale || $factures->isEmpty()) {
                return $principale;
            }
            foreach ($factures as $f) {
                DB::table('facture_lignes')->where('facture_id', $f->id)->update(['facture_id' => $principale->id, 'ajoutee_at' => $f->emise_at ?? $f->created_at]);
                DB::table('paiements')->where('facture_id', $f->id)->update(['facture_id' => $principale->id]);
                DB::table('facture_evenements')->where('facture_id', $f->id)->delete();
                $principale->montant_paye = (float) $principale->montant_paye + (float) $f->montant_paye;
                $f->forceFill(['statut' => 'annulee', 'total' => 0, 'part_assurance' => 0, 'reste_a_charge' => 0, 'montant_paye' => 0])->saveQuietly();
                $this->journal->log('facture.regroupee', 'Facture '.$f->numero.' regroupée dans la facture '.$principale->numero.' (une facture par dossier)', $principale->dossier, null, ['facture_id' => $principale->id]);
            }
            $principale->save();
            DB::table('facture_evenements')->where('facture_id', $principale->id)->delete();
            $this->recalculer($principale->fresh('lignes'));
            $principale = $principale->fresh('lignes');
            $this->reconstituerHistorique($principale);

            return $principale;
        });
    }

    /** Situation d'une facture (pour l'historique « avant / après »). */
    public function situation(Facture $facture): array
    {
        return ['total' => (float) $facture->total, 'part_assurance' => (float) $facture->part_assurance,
            'reste_a_charge' => (float) $facture->reste_a_charge, 'paye' => (float) $facture->montant_paye, 'reste_du' => $facture->resteDu()];
    }

    /**
     * Couverture reprise de la fiche du patient à l'émission de la facture : sa mutuelle (taux par catégorie) si elle
     * est configurée — retrouvée aussi par son nom —, sinon l'organisme et le taux unique saisis sur sa fiche.
     */
    public function couverturePatient(User $patient): array
    {
        $base = ['assurance_nom' => $patient->assurance_nom, 'numero_assurance' => $patient->numero_assurance,
            'taux_couverture' => $patient->assurance_nom ? (int) $patient->taux_couverture : 0];
        if (! $patient->assurance_nom || ! self::partsParLigne()) {
            return $base;
        }
        $mutuelle = $patient->mutuelle_id ? Mutuelle::find($patient->mutuelle_id) : null;
        $mutuelle ??= Mutuelle::whereRaw('LOWER(nom) = ?', [mb_strtolower(trim($patient->assurance_nom))])->first();
        if (! $mutuelle?->actif) {
            return $base;
        }

        return ['assurance_nom' => $mutuelle->nom, 'numero_assurance' => $patient->numero_assurance, 'mutuelle_id' => $mutuelle->id,
            'assurance_mode' => 'categories', 'assurance_taux' => $mutuelle->taux(), 'taux_couverture' => 0];
    }

    protected function creerLignes(Facture $facture, array $lignes, $date): void
    {
        $nouvelles = [];
        foreach ($lignes as $l) {
            if (self::partsParLigne()) {
                $l['categorie'] ??= FactureLigne::categorieDuType($l['type'], null, $l['libelle']);
            } else {
                unset($l['categorie'], $l['medicament_id']);
            }
            $nouvelles[] = $facture->lignes()->make($l + ['montant' => self::franc($l['quantite'] * $l['prix_unitaire']), 'ajoutee_at' => $date]);
        }
        if (self::partsParLigne()) {
            $this->affecterParts($facture, collect($nouvelles));
        }
        foreach ($nouvelles as $ligne) {
            $ligne->save();
        }
    }

    /**
     * Calcule la part d'assurance de chaque ligne (sans enregistrer) et renvoie leur somme.
     *
     * - Taux (par catégorie ou unique) : part = montant × taux de la catégorie, arrondie au franc.
     * - Montant fixe : le plafond est consommé ligne après ligne, dans l'ordre ; $dejaPris = ce que les autres lignes de
     *   la facture en ont déjà pris (lu en base si null).
     * - Médicament non remboursable (toutes assurances) ou exclu par la mutuelle de la facture : part nulle.
     *
     * @param  \Illuminate\Support\Collection<int, FactureLigne>  $lignes
     */
    public function affecterParts(Facture $facture, $lignes, ?float $dejaPris = null): float
    {
        $plafond = $facture->assurance_nom && $facture->assurance_mode === 'montant' ? self::franc(max(0, (float) $facture->assurance_montant_fixe)) : null;
        if ($plafond !== null && $dejaPris === null) {
            $ids = $lignes->pluck('id')->filter()->all();
            $dejaPris = $facture->exists ? (float) $facture->lignes()->when($ids, fn ($q) => $q->whereNotIn('id', $ids))->sum('part_assurance') : 0.0;
        }
        $restant = $plafond !== null ? max(0, $plafond - (float) $dejaPris) : 0;
        $exclus = $this->medicamentsNonRembourses($facture, $lignes->pluck('medicament_id')->filter()->unique()->all());

        $somme = 0.0;
        $exactes = [];
        foreach ($lignes as $i => $l) {
            $categorie = $l->categorie ?? $l->categorieAssurance();
            $taux = ($categorie === 'medicament' && $l->medicament_id && isset($exclus[$l->medicament_id])) ? 0 : $facture->tauxCategorie($categorie);
            if ($plafond !== null) {
                $part = $taux > 0 ? min($restant, (float) $l->montant) : 0.0;
                $restant -= $part;
                $l->taux_assurance = $taux > 0 ? null : 0;
                $l->part_assurance = $part;
                $somme += $part;
            } else {
                $l->taux_assurance = $facture->assurance_nom ? $taux : null;
                $exactes[$i] = round((float) $l->montant * $taux / 100, 6);
            }
        }

        // Taux : la part de chaque lot (lignes ajoutées ensemble) est arrondie au franc sur le lot entier, puis répartie
        // sur ses lignes (plus forts restes) — 2 × 1 250 F à 25 % = 625 F, et non 313 + 313.
        if ($exactes) {
            $lots = [];
            foreach (array_keys($exactes) as $i) {
                $lots[optional($lignes[$i]->ajoutee_at)->format('Y-m-d H:i:s') ?? ''][] = $i;
            }
            foreach ($lots as $indices) {
                $cible = self::franc(array_sum(array_intersect_key($exactes, array_flip($indices))));
                $parts = [];
                foreach ($indices as $i) {
                    $parts[$i] = floor($exactes[$i]);
                }
                $restes = $indices;
                usort($restes, fn ($a, $b) => [$exactes[$b] - floor($exactes[$b]), (float) $lignes[$b]->montant] <=> [$exactes[$a] - floor($exactes[$a]), (float) $lignes[$a]->montant]);
                for ($k = 0, $manque = (int) round($cible - array_sum($parts)); $k < $manque && $k < count($restes); $k++) {
                    $parts[$restes[$k]]++;
                }
                foreach ($parts as $i => $part) {
                    $lignes[$i]->part_assurance = (float) $part;
                    $somme += $part;
                }
            }
        }

        return $somme;
    }

    /**
     * Médicaments (parmi $ids) qui ne sont pas remboursés sur cette facture : non remboursables pour toutes les assurances,
     * ou exclus par la mutuelle de la facture.
     *
     * @return array<int, true>
     */
    public function medicamentsNonRembourses(Facture $facture, array $ids): array
    {
        if (! $ids || ! $facture->assurance_nom) {
            return [];
        }
        $exclus = MedicamentStock::whereIn('id', $ids)->where('remboursable', false)->pluck('id')->all();
        if ($facture->mutuelle_id) {
            $exclus = array_merge($exclus, DB::table('mutuelle_medicament_exclus')->where('mutuelle_id', $facture->mutuelle_id)
                ->whereIn('medicament_stock_id', $ids)->pluck('medicament_stock_id')->all());
        }

        return array_fill_keys(array_map('intval', $exclus), true);
    }

    /** Lignes de la facture dans l'ordre où elles y sont entrées (lots chronologiques). */
    protected function lignesOrdonnees(Facture $facture)
    {
        return $facture->lignes->sortBy(fn ($l) => [($l->ajoutee_at ?? $facture->emise_at)?->timestamp ?? 0, $l->id])->values();
    }

    protected function resumeLignes(array $lignes): array
    {
        return array_map(fn ($l) => ['libelle' => $l['libelle'], 'quantite' => $l['quantite'], 'montant' => self::franc($l['quantite'] * $l['prix_unitaire'])], $lignes);
    }

    /**
     * Recalcule total, part d'assurance, reste à charge et statut à partir des lignes, sans toucher aux paiements reçus.
     */
    public function recalculer(Facture $facture): Facture
    {
        $facture->loadMissing('lignes');
        $total = (float) $facture->lignes->sum(fn ($l) => (float) $l->montant);
        // Somme des parts des lignes (chaque acte garde la part calculée à son ajout)
        $part = self::partsParLigne() && $facture->lignes->isNotEmpty()
            ? (float) $facture->lignes->sum(fn ($l) => (float) $l->part_assurance)
            : $this->calculerPartAssurance($facture, $total);
        $paye = (float) $facture->montant_paye;
        $reste = $total - $part;
        $solde = $reste - $paye <= 0.009;
        $facture->fill([
            'total' => $total,
            'part_assurance' => $part,
            'reste_a_charge' => $reste,
            'statut' => $solde ? 'payee' : ($paye > 0 ? 'partielle' : 'emise'),
            'payee_at' => $solde ? ($facture->payee_at ?? now()) : null,
        ]);
        if ($facture->assurance_mode === 'montant') {
            $facture->taux_couverture = $total > 0 ? (int) round($part / $total * 100) : 0;
        }
        $facture->save();

        return $facture;
    }

    /** Ajoute une entrée à l'historique de la facture, avec la situation après l'opération. */
    public function evenement(Facture $facture, string $type, string $libelle, float $montant, ?User $par = null, array $details = [], ?int $paiementId = null, $date = null): void
    {
        $facture->evenements()->create([
            'type' => $type, 'libelle' => $libelle, 'montant' => $montant,
            'total_apres' => (float) $facture->total, 'part_assurance_apres' => (float) $facture->part_assurance,
            'paye_apres' => (float) $facture->montant_paye, 'reste_du_apres' => $facture->resteDu(),
            'details' => $details ?: null, 'paiement_id' => $paiementId, 'user_id' => $par?->id, 'created_at' => $date ?? now(),
        ]);
    }

    /**
     * Reconstitue l'historique d'une facture existante (installation antérieure) : chaque lot d'actes puis chaque
     * paiement, dans l'ordre chronologique, avec la situation après chaque opération ; fige aussi la situation sur
     * chaque reçu.
     */
    public function reconstituerHistorique(Facture $facture): void
    {
        $facture->loadMissing('lignes');
        if ($facture->evenements()->exists()) {
            return;
        }
        $ops = [];
        foreach ($facture->lots() as $lot) {
            $date = $lot->first()->ajoutee_at ?? $facture->emise_at ?? $facture->created_at;
            $ops[] = ['date' => $date, 'ordre' => 0, 'lot' => $lot];
        }
        foreach (Paiement::where('facture_id', $facture->id)->orderBy('created_at')->orderBy('id')->get() as $p) {
            $ops[] = ['date' => $p->created_at, 'ordre' => 1, 'paiement' => $p];
        }
        usort($ops, fn ($a, $b) => [$a['date']->timestamp, $a['ordre']] <=> [$b['date']->timestamp, $b['ordre']]);

        $calc = new Facture($facture->only(['assurance_nom', 'assurance_mode', 'assurance_montant_fixe', 'assurance_taux', 'taux_couverture']));
        $parLigne = self::partsParLigne() && $facture->lignes->isNotEmpty();
        $total = 0.0;
        $partCumulee = 0.0;
        $paye = 0.0;
        $premier = true;
        foreach ($ops as $op) {
            if (isset($op['lot'])) {
                $partAvant = $parLigne ? $partCumulee : $this->calculerPartAssurance($calc, $total);
                $avant = ['total' => $total, 'part_assurance' => $partAvant, 'paye' => $paye, 'reste_du' => max(0, $total - $partAvant - $paye)];
                $montant = (float) $op['lot']->sum(fn ($l) => (float) $l->montant);
                $total += $montant;
                $partCumulee += (float) $op['lot']->sum(fn ($l) => (float) $l->part_assurance);
                $type = $premier ? 'emission' : 'ajout';
                $details = ['lignes' => $op['lot']->map(fn ($l) => ['libelle' => $l->libelle, 'quantite' => $l->quantite, 'montant' => (float) $l->montant])->values()->all()];
                if (! $premier) {
                    $details['avant'] = $avant;
                }
                $premier = false;
            } else {
                $p = $op['paiement'];
                $montant = (float) $p->montant;
                $paye += $montant;
                $type = 'paiement';
            }
            $part = $parLigne ? $partCumulee : $this->calculerPartAssurance($calc, $total);
            $resteDu = max(0, $total - $part - $paye);
            $facture->evenements()->create([
                'type' => $type,
                'libelle' => match ($type) {
                    'emission' => 'Facture émise',
                    'ajout' => 'Nouveaux actes ajoutés à la facture',
                    default => 'Paiement '.($op['paiement']->modeLabel()).' — reçu '.$op['paiement']->numero_recu,
                },
                'montant' => $montant, 'total_apres' => $total, 'part_assurance_apres' => $part, 'paye_apres' => $paye, 'reste_du_apres' => $resteDu,
                'details' => $type === 'paiement' ? null : $details, 'paiement_id' => $type === 'paiement' ? $op['paiement']->id : null,
                'user_id' => $type === 'paiement' ? $op['paiement']->caissier_id : $facture->emise_par, 'created_at' => $op['date'],
            ]);
            if ($type === 'paiement' && $op['paiement']->reste_du_apres === null) {
                $op['paiement']->forceFill(['total_facture_apres' => $total, 'reste_du_apres' => $resteDu])->saveQuietly();
            }
        }
    }

    /** Une facture encaissée (même en partie) ou soldée ne se modifie plus. */
    public static function estVerrouillee(Facture $facture): bool
    {
        return $facture->statut === 'partielle' || $facture->statut === 'payee' || (float) $facture->montant_paye > 0;
    }

    /**
     * Tous les actes facturables du dossier, à ce jour.
     *
     * @return array<int, array{type:string, libelle:string, quantite:int, prix_unitaire:float}>
     */
    public function lignesDossier(Dossier $dossier): array
    {
        $dossier->loadMissing('ordonnances.lignes.medicament', 'examens', 'bloc');
        $lignes = [];

        // Consultation (dès qu'un médecin a pris le patient en charge)
        if ($dossier->taken_at) {
            $lignes[] = ['type' => 'consultation', 'libelle' => 'Consultation médicale'.($dossier->bloc ? ' — '.$dossier->bloc->nom : ''),
                'quantite' => 1, 'prix_unitaire' => (float) config('gesthos.tarif_consultation')];
        }

        // Consultations de suivi : un rendez-vous honoré = une consultation
        foreach ($dossier->rendezVous()->where('statut', 'honore')->get() as $rdv) {
            $prix = (float) config('gesthos.tarif_consultation_suivi');
            if ($prix > 0) {
                $lignes[] = ['type' => 'suivi', 'libelle' => 'Consultation de suivi — rendez-vous du '.$rdv->date_prevue->format('d/m/Y'),
                    'quantite' => 1, 'prix_unitaire' => $prix];
            }
        }

        // Médicaments délivrés
        foreach ($dossier->ordonnances as $ord) {
            foreach ($ord->lignes as $l) {
                if ($l->quantite_delivree > 0) {
                    $lignes[] = ['type' => 'medicament', 'categorie' => 'medicament', 'medicament_id' => $l->medicament->id, 'libelle' => $l->medicament->libelle(),
                        'quantite' => $l->quantite_delivree, 'prix_unitaire' => (float) $l->medicament->prix_unitaire];
                }
            }
        }

        // Examens réalisés (publiés ou en cours)
        foreach ($dossier->examens->whereIn('statut', ['en_cours', 'publiee']) as $ex) {
            $lignes[] = ['type' => 'examen', 'categorie' => FactureLigne::categorieDuType('examen', $ex->type), 'libelle' => $ex->libelle.' ('.$ex->typeLabel().')',
                'quantite' => 1, 'prix_unitaire' => (float) $ex->prix];
        }

        // Hospitalisation : nuitées de chaque séjour (conservées même après libération du lit)
        foreach ($this->hospitalisation->lignesFacture($dossier) as $l) {
            $lignes[] = $l;
        }

        return $lignes;
    }

    /**
     * Actes du dossier qui ne figurent encore sur aucune facture encaissée (ce qu'il reste à facturer).
     *
     * @return array<int, array{type:string, libelle:string, quantite:int, prix_unitaire:float}>
     */
    public function resteAFacturer(Dossier $dossier): array
    {
        $verrouillees = $dossier->factures()->where('statut', '!=', 'annulee')->with('lignes')->get()->filter(fn (Facture $f) => self::estVerrouillee($f));

        return $this->soustraireDejaFacture($this->lignesDossier($dossier), $verrouillees);
    }

    /**
     * Situation financière du dossier avant la remise du dossier de sortie : factures non soldées, reste total à payer
     * et actes réalisés qui ne figurent encore sur aucune facture.
     *
     * @return array{factures: \Illuminate\Support\Collection, impayees: \Illuminate\Support\Collection, reste: float, non_factures: array, bloque: bool}
     */
    public function situationDossier(Dossier $dossier): array
    {
        $factures = $dossier->factures()->where('statut', '!=', 'annulee')->with('lignes', 'paiements', 'evenements')->orderBy('id')->get();
        $impayees = $factures->filter(fn (Facture $f) => $f->resteDu() > 0.009)->values();
        $nonFactures = $this->soustraireDejaFacture($this->lignesDossier($dossier), $factures);
        $reste = (float) $impayees->sum(fn (Facture $f) => $f->resteDu());

        return ['factures' => $factures, 'impayees' => $impayees, 'reste' => $reste, 'non_factures' => $nonFactures,
            'bloque' => $impayees->isNotEmpty() || $nonFactures !== []];
    }

    /** Retire des actes du dossier les quantités déjà portées sur les factures encaissées. */
    protected function soustraireDejaFacture(array $lignes, $verrouillees): array
    {
        if ($verrouillees->isEmpty()) {
            return $lignes;
        }
        $deja = [];
        foreach ($verrouillees as $f) {
            foreach ($f->lignes as $l) {
                $cle = self::cleLigne($l->type, $l->libelle);
                $deja[$cle] = ($deja[$cle] ?? 0) + (float) $l->quantite;
            }
        }
        $reste = [];
        foreach ($lignes as $l) {
            $cle = self::cleLigne($l['type'], $l['libelle']);
            $dejaFacture = min($deja[$cle] ?? 0, $l['quantite']);
            $deja[$cle] = ($deja[$cle] ?? 0) - $dejaFacture;
            if ($l['quantite'] - $dejaFacture > 0) {
                $reste[] = ['quantite' => $l['quantite'] - $dejaFacture] + $l;
            }
        }

        return $reste;
    }

    /** Identifie un acte d'une facture à l'autre (une consultation par dossier ; un séjour par lit et date d'entrée). */
    protected static function cleLigne(string $type, string $libelle): string
    {
        return match ($type) {
            'consultation' => 'consultation',
            'hospitalisation' => 'hospitalisation|'.preg_replace('/(, en cours| au [^)]*)\)$/u', ')', $libelle),
            default => $type.'|'.$libelle,
        };
    }

    /**
     * Signale à la caisse un acte à facturer (médicaments délivrés, examen réalisé, consultation, fin de soins, nuitées) :
     * le dossier remonte dans « Dossiers à facturer » et chaque caissier reçoit une notification.
     */
    public function signalerCaisse(Dossier $dossier, string $titre, string $message, ?string $niveau = null): void
    {
        $dossier->forceFill(['a_facturer_depuis' => $dossier->a_facturer_depuis ?? now()])->saveQuietly();
        $facture = $dossier->factures()->where('statut', '!=', 'annulee')->orderBy('id')->first();
        $niveau ??= ($facture || $dossier->statutMedicalFinal()) ? 'warning' : 'info';

        Notification::send(User::role(Role::Caissier)->actifs()->get(), EvenementDossier::pour(
            $dossier, $titre, $message.($facture ? ' — à ajouter à sa facture '.$facture->numero.'.' : ''), route('caisse.a-facturer'), $niveau
        ));
    }

    /** Montant formaté avec la devise (« 4 500 FCFA »). */
    public static function montant(float $montant): string
    {
        return number_format($montant, 0, ',', ' ').' '.config('gesthos.devise');
    }

    /**
     * Tiers-payant saisi à la caisse : assurance (mutuelle configurée ou saisie libre), n° d'assuré et prise en charge.
     *
     * Modes : « categories » (un taux par catégorie d'actes, repris de la mutuelle et ajustable), « taux » (un seul taux
     * pour tout) ou « montant » (montant fixe pour la facture). La part de chaque ligne est recalculée, puis le reste à
     * charge du patient ; refusé si le patient a déjà payé plus que son nouveau reste à charge.
     *
     * @param  array<string, int|float|string|null>  $tauxCategories  taux par catégorie (mode « categories »)
     */
    public function appliquerAssurance(Facture $facture, ?string $nom, ?string $numero, string $mode, float $valeur, User $caissier,
        bool $memoriser = false, array $tauxCategories = [], ?int $mutuelleId = null): Facture
    {
        if (! $facture->dossier_id) {
            throw new RuntimeException('Vente au comptoir : les médicaments vendus sans ordonnance ne passent pas par le tiers-payant.');
        }
        if (! in_array($facture->statut, ['emise', 'partielle', 'payee'], true)) {
            throw new RuntimeException('Cette facture ne peut plus être modifiée.');
        }
        if (! in_array($mode, ['taux', 'montant', 'categories'], true)) {
            throw new RuntimeException('Mode de prise en charge inconnu.');
        }
        $mutuelle = $mutuelleId ? Mutuelle::find($mutuelleId) : null;
        $nom = $mutuelle ? $mutuelle->nom : (filled($nom) ? trim($nom) : null);
        if (! $nom) {
            // Pas d'assurance : le patient paie la totalité
            $mode = 'taux';
            $valeur = 0;
            $numero = null;
            $tauxCategories = [];
        }
        if ($mode === 'taux' && ($valeur < 0 || $valeur > 100)) {
            throw new RuntimeException('Le taux de prise en charge doit être compris entre 0 et 100 %.');
        }
        if ($mode === 'montant' && $valeur < 0) {
            throw new RuntimeException('Le montant pris en charge doit être positif.');
        }
        $taux = [];
        if ($mode === 'categories') {
            foreach (array_keys(Mutuelle::CATEGORIES) as $c) {
                $t = $tauxCategories[$c] ?? ($mutuelle ? $mutuelle->taux()[$c] : 0);
                if (! is_numeric($t) || $t < 0 || $t > 100) {
                    throw new RuntimeException('Chaque taux de prise en charge doit être compris entre 0 et 100 %.');
                }
                $taux[$c] = (int) round((float) $t);
            }
        }

        return DB::transaction(function () use ($facture, $nom, $numero, $mode, $valeur, $caissier, $memoriser, $taux, $mutuelle) {
            $this->arrondirAuFranc($facture, $caissier);
            $facture->load('lignes');
            $total = (float) $facture->total;
            $facture->assurance_nom = $nom;
            $facture->numero_assurance = filled($numero) ? trim($numero) : null;
            $facture->assurance_mode = $mode;
            $facture->assurance_montant_fixe = $mode === 'montant' ? self::franc($valeur) : null;
            $facture->taux_couverture = $mode === 'taux' ? (int) round($valeur) : 0;
            if (self::partsParLigne()) {
                $facture->mutuelle_id = $nom ? $mutuelle?->id : null;
                $facture->assurance_taux = $mode === 'categories' ? $taux : null;
            }

            // Part de chaque ligne recalculée avec la nouvelle prise en charge (lignes enregistrées après contrôle)
            $lignes = $this->lignesOrdonnees($facture);
            $part = self::partsParLigne() && $lignes->isNotEmpty()
                ? $this->affecterParts($facture, $lignes, 0.0)
                : $this->calculerPartAssurance($facture, $total);
            $reste = $total - $part;
            if ($reste + 0.009 < (float) $facture->montant_paye) {
                throw new RuntimeException(sprintf(
                    'Impossible : le reste à charge (%s) serait inférieur à ce que le patient a déjà payé (%s).',
                    number_format($reste, 0, ',', ' '), number_format((float) $facture->montant_paye, 0, ',', ' ')
                ));
            }
            foreach ($lignes as $ligne) {
                if ($ligne->isDirty()) {
                    $ligne->save();
                }
            }
            if ($mode !== 'taux') {
                // Taux global équivalent (affiché dans les listes)
                $facture->taux_couverture = $total > 0 ? (int) round($part / $total * 100) : 0;
            }

            $facture->part_assurance = $part;
            $facture->reste_a_charge = $reste;
            $solde = $reste - (float) $facture->montant_paye <= 0.009;
            $facture->statut = $solde ? 'payee' : ((float) $facture->montant_paye > 0 ? 'partielle' : 'emise');
            $facture->payee_at = $solde ? ($facture->payee_at ?? now()) : null;
            $facture->assurance_saisie_par = $caissier->id;
            $facture->assurance_saisie_at = now();
            $facture->save();

            $this->evenement($facture, 'assurance', 'Prise en charge : '.$facture->assuranceLibelle(), $part, $caissier);

            if ($memoriser) {
                $patient = $facture->dossier->patient;
                $profil = ['assurance_nom' => $nom, 'numero_assurance' => $facture->numero_assurance];
                if (self::partsParLigne()) {
                    $profil['mutuelle_id'] = $nom ? $mutuelle?->id : null;
                }
                if ($mode === 'taux') {
                    $profil['taux_couverture'] = (int) round($valeur);
                } elseif ($mode === 'categories' && count(array_unique($taux)) === 1) {
                    $profil['taux_couverture'] = reset($taux);
                }
                $patient->update($profil);
            }

            $this->journal->log('facture.assurance', sprintf(
                'Tiers-payant de la facture %s : %s — part assurance %s %s (%s), reste à charge %s',
                $facture->numero, $nom ?? 'aucune assurance', number_format($part, 0, ',', ' '), config('gesthos.devise'),
                match ($mode) { 'taux' => $facture->taux_couverture.' %', 'montant' => 'montant fixe', default => Mutuelle::resumeTaux($taux) },
                number_format($reste, 0, ',', ' ')
            ), $facture->dossier, $caissier, ['facture_id' => $facture->id]);

            return $facture->fresh('lignes');
        });
    }

    /** Part prise en charge par l'assurance pour un total donné, selon le mode de la facture. */
    public function calculerPartAssurance(Facture $facture, float $total): float
    {
        if (! $facture->assurance_nom && $facture->assurance_mode === 'categories') {
            return 0.0;
        }
        if ($facture->assurance_mode === 'categories') {
            // Sans lignes, pas de catégorie : le taux le plus bas s'applique (cas théorique)
            return self::franc($total * min($facture->assurance_taux ?: [0]) / 100);
        }
        if ($facture->assurance_mode === 'montant') {
            return self::franc(min($total, max(0, (float) $facture->assurance_montant_fixe)));
        }

        return self::franc($total * max(0, min(100, (int) $facture->taux_couverture)) / 100);
    }

    /**
     * Ramène au franc entier une facture ouverte qui garde des centimes (factures émises avant l'arrondi au franc :
     * ex. part d'assurance de 45 % sur 5 050 F = 2 272,50 F, d'où un reste dû de 0,50 F impossible à régler).
     * Lignes, total, part d'assurance et reste à charge sont recalculés ; le statut suit les paiements déjà reçus.
     *
     * @return bool true si la facture a été corrigée
     */
    public function arrondirAuFranc(Facture $facture, ?User $par = null): bool
    {
        if (! in_array($facture->statut, ['emise', 'partielle'], true)) {
            return false;
        }
        $facture->loadMissing('lignes');
        $centimes = fn ($v) => abs((float) $v - round((float) $v)) > 0.000001;
        if (! $centimes($facture->total) && ! $centimes($facture->part_assurance) && ! $centimes($facture->reste_a_charge)
            && ! $facture->lignes->contains(fn ($l) => $centimes($l->montant))) {
            return false;
        }

        DB::transaction(function () use ($facture, $par) {
            $resteAvant = $facture->resteDu();
            $total = 0.0;
            foreach ($facture->lignes as $ligne) {
                $montant = self::franc((float) $ligne->montant);
                if (abs((float) $ligne->montant - $montant) > 0.000001) {
                    $ligne->update(['montant' => $montant]);
                }
                $total += $montant;
            }
            if ($facture->lignes->isEmpty()) {
                $total = self::franc((float) $facture->total);
            }
            if ($facture->assurance_mode === 'montant' && $facture->assurance_montant_fixe !== null) {
                $facture->assurance_montant_fixe = self::franc((float) $facture->assurance_montant_fixe);
            }
            $lignes = $this->lignesOrdonnees($facture);
            $parLigne = self::partsParLigne() && $lignes->isNotEmpty();
            $part = $parLigne ? $this->affecterParts($facture, $lignes, 0.0) : $this->calculerPartAssurance($facture, $total);
            $paye = (float) $facture->montant_paye;
            $reste = $total - $part;
            if ($reste < $paye) {
                // Ne jamais descendre sous ce que le patient a déjà payé
                $reste = $paye;
                $part = $total - $reste;
                if ($parLigne) {
                    $this->ajusterParts($lignes, $part);
                }
            }
            if ($parLigne) {
                $lignes->each(fn ($l) => $l->isDirty() ? $l->save() : null);
            }
            $solde = $paye >= $reste;
            $facture->fill([
                'total' => $total,
                'part_assurance' => $part,
                'reste_a_charge' => $reste,
                'statut' => $solde ? 'payee' : ($paye > 0 ? 'partielle' : 'emise'),
                'payee_at' => $solde ? (Paiement::where('facture_id', $facture->id)->max('created_at') ?? now()) : null,
            ]);
            if ($facture->assurance_mode === 'montant') {
                $facture->taux_couverture = $total > 0 ? (int) round($part / $total * 100) : 0;
            }
            $facture->save();

            $this->journal->log('facture.arrondi', sprintf(
                'Facture %s arrondie au franc : reste dû %s → %s %s%s',
                $facture->numero, number_format($resteAvant, 2, ',', ' '), number_format($facture->resteDu(), 0, ',', ' '), config('gesthos.devise'),
                $solde ? ' (facture soldée)' : ''
            ), $facture->dossier, $par, ['facture_id' => $facture->id]);
        });

        return true;
    }

    /** Ramène la somme des parts des lignes à $cible, franc par franc, en commençant par les plus grosses lignes. */
    protected function ajusterParts($lignes, float $cible): void
    {
        $ecart = $cible - (float) $lignes->sum(fn ($l) => (float) $l->part_assurance);
        $ordre = $lignes->sortByDesc(fn ($l) => (float) $l->montant)->values();
        for ($tour = 0; abs($ecart) >= 0.5 && $tour < 1000 && $ordre->isNotEmpty(); $tour++) {
            $l = $ordre[$tour % $ordre->count()];
            $pas = $ecart > 0 ? min(1, $ecart) : max(-1, $ecart);
            $nouvelle = (float) $l->part_assurance + $pas;
            if ($nouvelle >= 0 && $nouvelle <= (float) $l->montant) {
                $l->part_assurance = $nouvelle;
                $ecart -= $pas;
            }
        }
    }

    /**
     * Part de l'assurance et part du patient d'un lot d'actes (lignes ajoutées ensemble).
     *
     * @return array{montant: float, assurance: float, patient: float}
     */
    public static function partsDuLot($lot): array
    {
        $montant = (float) $lot->sum(fn ($l) => (float) $l->montant);
        $assurance = (float) $lot->sum(fn ($l) => (float) $l->part_assurance);

        return ['montant' => $montant, 'assurance' => $assurance, 'patient' => $montant - $assurance];
    }

    /** Enregistre un paiement dans la session de caisse ouverte du caissier. */
    public function encaisser(Facture $facture, SessionCaisse $session, float $montant, string $mode, ?string $reference, User $caissier): Paiement
    {
        if (! $session->estOuverte()) {
            throw new RuntimeException('La session de caisse est fermée.');
        }
        $montant = self::franc($montant);
        if ($montant <= 0) {
            throw new RuntimeException('Le montant doit être positif.');
        }
        if ($this->arrondirAuFranc($facture, $caissier) && $facture->estSoldee()) {
            throw new RuntimeException('Cette facture vient d\'être arrondie au franc et elle est maintenant soldée : il ne reste rien à payer.');
        }
        $reste = $facture->resteDu();
        if ($montant > $reste + 0.009) {
            throw new RuntimeException(sprintf('Le montant (%s) dépasse le reste dû (%s).', number_format($montant, 0, ',', ' '), number_format($reste, 0, ',', ' ')));
        }

        return DB::transaction(function () use ($facture, $session, $montant, $mode, $reference, $caissier) {
            $paiement = Paiement::create([
                'numero_recu' => Paiement::prochainNumero(),
                'facture_id' => $facture->id,
                'session_caisse_id' => $session->id,
                'caissier_id' => $caissier->id,
                'montant' => $montant,
                'mode' => $mode,
                'reference' => $reference,
            ]);

            $facture->montant_paye = (float) $facture->montant_paye + $montant;
            $solde = $facture->resteDu() <= 0.009;
            $facture->statut = $solde ? 'payee' : 'partielle';
            $facture->payee_at = $solde ? now() : null;
            $facture->save();

            $session->increment('total_encaisse', $montant);
            // Situation figée sur le reçu + historique de la facture
            $paiement->forceFill(['total_facture_apres' => (float) $facture->total, 'reste_du_apres' => $facture->resteDu()])->saveQuietly();
            $this->evenement($facture, 'paiement', 'Paiement '.$paiement->modeLabel().' — reçu '.$paiement->numero_recu, $montant, $caissier, [], $paiement->id);

            $this->journal->log('paiement.encaisse', sprintf('Paiement %s de %s %s (%s) sur facture %s — %s', $paiement->numero_recu, number_format($montant, 0, ',', ' '), config('gesthos.devise'), Paiement::MODES[$mode] ?? $mode, $facture->numero, $solde ? 'facture soldée' : 'reste '.number_format($facture->resteDu(), 0, ',', ' ')), $facture->dossier, $caissier, ['paiement_id' => $paiement->id]);

            // Vente au comptoir soldée : la pharmacie remet les médicaments
            if (! $facture->dossier_id) {
                app(VenteComptoirService::class)->paiementEncaisse($facture, $paiement);
            }

            return $paiement;
        });
    }

    public function ouvrirSession(User $caissier, float $fondInitial): SessionCaisse
    {
        if ($caissier->sessionsCaisse()->where('statut', 'ouverte')->exists()) {
            throw new RuntimeException('Une session de caisse est déjà ouverte.');
        }
        $s = SessionCaisse::create([
            'caissier_id' => $caissier->id,
            'statut' => 'ouverte',
            'fond_initial' => $fondInitial,
            'ouverte_at' => now(),
        ]);
        $this->journal->log('caisse.ouverture', sprintf('Ouverture de caisse (fond initial %s %s)', number_format($fondInitial, 0, ',', ' '), config('gesthos.devise')), null, $caissier, ['session_id' => $s->id]);

        return $s;
    }

    public function fermerSession(SessionCaisse $session, float $montantCompte, ?string $notes, User $caissier): SessionCaisse
    {
        if (! $session->estOuverte()) {
            throw new RuntimeException('Cette session est déjà fermée.');
        }
        $theorique = $session->especesTheoriques();
        $session->update([
            'statut' => 'fermee',
            'montant_compte' => $montantCompte,
            'ecart' => round($montantCompte - $theorique, 2),
            'notes' => $notes,
            'fermee_at' => now(),
        ]);
        $this->journal->log('caisse.fermeture', sprintf('Fermeture de caisse : encaissé %s, écart espèces %s', number_format($session->total_encaisse, 0, ',', ' '), number_format($session->ecart, 0, ',', ' ')), null, $caissier, ['session_id' => $session->id]);

        // Moins d'espèces que le fond de départ : alerte rouge à la comptabilité et à la direction
        if ($session->sousFondInitial()) {
            $manque = (float) $session->fond_initial - (float) $session->montant_compte;
            $message = sprintf('Caisse de %s fermée le %s : %s comptés pour un fond initial de %s, il manque %s sur le fond (écart total avec les espèces attendues : %s).',
                $caissier->name, now()->format('d/m/Y à H:i'), self::montant((float) $session->montant_compte), self::montant((float) $session->fond_initial),
                self::montant($manque), self::montant((float) $session->ecart));
            $this->journal->log('caisse.alerte', 'Alerte : '.$message, null, $caissier, ['session_id' => $session->id]);
            Notification::send(User::query()->whereIn('role', [Role::Comptable->value, Role::SuperAdmin->value])->actifs()->get(),
                new \App\Notifications\NotificationInterne('Caisse fermée sous le fond initial', $message, route('compta.sessions.index'), 'danger', 'caisse'));
        }

        return $session;
    }
}
