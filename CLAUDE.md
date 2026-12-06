# GestHos — guide pour les agents

Application Laravel 13 (PHP 8.4, MySQL, Blade + Tailwind 3 + Alpine) qui implémente le cahier des
charges `cahier_des_charges_gesthos.pdf`. Lire `README.md` pour le démarrage et les comptes de démo.

## Environnement (poste Windows / WAMP)

- PHP n'est pas dans le PATH : utiliser `C:\wamp64\bin\php\php8.4.0\php.exe` (l'avertissement xdebug
  au démarrage est sans conséquence). Composer n'est pas installé ; `vendor/` est versionné dans le dossier.
- MySQL WAMP écoute sur 127.0.0.1:3306, `root` sans mot de passe. Bases : `gesthos` (dev), `gesthos_test` (tests).
- Front : `npm run build` après toute modification de `resources/css`, `resources/js` ou des classes Tailwind
  dynamiques. Ne jamais laisser un fichier `public/hot` (il force le serveur Vite de dev).

## Conventions du projet

- Rôles : `App\Enums\Role` (`patient, secretaire, medecin, pharmacien, laborantin, caissier, comptable, superadmin`).
  Le Super Admin passe le middleware `role:*` de tous les espaces professionnels.
- Cycle de vie du dossier : `App\Enums\StatutDossier`. Les quatre statuts médicaux obligatoires sont
  `en_cours, gueri_suivi, gueri_libere, decede` ; `clos` est posé par le secrétariat à la remise.
- Toute action métier significative passe par `JournalService::log()` (journal immuable, jamais update/delete).
- Toute sortie de stock passe par `StockService::sortirFefo()` (lots périmés exclus).
- Les vues de rôle utilisent `<x-app-layout title=… header=…>` ; le dossier patient a une vue unique
  `dossiers/show.blade.php` pilotée par `$mode` (`secretariat | medecin | admin`).
- Les couleurs dynamiques Tailwind (`bg-{color}-500`) sont couvertes par la `safelist` de `tailwind.config.js`.
- Gravité : `Dossier::gravite()` = gravité retenue (secrétariat) › déclarée (patient / accueil) › estimation IA.
  L'IA (`gravite_ia`) n'écrase jamais le choix humain ; elle sert de conseil et d'alerte.
- Secrétariat : toute action sur un dossier passe par `AccesDossierSecretariat` (code d'accès ou PIN exigé).
- Paie : circuit `PaieService` (brouillon → soumise → validee → cloturee) ; la grille salariale ne se modifie que via
  `GrilleSalarialeService::mettreAJour()` (historique immuable `HistoriqueSalaire` + notification du comptable).
- Migrations : toute colonne `timestamp` non nullable reçoit `->useCurrent()` (sinon MySQL 5.7 / MariaDB < 10.10 lui
  ajoutent `ON UPDATE CURRENT_TIMESTAMP` et la date change à chaque modification de la ligne).
- Classes Tailwind avec variantes (`has-[:checked]:…`, `hover:…`) : les écrire en toutes lettres, la safelist ne
  couvre que les classes sans variante.
- Réglages : les tarifs et paramètres modifiables par le Directeur (page « Tarifs & réglages ») sont en base et
  appliqués à `config('gesthos.…')` au démarrage par `ReglagesService::appliquer()` ; le code continue de lire
  `config()`. Nouveau paramètre : l'ajouter à `ReglagesService::PARAMETRES` (+ valeur par défaut dans `config/gesthos.php`).
  Prix des examens : `ExamenCatalogue::prixDe()` ; tarif de nuitée : `Lit::tarifNuitee()` (catégorie du lit).
- Facturation : tout acte facturable (prise en charge, délivrance pharmacie, examen pris en charge, fin de soins, nuitées à la
  sortie) appelle `FacturationService::signalerCaisse()` (pose `dossiers.a_facturer_depuis` + notifie les caissiers).
  **Une seule facture par dossier** : `genererPourDossier()` la crée, la reconstruit tant qu'elle n'est pas payée, puis y
  ajoute les nouveaux actes en lots horodatés (`facture_lignes.ajoutee_at`) sans rien retirer de ce qui est encaissé.
  Historique `facture_evenements` (emission / ajout / paiement / assurance, situation après chaque opération) ; reçus figés
  (`paiements.total_facture_apres`, `reste_du_apres`). Nouvel acte facturable → l'ajouter à `lignesDossier()`.
- Remise du dossier de sortie refusée tant que `FacturationService::situationDossier()` est bloquante (facture non soldée ou
  actes non facturés). Le dossier de sortie imprimé reprend toute la facturation.
- Rendez-vous : `RappelRendezVousService` (jour J dès 7 h + 1 h avant, médecin et patient) via `gesthos:rappels-rdv`
  (planifié toutes les 5 min) et déclenché au plus 1×/min par `notifications.flux`. Changer `prochain_rdv` réarme les rappels.
- Rendez-vous de suivi : table `rendez_vous` (prevu / honore / manque / reprogramme / annule), synchronisée avec
  `dossiers.prochain_rdv` par `RendezVousService::synchroniser()` (hook `Dossier::saved`). Honoré = consultation de suivi
  (ligne de facture `suivi`, tarif `tarif_consultation_suivi`) et dossier repassé « en cours ». Absence constatée à 18 h ;
  2 reprogrammations max (`RendezVous::REPROGRAMMATIONS_MAX`), secrétariat notifié (page `secretariat.rendez-vous.index`).
- Caisse : fermeture avec `montant_compte < fond_initial` → notification `danger` comptables + Directeur et bandeau
  `partials/alertes-caisse` (compta, supervision) jusqu'à « Marquer comme traitée » (`sessions_caisse.alerte_vue_at`).
- Gardes : `User::bilanGardes($mois)` (journées pointées, durée par jour, garde payable si ≥ `garde_heures_minimum`).
  La paie propose `jours_garde` = gardes validées ; le Directeur peut fixer les gardes payées (`lignes[id][gardes]`,
  `gardes_ajustees` conservé aux recalculs).
- Windows : `scripts/windows/installer-demarrage-auto.bat` installe le lancement automatique (Laragon + `schedule:work`).
- Observations : `observations_medicales` datées (calendrier) ; `dossiers.observations/diagnostic` = la plus récente.
- Ordonnances : modifiables par le médecin traitant après validation via `OrdonnanceService` (le délivré reste acquis) ;
  annulables tant que rien n'est délivré. La pharmacie est notifiée.
- Examens : la caisse est prévenue à la prise en charge ou, à défaut, à la publication directe. Un examen hors catalogue
  (prix 0) doit être tarifé par le plateau technique (`labo.demandes.tarif` ou champ `prix` à la publication). Le résultat
  est notifié au médecin traitant actuel du dossier ; si le patient a été transféré, le prescripteur est informé.
- Assurances : mutuelles (`Mutuelle`, onglet « Assurances » de Tarifs & réglages) avec un taux par catégorie
  (`Mutuelle::CATEGORIES` : consultation, hospitalisation, laboratoire, imagerie, medicament). Le pharmacien déclare un
  médicament `remboursable = false` (aucune assurance) ou exclu par une mutuelle (`mutuelle_medicament_exclus`, page
  `pharmacie.remboursements`). Chaque ligne de facture porte sa part (`facture_lignes.part_assurance`, `taux_assurance`,
  `categorie`, `medicament_id`) calculée à son ajout par `FacturationService::affecterParts()` (arrondi au franc par lot,
  plafond consommé dans l'ordre en mode montant fixe) ; la part de la facture = somme des lignes. Modes `factures.assurance_mode` :
  `categories` (taux figés dans `assurance_taux`), `taux`, `montant`. La facture reprend la mutuelle du patient
  (`users.mutuelle_id`, ou retrouvée par son nom) via `couverturePatient()`. Nouvelle ligne facturable → lui donner sa `categorie`.
- Montants : francs entiers (`FacturationService::franc()`), jamais de centimes sur une facture ou un paiement.
- Dossier médecin : chaque carte est un `<form data-brouillon="…">` ; `resources/js/app.js` (Brouillons) garde la
  saisie non enregistrée dans l'onglet. Une nouvelle carte doit recevoir ces attributs.
- Congés et permissions : `AbsenceService` (demande → Directeur → accordée / refusée / annulée), modèle `DemandeAbsence`.
  Permission urgente = signalée ou commençant aujourd'hui/demain → notification niveau `danger` (alerte rouge + bips).
- Signatures électroniques : `<x-signature :document="$doc" role="…" />` sur les documents imprimables. Un modèle signable
  utilise le trait `Concerns\Signable` (`rolesSignature()`, `autorisationSignature()`, `libelleDocument()`) et est déclaré
  dans `SignatureService::DOCUMENTS`. Une signature est définitive (ni modification ni suppression), horodatée, avec
  empreinte SHA-256 et entrée `signature.ajoutee` au journal. Signature mémorisée : `users.signature_image`.
- Logo : `<x-application-logo />` (mot seul) ou `<x-application-logo mention />` ; icônes via `partials/icones`.
- Pré-enregistrement en ligne (`PatientController::storeSymptomes`) : les secrétaires actifs sont notifiés (code masqué,
  niveau selon la gravité déclarée), aussi quand le patient ajoute un symptôme.
- Remise du dossier de sortie : `dossiers.remis_at` / `remis_par`. « Dossiers à remettre » = `Dossier::aRemettre()`
  (soins terminés, pas remis ou requalifié depuis la remise) ; `estRemis()` valide l'étape 6 du parcours patient. Un
  « guéri en suivi » remis reste actif mais quitte la liste ; il y revient si le médecin requalifie le statut.
- PIN du dossier : chiffré en base (cast `App\Casts\PinChiffre`, clé APP_KEY) ; le code lit `$dossier->pin` en clair.
  Ne jamais filtrer une requête sur `pin` ; ne pas changer APP_KEY sur une installation en service.
- Allergies : `AllergieService` (molécule, famille, allergie croisée ; texte libre normalisé). Prescription et
  modification d'ordonnance : alerte → confirmation explicite du médecin (`confirmer_allergie`, colonnes
  `ordonnances.allergie_*`) ; délivrance : alerte non confirmée par le médecin → case `verification_allergie`.
- Vente au comptoir (sans ordonnance) : `VenteComptoirService` (préparation = sortie FEFO + facture « comptoir » sans
  dossier, `factures.dossier_id` nul ; encaissement à la caisse → vente « payée » + pharmacie notifiée ; remise ;
  annulation avant paiement = retour dans les lots, mouvement `retour`). Facture sans dossier : `Facture::estComptoir()`,
  `nomClient()`, `reference()` dans les vues ; pas de tiers-payant.
- Tests : `php artisan test` (MySQL `gesthos_test`, `RefreshDatabase`). Ajouter un test Feature pour chaque
  nouveau flux métier.

## Commandes utiles

```powershell
$php = "C:\wamp64\bin\php\php8.4.0\php.exe"
& $php artisan migrate:fresh --seed
& $php artisan test
& $php artisan serve
npm run build
```
