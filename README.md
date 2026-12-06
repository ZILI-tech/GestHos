# GestHos — Système d'Information Hospitalier Intelligent

Application Laravel 13 qui implémente le cahier des charges fonctionnel « SIH-IA Enterprise »
(`cahier_des_charges_gesthos.pdf`) : du pré-enregistrement en ligne du patient jusqu'à la sortie,
avec deux portails d'accès, un dossier patient unique partagé par tous les services et un journal
d'activité immuable.

## Démarrage rapide (Windows / WAMP)

```powershell
# PHP 8.4 de WAMP (adapter le chemin si besoin)
$php = "C:\wamp64\bin\php\php8.4.0\php.exe"

# 1. Dépendances front (le dossier vendor/ est déjà présent)
npm install
npm run build

# 2. Base de données (MySQL doit tourner sur 127.0.0.1:3306, utilisateur root sans mot de passe)
& $php artisan migrate:fresh --seed

# 3. Serveur de développement
& $php artisan serve
```

Puis ouvrir <http://localhost:8000>.

## Comptes de démonstration

Mot de passe commun : `password123`

| Rôle | Portail | E-mail | Code unique d'accès |
|---|---|---|---|
| Directeur (Super Admin) | `/hopital/login` | chef@gesthos.tg | `CHEF-4WZEZJ` |
| Secrétariat | `/hopital/login` | secretariat@gesthos.tg | `SEC-A1B2C3` |
| Médecin (Urgences) | `/hopital/login` | medecin@gesthos.tg | `MED-4WZEZJ` |
| Médecin (Urgences) | `/hopital/login` | fad@gesthos.tg | `MED-6CQAD5` |
| Médecin (Médecine générale) | `/hopital/login` | lawson@gesthos.tg | `MED-LAW001` |
| Médecin (Pédiatrie) | `/hopital/login` | agbodjan@gesthos.tg | `MED-AGB001` |
| Médecin (Cardiologie) | `/hopital/login` | abd@gesthos.tg | `MED-VUT2WF` | mdp |af52-6901|
| Pharmacien | `/hopital/login` | pharmacie@gesthos.tg | `PHA-D4E5F6` |
| Laborantin | `/hopital/login` | labo@gesthos.tg | `LAB-G7H8J9` |
| Caissier | `/hopital/login` | caisse@gesthos.tg | `CAI-K2M3N4` |
| Comptable | `/hopital/login` | compta@gesthos.tg | `CPT-P5Q6R7` |
| Patient | `/login` | patient@gesthos.tg | — |

Le personnel se connecte **uniquement** via le portail intranet avec e-mail + code unique + mot de passe.
Le patient s'inscrit librement sur le portail public.

## Parcours patient implémenté

1. **Patient** : inscription, déclaration des symptômes (clavier ou dictée vocale), génération d'un
   code d'accès unique `PAT-XXXXXX` + QR code + PIN, suivi en temps réel du dossier.
2. **Secrétariat** : admission par code / QR ou admission directe (protocole d'urgence), triage
   assisté (score de gravité, bloc suggéré selon les symptômes et la disponibilité réelle des blocs),
   orientation validée → notification des médecins du bloc, cartographie synoptique des blocs et lits,
   remise du dossier de sortie (fiche imprimable).
3. **Médecin** : file d'attente priorisée du bloc, prise en charge, observations et diagnostic
   (codification CIM-11), constantes vitales, prescription → pharmacie, demande d'examen → laboratoire,
   qualification obligatoire du statut (en cours / guéri en suivi / guéri libéré / décédé), relève
   avec résumé automatique, hospitalisation (lits).
4. **Pharmacie** : réception des ordonnances, délivrance FEFO (premier périmé, premier sorti,
   périmés exclus), lots, alertes de rupture et de péremption, mouvements tracés.
5. **Laboratoire / imagerie** : demandes priorisées, publication des comptes-rendus (fichier joint
   PDF / image / DICOM), médecin notifié.
6. **Caisse** : facture consolidée (consultation, médicaments, examens, nuitées), tiers-payant,
   paiements multi-modes, sessions de caisse avec réconciliation, reçus imprimables.
7. **Comptabilité** : consolidation des recettes, répartition par mode et par nature, impayés,
   contrôle des sessions.
8. **Direction** : création des blocs et des comptes du personnel (code unique généré), statistiques
   consolidées filtrables par bloc / médecin / période, journal d'activité immuable, suivi des gardes,
   prédiction d'affluence.

## Évolutions d'octobre 2026

| Domaine | Fonctionnement |
|---|---|
| **Pharmacie** | L'ordonnance affiche le prix unitaire, le prix total de chaque ligne, le montant de la délivrance (calculé en direct) et le prix total de l'ordonnance. |
| **Assurance (caisse)** | Sur la facture, la caisse saisit le nom de l'assurance, le n° d'assuré et sa part, en pourcentage ou en montant fixe. Le reste à charge est recalculé et la saisie peut être mémorisée sur la fiche du patient. L'admission directe permet aussi de renseigner l'assurance. |
| **Suivi des paiements** | Caisse et comptabilité : pour chaque patient, montant à payer, payé, reste, et état « Soldé / Partiel / Non payé », avec le détail des factures et des paiements. |
| **Gravité** | La gravité choisie par une personne (patient en ligne, secrétariat en admission directe, puis secrétariat à l'orientation) est la gravité retenue, affichée partout (secrétariat, médecins, caisse). L'estimation de l'IA reste affichée à titre de conseil, avec une alerte si elle est plus grave. |
| **Admission directe** | Le dossier porte toujours le nom saisi. Un e-mail appartenant à un autre patient ou à un membre du personnel est refusé, alors qu'auparavant il rattachait le dossier à ce compte. |
| **Accès secrétariat** | Un dossier ne s'ouvre qu'avec le code d'accès du patient (QR) ou son PIN : accès valable 60 min, codes masqués dans les listes, 5 erreurs bloquent la saisie 10 min, chaque ouverture est journalisée. Le ticket (QR + PIN) d'une admission directe est imprimable au moment de l'admission. |
| **Notifications** | Interrogation toutes les 15 s : compteur à jour, alerte à l'écran et son (carillon, ou bips pour une urgence). Le bouton haut-parleur de l'en-tête coupe ou rétablit le son. Le navigateur n'autorise le son qu'après un premier clic sur la page. |
| **Hospitalisation** | Facturation à la nuitée : chaque nuit passée dans un lit × tarif de la catégorie du lit à l'entrée (minimum réglable, 1 par défaut). Les séjours sont conservés (table `hospitalisations`) et restent facturés même si la facture est faite après la libération du lit. |
| **Trésorerie** | Comptabilité : solde de chaque moyen de paiement (espèces, Mobile Money, carte bancaire, puis chèque et virement) = encaissements − salaires annoncés − avances versées, sur la période et en cumul. |
| **Grille salariale** | Le Directeur seul fixe le salaire et la prime par jour de garde de chaque employé, avec la suggestion de l'IA. L'IA est locale et explicable : elle part d'un référentiel (fonction, niveau d'études, diplômes, statut, expérience, ancienneté, responsabilités, temps de travail), puis se recale sur les salaires déjà fixés. Le comptable voit la grille en lecture seule, mise à jour en direct. Toutes les modifications sont horodatées dans un historique immuable. Le référentiel se règle dans `config/gesthos.php` (`paie`). |
| **Paie mensuelle** | 1. Le comptable génère la paie : salaire de base + jours de garde × prime par jour − avances accordées. 2. Il la soumet au Directeur. 3. Le Directeur ajoute primes et retenues, choisit au calendrier la date à laquelle chaque salaire sera prêt, puis valide (ou renvoie pour correction). 4. Le comptable annonce chaque salaire, ou tous d'un coup (« Tout cocher ») ; le bouton « Annoncer » ne devient cliquable qu'à la date fixée. 5. L'employé est notifié et voit « viré / envoyé / prêt » et son bulletin dans « Mon salaire ». |
| **Avances sur salaire** | Le comptable clique sur « Avance sur salaire » devant l'employé. Un document numéroté (AVS-…), avec le montant en lettres, est généré et envoyé au Directeur, qui accorde ou refuse. L'avance accordée est défalquée automatiquement de la paie du mois de retenue. |
| **Congés & permissions** | Chaque employé (menu « Congés & permissions », en bas de la barre latérale) remplit une demande pré-remplie (identité, fonction, service) : congé ou permission, nature, dates (heures pour une permission courte), motif, remplaçant. Elle part **directement au Directeur** (sans passer par le secrétariat, chargé de l'accueil des patients), avec un document numéroté ABS-…. Le Directeur accorde ou refuse (motif obligatoire en cas de refus) ; il voit les collègues de même fonction déjà absents sur la période. Une permission qui commence aujourd'hui ou demain, ou signalée urgente, arrive en **alerte rouge** : notification sonore « urgence », bandeau rouge sur la supervision, badge rouge clignotant dans le menu. L'employé est notifié de la décision, la comptabilité des absences accordées. |
| **Signatures électroniques** | Les documents qui demandent une signature se signent **directement à l'écran** (souris, doigt ou stylet) : demande d'avance sur salaire (employé, comptable, Directeur après sa décision), demande de congé / permission (employé, Directeur après sa décision), bulletin de paie (comptable, puis employé une fois le bulletin annoncé), reçu de caisse (caissier, patient sur l'écran du caissier), dossier de sortie (médecin traitant via « Dossier de sortie · signer », patient ou proche et secrétariat au moment de la remise). Chacun ne voit que la zone qu'il a le droit de signer ; les autres restent une ligne à signer à la main sur l'imprimé. Une signature est **définitive** (ni modifiable ni supprimable), horodatée, avec un code de vérification et une trace au journal. Option « Mémoriser » pour réutiliser sa signature d'un clic (effaçable depuis « Mon profil »). |
| **Facturation suivie + ordonnances modifiables** | La caisse reçoit une notification pour **chaque acte à facturer** : prise en charge (consultation), médicaments délivrés par la pharmacie (avec le montant), examen pris en charge par le laboratoire, fin des soins, nuitées à la sortie d'hospitalisation. Le dossier remonte dans « Dossiers à facturer ». Si le patient a déjà payé (ex. guéri en suivi qui reçoit de nouveaux médicaments), la facture payée n'est pas touchée : le bouton « Facturer les nouveaux actes » crée une **facture complémentaire** avec uniquement les actes ajoutés. Une facture pas encore payée est simplement mise à jour. Côté médecin, chaque ordonnance validée a un bouton **Modifier** (quantités, posologie, durée, lignes ajoutées ou retirées) et peut être annulée tant que rien n'est délivré ; ce que la pharmacie a déjà remis reste acquis. La pharmacie est prévenue et voit le bandeau « Ordonnance modifiée ». |
| **Facture unique, rappels de RDV, observations datées, sortie** | **Une seule facture par dossier** : un nouvel acte (ex. médicaments délivrés après un paiement partiel) s'ajoute à la même facture, en lot horodaté ; l'historique affiche « la facture était de X, le patient avait payé Y, il restait Z ; nouveaux actes W ; le tout fait T, reste à payer R » et chaque reçu garde la situation du jour du paiement. Les factures complémentaires déjà créées sont regroupées automatiquement. **Caisse** : bouton rouge « Fermer la caisse » en haut du tableau de bord (comptage des espèces, écart calculé). **Rendez-vous** : médecin et patient alertés le jour du RDV (dès 7 h) puis 1 h avant (tâche `php artisan gesthos:rappels-rdv`, aussi déclenchée automatiquement pendant l'utilisation). **Observations & diagnostic** datés avec petit calendrier (jours marqués), suivi chronologique, correction par l'auteur. **Dossier de sortie** (médecin et secrétariat) : toute la facturation (lignes, historique, reste). **Remise refusée** avec bandeau rouge tant qu'une facture n'est pas soldée ou qu'un acte n'est pas facturé. |
| **Rendez-vous de suivi + démarrage automatique** | Le jour du RDV, le médecin clique « Patient présent » (tableau de bord ou dossier) : la consultation du rendez-vous s'ouvre dans le **même dossier** (observations datées, ordonnances, statut à requalifier) et la consultation de suivi part à la caisse (tarif réglable dans « Tarifs & réglages », 0 = gratuite). Patient absent : le médecin est notifié à 18 h et reprogramme (2 fois au plus) ; le secrétariat reçoit les coordonnées du patient, page « Rendez-vous » avec bouton **Appeler** (lien téléphone) ou **Notifier via l'appli**. À la 3e absence le suivi s'arrête et le médecin peut clore le dossier. **Windows** : double-cliquer une fois `scripts\windows\installer-demarrage-auto.bat` : Laragon et le planificateur démarrent seuls à chaque allumage du PC. **Téléphone** : GestHos s'ajoute à l'écran d'accueil (« Ajouter à l'écran d'accueil ») comme une appli. |
| **Alerte de caisse + gardes payées** | Si une caisse est fermée avec **moins d'espèces que le fond initial**, la comptabilité et la direction reçoivent une alerte rouge (notification « urgence ») et un **bandeau rouge** reste affiché sur leurs tableaux de bord et sur « Sessions de caisse » jusqu'à « Marquer comme traitée ». **Gardes** : le Directeur fixe dans « Tarifs & réglages › Paie & gardes » le **minimum d'heures** pour qu'une journée de garde soit payée. À la paie, chaque ligne montre les journées pointées, celles qui atteignent le minimum, les heures et le détail jour par jour ; le nombre de gardes payées est proposé automatiquement et le Directeur peut l'ajuster (la prime et le net se recalculent en direct). L'employé est prévenu au pointage de départ si la journée n'atteint pas le minimum. |
| **Tarifs & réglages** | Page du Directeur seul (menu « Tarifs & réglages »), avec ajout, modification et suppression : catégories d'hospitalisation et tarif par nuitée (standard, VIP…), catégorie de chaque lit, minimum de nuitées facturées ; catalogue des examens (laboratoire et imagerie) avec leurs prix, proposé aux médecins ; paramètres (tarif de consultation, devise, nom de l'établissement, durée d'accès du secrétariat, fréquence des notifications, alertes de péremption, seuil de saturation d'un bloc). Les valeurs enregistrées remplacent celles du fichier `.env` (« Réinitialiser » y revient) ; chaque changement est inscrit au journal (famille `reglages`). |
| **Montants au franc** | Lignes de facture, part d'assurance et reste à charge sont arrondis au franc (0,5 → 1) et les paiements se saisissent en francs entiers. Les factures ouvertes qui gardaient des centimes (ex. reste de 0,50 F impossible à encaisser) sont corrigées par la migration `2026_10_14_000002` (inscrit au journal : `facture.arrondi`). |
| **Dossier médecin** | Enregistrer une carte (observations, prescription, demande d'examen, statut, constantes, transfert) ne fait plus perdre la saisie en cours dans les autres : elle est gardée dans l'onglet du navigateur et remise en place, avec un bandeau « Saisie non enregistrée ». Elle est effacée à la fermeture de l'onglet ou à la déconnexion. |
| **Logo** | Le logo officiel (`public/images/gesthos-logo.png`, `gesthos-logo-mot.png`) remplace le logo dessiné : menu, pages de connexion, page d'accueil, reçus, tickets, bulletins et documents imprimés ; le « G » sert d'icône d'onglet (`favicon.ico`). |

Mise à jour d'une base existante : `php artisan migrate` (aucune donnée supprimée) puis `php artisan optimize:clear`, et, facultatif, `php artisan db:seed --class=PaieDemoSeeder` (grille de démonstration pour les comptes `@gesthos.tg`).

## Codification CIM-11

La table `cim_codes` contient un référentiel de pathologies et motifs courants (codes CIM-11 de l'OMS, libellés
français, mots-clés). Dans le dossier patient, le médecin tape un mot (« palu », « fracture », « hta ») et choisit
le code ; le champ reste libre pour tout code absent du référentiel. La direction voit les pathologies les plus
fréquentes sur son tableau de bord. Pour enrichir la liste : `database/seeders/CimCodeSeeder.php` puis
`php artisan db:seed --class=CimCodeSeeder` (les codes existants sont mis à jour, pas dupliqués).

## Architecture

- `app/Enums` : `Role`, `StatutDossier`, `Gravite`.
- `app/Services` : `TriageService` (moteur de triage), `StockService` (FEFO), `FacturationService` (dont tiers-payant),
  `HospitalisationService` (séjours et nuitées), `AccesDossierSecretariat` (déverrouillage par code / PIN),
  `PaieService` (paie et avances), `GrilleSalarialeService` (grille et historique), `SalaireIaService` (suggestion IA),
  `TresorerieService` (solde par moyen de paiement), `JournalService` (journal immuable), `CodeGenerator`.
- `app/Http/Controllers/{Patient,Secretariat,Medecin,Pharmacie,Labo,Caisse,Compta,Admin}`.
- `app/Http/Middleware/RoleMiddleware` : `role:medecin,superadmin` (le Super Admin supervise tout).
- `resources/views/dossiers/show.blade.php` : vue unique du dossier, actions selon le rôle (`$mode`).
- `config/gesthos.php` : valeurs par défaut (établissement, devise, tarifs, seuils). `App\Services\ReglagesService`
  les remplace au démarrage par les réglages enregistrés par le Directeur (tables `parametres`, `examens_catalogue`,
  `categories_hospitalisation`).

## Tests

La base de test est MySQL (`gesthos_test`, créée automatiquement par `migrate` si elle existe) car
les requêtes utilisent `FIELD()` et `TIMESTAMPDIFF()`.

```powershell
& "C:\wamp64\bin\php\php8.4.0\php.exe" artisan test
```

## Points ouverts (cahier des charges §13)

- Notifications SMS / WhatsApp et web push : les notifications sont in-app (base de données), interrogées toutes les
  15 s par le navigateur (alerte + son). En HTTPS, une notification système Windows est aussi affichée quand l'onglet
  est en arrière-plan. Un canal externe se branche dans `App\Notifications\EvenementDossier::via()`.
- Téléconsultation vidéo : non incluse.
- Le moteur de triage est une aide à la décision par mots-clés et disponibilité ; il ne remplace
  pas l'avis médical.
