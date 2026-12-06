<?php

namespace Database\Seeders;

use App\Enums\Gravite;
use App\Enums\StatutDossier;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\Garde;
use App\Models\MedicamentStock;
use App\Models\User;
use App\Services\CodeGenerator;
use App\Services\FacturationService;
use App\Services\JournalService;
use App\Services\StockService;
use App\Services\TriageService;
use Illuminate\Database\Seeder;

/**
 * Jeu de démonstration : un dossier à chaque étape du parcours patient.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Dossier::exists()) {
            return; // déjà peuplé
        }

        $codes = app(CodeGenerator::class);
        $triage = app(TriageService::class);
        $journal = app(JournalService::class);
        $stock = app(StockService::class);
        $facturation = app(FacturationService::class);

        $u = fn (string $email) => User::where('email', $email)->firstOrFail();
        $secretaire = $u('secretariat@gesthos.tg');
        $drUrg = $u('medecin@gesthos.tg');
        $drMed = $u('lawson@gesthos.tg');
        $drPed = $u('agbodjan@gesthos.tg');
        $pharmacien = $u('pharmacie@gesthos.tg');
        $labo = $u('labo@gesthos.tg');
        $caissier = $u('caisse@gesthos.tg');

        // Gardes en cours pour rendre les blocs "vivants"
        foreach ([$drUrg, $drMed, $drPed, $secretaire, $pharmacien] as $s) {
            Garde::create(['user_id' => $s->id, 'bloc_id' => $s->bloc_id, 'arrivee_at' => now()->subHours(2)]);
        }

        $creer = function (User $patient, string $texte, Gravite $g, StatutDossier $statut, array $extra = []) use ($codes, $triage, $journal) {
            $d = Dossier::create([
                'patient_id' => $patient->id, 'code_acces' => $codes->codeAccesPatient(), 'pin' => $codes->pin(),
                'statut' => $statut, 'mode_admission' => 'en_ligne', 'gravite_declaree' => $g,
                'created_at' => now()->subHours(rand(1, 6)),
            ] + $extra);
            $d->symptomes()->create(['description' => $texte, 'gravite' => $g->value, 'source' => 'clavier']);
            $d->load('symptomes', 'patient');
            $triage->appliquer($d);
            $d->save();
            $journal->log('dossier.cree', 'Pré-enregistrement en ligne, code '.$d->code_acces.' généré', $d, $patient);

            return $d;
        };

        // 1. Pré-enregistré : attend au secrétariat
        $creer($u('gbedema@example.tg'), 'Maux de tête depuis 3 jours, fatigue, légère fièvre le soir.', Gravite::Moyenne, StatutDossier::PreEnregistre);

        // 2. Admis, à orienter (pédiatrie attendue)
        $d2 = $creer($u('ametepe@example.tg'), 'Mon fils de 2 ans a une forte fièvre à 39,5 depuis hier, il vomit et refuse de manger.', Gravite::Elevee, StatutDossier::Admis, ['admitted_at' => now()->subMinutes(25), 'secretaire_id' => $secretaire->id]);
        $journal->log('dossier.admis', 'Patient accueilli au secrétariat (code '.$d2->code_acces.')', $d2, $secretaire);

        // 3. Orienté vers les urgences, en attente d'un médecin
        $urg = Bloc::where('code', 'URG')->first();
        $d3 = $creer($u('sodji@example.tg'), 'Douleur thoracique oppressante depuis 1 heure, essoufflement, sueurs. Hypertendu connu.', Gravite::Critique, StatutDossier::Oriente, [
            'admitted_at' => now()->subMinutes(40), 'oriented_at' => now()->subMinutes(30), 'bloc_id' => $urg->id, 'secretaire_id' => $secretaire->id,
        ]);
        $journal->log('dossier.oriente', 'Orientation vers Urgences (suggestion IA validée)', $d3, $secretaire);

        // 4. En cours de traitement en médecine générale : constantes, ordonnance délivrée, examen publié
        $med = Bloc::where('code', 'MED')->first();
        $d4 = $creer($u('patient@gesthos.tg'), 'Fièvre à 39 avec frissons depuis 2 jours, courbatures, maux de tête. Retour de zone impaludée.', Gravite::Elevee, StatutDossier::EnCours, [
            'admitted_at' => now()->subHours(3), 'oriented_at' => now()->subHours(3)->addMinutes(10), 'taken_at' => now()->subHours(2)->addMinutes(30),
            'statut_medical_at' => now()->subHours(2)->addMinutes(30), 'bloc_id' => $med->id, 'medecin_id' => $drMed->id, 'secretaire_id' => $secretaire->id,
            'observations' => 'Patient fébrile 39,2 °C, conscient, orienté. Pas de signe de gravité neurologique. Splénomégalie modérée.',
            'diagnostic' => 'Accès palustre simple', 'code_cim' => '1F40', 'libelle_cim' => 'Paludisme à Plasmodium falciparum',
        ]);
        $d4->constantes()->create(['user_id' => $drMed->id, 'tension_systolique' => 125, 'tension_diastolique' => 80, 'temperature' => 39.2, 'pouls' => 96, 'saturation' => 97, 'poids' => 72]);
        $journal->log('statut.en_cours', 'Prise en charge par le Dr '.$drMed->name.' — statut : En cours de traitement', $d4, $drMed);
        $ord = $d4->ordonnances()->create(['medecin_id' => $drMed->id, 'statut' => 'en_attente', 'notes' => 'Prendre avec un repas. Revenir si vomissements.']);
        $ord->lignes()->create(['medicament_stock_id' => MedicamentStock::where('code_barre', '340093000005')->value('id'), 'quantite' => 6, 'posologie' => '4 cp matin et soir', 'duree' => '3 jours']);
        $ord->lignes()->create(['medicament_stock_id' => MedicamentStock::where('code_barre', '340093000001')->value('id'), 'quantite' => 12, 'posologie' => '1 cp × 3/j si fièvre', 'duree' => '4 jours']);
        $journal->log('ordonnance.emise', 'Ordonnance #'.$ord->id.' émise (2 lignes) et transmise à la pharmacie', $d4, $drMed);
        $stock->delivrerOrdonnance($ord, $ord->lignes->pluck('quantite', 'id')->all(), $pharmacien);
        $ex = $d4->examens()->create(['medecin_id' => $drMed->id, 'type' => 'laboratoire', 'libelle' => 'Goutte épaisse / Test paludisme', 'priorite' => 'urgente', 'prix' => 2500, 'statut' => 'publiee',
            'laborantin_id' => $labo->id, 'prise_en_charge_at' => now()->subHours(2), 'publiee_at' => now()->subHour(),
            'resultat' => 'Goutte épaisse POSITIVE — Plasmodium falciparum, parasitémie 2 %.', 'interpretation' => 'Accès palustre confirmé.']);
        $journal->log('examen.publie', 'Compte-rendu publié : '.$ex->libelle, $d4, $labo);
        $d4->examens()->create(['medecin_id' => $drMed->id, 'type' => 'laboratoire', 'libelle' => 'NFS (Numération Formule Sanguine)', 'priorite' => 'normale', 'prix' => 5000, 'statut' => 'en_attente']);

        // 5. Guéri mais en suivi (pédiatrie), à remettre par le secrétariat, à facturer
        $ped = Bloc::where('code', 'PED')->first();
        $d5 = $creer($u('adjo@example.tg'), 'Toux sèche persistante depuis une semaine, sifflements la nuit, essoufflement à l\'effort.', Gravite::Moyenne, StatutDossier::GueriSuivi, [
            'admitted_at' => now()->subHours(5), 'oriented_at' => now()->subHours(5)->addMinutes(8), 'taken_at' => now()->subHours(4), 'statut_medical_at' => now()->subMinutes(20),
            'bloc_id' => $med->id, 'medecin_id' => $drMed->id, 'secretaire_id' => $secretaire->id,
            'observations' => 'Sibilants bilatéraux, SpO2 95 %. Crise d\'asthme modérée.', 'diagnostic' => 'Exacerbation d\'asthme', 'code_cim' => 'CA23', 'libelle_cim' => 'Asthme',
            'compte_rendu' => 'Nébulisation réalisée, amélioration nette. Traitement de fond à réévaluer.', 'consignes_sortie' => 'Éviter la fumée et l\'effort intense. Revenir en urgence si gêne respiratoire.',
            'prochain_rdv' => now()->addDays(7)->setTime(9, 0),
        ]);
        $ord5 = $d5->ordonnances()->create(['medecin_id' => $drMed->id, 'statut' => 'en_attente']);
        $ord5->lignes()->create(['medicament_stock_id' => MedicamentStock::where('code_barre', '340093000010')->value('id'), 'quantite' => 1, 'posologie' => '2 bouffées si gêne', 'duree' => '1 mois']);
        $journal->log('statut.gueri_suivi', 'Statut qualifié : Guéri mais en suivi', $d5, $drMed);

        // 6. Dossier clos et facturé (historique)
        $d6 = Dossier::create([
            'patient_id' => $u('patient@gesthos.tg')->id, 'code_acces' => $codes->codeAccesPatient(), 'pin' => $codes->pin(),
            'statut' => StatutDossier::Clos, 'mode_admission' => 'direct', 'gravite_declaree' => Gravite::Faible, 'gravite_ia' => Gravite::Faible, 'score_ia' => 15,
            'admitted_at' => now()->subDays(20), 'oriented_at' => now()->subDays(20)->addMinutes(5), 'taken_at' => now()->subDays(20)->addMinutes(30),
            'statut_medical_at' => now()->subDays(20)->addHour(), 'closed_at' => now()->subDays(20)->addMinutes(80),
            'bloc_id' => $med->id, 'medecin_id' => $drMed->id, 'secretaire_id' => $secretaire->id, 'motif_admission' => 'Renouvellement de traitement, certificat médical',
            'diagnostic' => 'Contrôle de routine', 'compte_rendu' => 'Examen clinique normal. Certificat délivré.', 'created_at' => now()->subDays(20),
        ]);
        $d6->symptomes()->create(['description' => 'Contrôle de routine, renouvellement du traitement habituel.', 'gravite' => 'faible', 'source' => 'secretariat']);
        $journal->log('dossier.clos', 'Dossier remis au patient et clos', $d6, $secretaire);
        $session = $facturation->ouvrirSession($caissier, 20000);
        $f6 = $facturation->genererPourDossier($d6, $caissier);
        if ($f6->resteDu() > 0) {
            $facturation->encaisser($f6, $session, $f6->resteDu(), 'mobile_money', 'TM-8891', $caissier);
        }
    }
}
