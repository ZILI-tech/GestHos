<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\AbsenceController;
use App\Http\Controllers\SignatureController;
use App\Http\Controllers\Admin\AbsenceController as AdminAbsenceController;
use App\Http\Controllers\Admin\AvanceController as AdminAvanceController;
use App\Http\Controllers\Admin\BlocController;
use App\Http\Controllers\Admin\PaieController as AdminPaieController;
use App\Http\Controllers\Admin\PersonnelController;
use App\Http\Controllers\Admin\ReglagesController;
use App\Http\Controllers\Admin\SalaireController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Caisse\CaisseController;
use App\Http\Controllers\Compta\AvanceController as ComptaAvanceController;
use App\Http\Controllers\Compta\ComptaController;
use App\Http\Controllers\Compta\PaieController as ComptaPaieController;
use App\Http\Controllers\Compta\PersonnelController as ComptaPersonnelController;
use App\Http\Controllers\GardeController;
use App\Http\Controllers\Labo\LaboController;
use App\Http\Controllers\Medecin\MedecinController;
use App\Http\Controllers\MonSalaireController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaieDocumentController;
use App\Http\Controllers\Patient\PatientController;
use App\Http\Controllers\Pharmacie\PharmacieController;
use App\Http\Controllers\Pharmacie\VenteComptoirController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Secretariat\SecretariatController;
use App\Http\Controllers\SuiviPaiementsController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- Vitrine publique
Route::view('/', 'welcome')->name('home');

// ---------------------------------------------------------------- Portail intranet (personnel)
Route::middleware('guest')->group(function () {
    Route::get('/hopital/login', [AuthenticatedSessionController::class, 'createHopital'])->name('hopital.login');
    Route::post('/hopital/login', [AuthenticatedSessionController::class, 'storeHopital'])
        ->middleware('throttle:10,1')
        ->name('hopital.login.store');
});

// ---------------------------------------------------------------- Espace connecté
Route::middleware('auth')->group(function () {

    // Redirection post-connexion vers le tableau de bord du rôle
    Route::get('/dashboard', fn () => redirect()->route(auth()->user()->dashboardRoute()))->name('dashboard');

    // Profil (Breeze)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Notifications in-app
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/flux', [NotificationController::class, 'flux'])->name('notifications.flux');
    Route::post('/notifications/tout-lire', [NotificationController::class, 'toutLire'])->name('notifications.tout-lire');
    Route::post('/notifications/{id}/lire', [NotificationController::class, 'lire'])->name('notifications.lire');

    // Référentiel CIM-11 : autocomplétion du diagnostic (médecins, direction)
    Route::get('/cim/recherche', [\App\Http\Controllers\CimController::class, 'recherche'])->middleware('role:medecin,superadmin')->name('cim.recherche');

    // Pointage de garde (tout le personnel)
    Route::post('/garde/pointer', [GardeController::class, 'pointer'])->middleware('role:secretaire,medecin,pharmacien,laborantin,caissier,comptable')->name('garde.pointer');

    // Paie : page « Mon salaire » de chaque employé et documents imprimables (bulletin, demande d'avance)
    Route::get('/mon-salaire', [MonSalaireController::class, 'index'])->middleware('role:secretaire,medecin,pharmacien,laborantin,caissier,comptable,superadmin')->name('salaire.mon');
    Route::get('/paie/bulletins/{bulletin}', [PaieDocumentController::class, 'bulletin'])->middleware('role:secretaire,medecin,pharmacien,laborantin,caissier,comptable,superadmin')->name('paie.bulletins.show');
    Route::get('/paie/avances/{avance}/document', [PaieDocumentController::class, 'avance'])->middleware('role:secretaire,medecin,pharmacien,laborantin,caissier,comptable,superadmin')->name('paie.avances.document');

    // Signatures électroniques sur les documents (les droits sont vérifiés par chaque document)
    Route::middleware('role:secretaire,medecin,pharmacien,laborantin,caissier,comptable,superadmin')->group(function () {
        Route::post('/signatures/{type}/{id}/{role}', [SignatureController::class, 'store'])->whereNumber('id')->middleware('throttle:30,1')->name('signatures.store');
        Route::delete('/ma-signature', [SignatureController::class, 'oublier'])->name('signatures.oublier');
    });

    // Congés et permissions : l'employé envoie sa demande directement au Directeur
    Route::middleware('role:secretaire,medecin,pharmacien,laborantin,caissier,comptable')->group(function () {
        Route::get('/absences', [AbsenceController::class, 'index'])->name('absences.index');
        Route::post('/absences', [AbsenceController::class, 'store'])->name('absences.store');
        Route::post('/absences/{demande}/annuler', [AbsenceController::class, 'annuler'])->name('absences.annuler');
    });
    Route::get('/absences/{demande}/document', [AbsenceController::class, 'document'])->middleware('role:secretaire,medecin,pharmacien,laborantin,caissier,comptable,superadmin')->name('absences.document');

    // ------------------------------------------------------------ PATIENT
    Route::middleware('role:patient')->prefix('patient')->name('patient.')->group(function () {
        Route::get('/', [PatientController::class, 'dashboard'])->name('dashboard');
        Route::get('/profil', [PatientController::class, 'editProfil'])->name('profil.edit');
        Route::patch('/profil', [PatientController::class, 'updateProfil'])->name('profil.update');
        Route::get('/symptomes/declarer', [PatientController::class, 'createSymptomes'])->name('symptomes.create');
        Route::post('/symptomes', [PatientController::class, 'storeSymptomes'])->name('symptomes.store');
        Route::get('/dossiers', [PatientController::class, 'dossiers'])->name('dossiers.index');
        Route::get('/dossiers/{dossier}', [PatientController::class, 'showDossier'])->name('dossiers.show');
        Route::get('/dossiers/{dossier}/pass', [PatientController::class, 'pass'])->name('dossiers.pass');
    });

    // ------------------------------------------------------------ SECRÉTARIAT
    Route::middleware('role:secretaire')->prefix('secretariat')->name('secretariat.')->group(function () {
        Route::get('/', [SecretariatController::class, 'dashboard'])->name('dashboard');
        Route::get('/admission', [SecretariatController::class, 'admission'])->name('admission');
        Route::post('/admission/rechercher', [SecretariatController::class, 'rechercher'])->name('admission.rechercher');
        Route::get('/admission/directe', [SecretariatController::class, 'createDirecte'])->name('admission.directe');
        Route::post('/admission/directe', [SecretariatController::class, 'storeDirecte'])->name('admission.directe.store');
        Route::get('/blocs', [SecretariatController::class, 'blocs'])->name('blocs');
        Route::patch('/lits/{lit}', [SecretariatController::class, 'updateLit'])->name('lits.update');
        Route::get('/dossiers', [SecretariatController::class, 'dossiers'])->name('dossiers.index');
        Route::get('/dossiers/{dossier}', [SecretariatController::class, 'show'])->name('dossiers.show');
        Route::post('/dossiers/{dossier}/deverrouiller', [SecretariatController::class, 'deverrouiller'])->middleware('throttle:30,1')->name('dossiers.deverrouiller');
        Route::get('/dossiers/{dossier}/ticket', [SecretariatController::class, 'ticket'])->name('dossiers.ticket');
        Route::post('/dossiers/{dossier}/admettre', [SecretariatController::class, 'admettre'])->name('dossiers.admettre');
        Route::post('/dossiers/{dossier}/orienter', [SecretariatController::class, 'orienter'])->name('dossiers.orienter');
        Route::post('/dossiers/{dossier}/remettre', [SecretariatController::class, 'remettre'])->name('dossiers.remettre');
        Route::get('/rendez-vous', [SecretariatController::class, 'rendezVous'])->name('rendez-vous.index');
        Route::post('/rendez-vous/{rdv}/communiquer', [SecretariatController::class, 'communiquerRendezVous'])->name('rendez-vous.communiquer');
        Route::get('/dossiers/{dossier}/imprimer', [SecretariatController::class, 'imprimer'])->name('dossiers.imprimer');
    });

    // ------------------------------------------------------------ MÉDECIN
    Route::middleware('role:medecin')->prefix('medecin')->name('medecin.')->group(function () {
        Route::get('/', [MedecinController::class, 'dashboard'])->name('dashboard');
        Route::get('/patients', [MedecinController::class, 'patients'])->name('patients');
        Route::get('/dossiers/{dossier}', [MedecinController::class, 'show'])->name('dossiers.show');
        Route::get('/dossiers/{dossier}/sortie', [MedecinController::class, 'imprimer'])->name('dossiers.imprimer');
        Route::post('/dossiers/{dossier}/prendre', [MedecinController::class, 'prendre'])->name('dossiers.prendre');
        Route::patch('/dossiers/{dossier}/observations', [MedecinController::class, 'observations'])->name('dossiers.observations');
        Route::post('/dossiers/{dossier}/constantes', [MedecinController::class, 'constantes'])->name('dossiers.constantes');
        Route::post('/dossiers/{dossier}/ordonnance', [MedecinController::class, 'ordonnance'])->name('dossiers.ordonnance');
        Route::put('/dossiers/{dossier}/ordonnances/{ordonnance}', [MedecinController::class, 'modifierOrdonnance'])->name('dossiers.ordonnances.update');
        Route::post('/dossiers/{dossier}/rendez-vous/{rdv}/honorer', [MedecinController::class, 'honorerRendezVous'])->name('dossiers.rdv.honorer');
        Route::post('/dossiers/{dossier}/rendez-vous/{rdv}/reprogrammer', [MedecinController::class, 'reprogrammerRendezVous'])->name('dossiers.rdv.reprogrammer');
        Route::post('/dossiers/{dossier}/clore-suivi', [MedecinController::class, 'cloreSuivi'])->name('dossiers.clore-suivi');
        Route::post('/dossiers/{dossier}/ordonnances/{ordonnance}/annuler', [MedecinController::class, 'annulerOrdonnance'])->name('dossiers.ordonnances.annuler');
        Route::post('/dossiers/{dossier}/examen', [MedecinController::class, 'examen'])->name('dossiers.examen');
        Route::patch('/dossiers/{dossier}/statut', [MedecinController::class, 'statut'])->name('dossiers.statut');
        Route::post('/dossiers/{dossier}/transferer', [MedecinController::class, 'transferer'])->name('dossiers.transferer');
        Route::post('/dossiers/{dossier}/lit', [MedecinController::class, 'affecterLit'])->name('dossiers.lit');
    });

    // ------------------------------------------------------------ PHARMACIE
    Route::middleware('role:pharmacien')->prefix('pharmacie')->name('pharmacie.')->group(function () {
        Route::get('/', [PharmacieController::class, 'dashboard'])->name('dashboard');
        Route::get('/ordonnances', [PharmacieController::class, 'ordonnances'])->name('ordonnances.index');
        Route::get('/ordonnances/{ordonnance}', [PharmacieController::class, 'showOrdonnance'])->name('ordonnances.show');
        Route::post('/ordonnances/{ordonnance}/delivrer', [PharmacieController::class, 'delivrer'])->name('ordonnances.delivrer');
        Route::get('/stocks', [PharmacieController::class, 'stocks'])->name('stocks.index');
        Route::post('/stocks', [PharmacieController::class, 'storeMedicament'])->name('stocks.store');
        Route::get('/stocks/{medicament}', [PharmacieController::class, 'showMedicament'])->name('stocks.show');
        Route::patch('/stocks/{medicament}', [PharmacieController::class, 'updateMedicament'])->name('stocks.update');
        Route::post('/stocks/{medicament}/lots', [PharmacieController::class, 'storeLot'])->name('lots.store');
        Route::post('/stocks/{medicament}/destocker', [PharmacieController::class, 'destocker'])->name('stocks.destocker');
        Route::post('/lots/{lot}/perime', [PharmacieController::class, 'retirerPerime'])->name('lots.perime');
        Route::post('/lots/{lot}/ajuster', [PharmacieController::class, 'ajusterLot'])->name('lots.ajuster');
        Route::get('/mouvements', [PharmacieController::class, 'mouvements'])->name('mouvements.index');
        Route::get('/peremptions', [PharmacieController::class, 'peremptions'])->name('peremptions');
        // Médicaments remboursés ou non par les assurances (toutes, ou mutuelle par mutuelle)
        Route::get('/remboursements', [PharmacieController::class, 'remboursements'])->name('remboursements');
        Route::post('/remboursements', [PharmacieController::class, 'enregistrerRemboursements'])->name('remboursements.store');
        Route::patch('/stocks/{medicament}/remboursement', [PharmacieController::class, 'remboursement'])->name('stocks.remboursement');
        // Ventes au comptoir (sans ordonnance) : préparées ici, encaissées à la caisse, puis remises au client
        Route::get('/ventes', [VenteComptoirController::class, 'index'])->name('ventes.index');
        Route::get('/ventes/nouvelle', [VenteComptoirController::class, 'create'])->name('ventes.create');
        Route::post('/ventes', [VenteComptoirController::class, 'store'])->name('ventes.store');
        Route::get('/ventes/{vente}', [VenteComptoirController::class, 'show'])->name('ventes.show');
        Route::post('/ventes/{vente}/remettre', [VenteComptoirController::class, 'remettre'])->name('ventes.remettre');
        Route::post('/ventes/{vente}/annuler', [VenteComptoirController::class, 'annuler'])->name('ventes.annuler');
    });

    // ------------------------------------------------------------ LABORATOIRE / IMAGERIE
    Route::middleware('role:laborantin')->prefix('labo')->name('labo.')->group(function () {
        Route::get('/', [LaboController::class, 'dashboard'])->name('dashboard');
        Route::get('/demandes', [LaboController::class, 'index'])->name('demandes.index');
        Route::get('/demandes/{demande}', [LaboController::class, 'show'])->name('demandes.show');
        Route::post('/demandes/{demande}/prendre', [LaboController::class, 'prendre'])->name('demandes.prendre');
        Route::post('/demandes/{demande}/publier', [LaboController::class, 'publier'])->name('demandes.publier');
        Route::patch('/demandes/{demande}/tarif', [LaboController::class, 'tarif'])->name('demandes.tarif');
    });

    // ------------------------------------------------------------ CAISSE
    Route::middleware('role:caissier')->prefix('caisse')->name('caisse.')->group(function () {
        Route::get('/', [CaisseController::class, 'dashboard'])->name('dashboard');
        Route::post('/session/ouvrir', [CaisseController::class, 'ouvrirSession'])->name('session.ouvrir');
        Route::post('/session/fermer', [CaisseController::class, 'fermerSession'])->name('session.fermer');
        Route::get('/sessions', [CaisseController::class, 'sessions'])->name('sessions.index');
        Route::get('/sessions/{session}', [CaisseController::class, 'showSession'])->name('sessions.show');
        Route::get('/a-facturer', [CaisseController::class, 'aFacturer'])->name('a-facturer');
        Route::post('/dossiers/{dossier}/facturer', [CaisseController::class, 'facturer'])->name('facturer');
        Route::get('/factures', [CaisseController::class, 'factures'])->name('factures.index');
        Route::get('/factures/{facture}', [CaisseController::class, 'showFacture'])->name('factures.show');
        Route::post('/factures/{facture}/assurance', [CaisseController::class, 'assurance'])->name('factures.assurance');
        Route::post('/factures/{facture}/paiements', [CaisseController::class, 'encaisser'])->name('paiements.store');
        Route::get('/recus/{paiement}', [CaisseController::class, 'recu'])->name('recus.show');
        Route::get('/suivi-paiements', [SuiviPaiementsController::class, 'index'])->name('suivi');
    });

    // ------------------------------------------------------------ COMPTABILITÉ
    Route::middleware('role:comptable')->prefix('compta')->name('compta.')->group(function () {
        Route::get('/', [ComptaController::class, 'dashboard'])->name('dashboard');
        Route::get('/sessions', [ComptaController::class, 'sessions'])->name('sessions.index');
        Route::post('/sessions/{session}/alerte-traitee', [ComptaController::class, 'alerteTraitee'])->name('sessions.alerte');
        Route::get('/factures', [ComptaController::class, 'factures'])->name('factures.index');
        Route::get('/factures/{facture}', [ComptaController::class, 'showFacture'])->name('factures.show');
        Route::get('/suivi-paiements', [SuiviPaiementsController::class, 'index'])->name('suivi');

        // Personnel & salaires (lecture seule de la grille) et avances sur salaire
        Route::get('/personnel', [ComptaPersonnelController::class, 'index'])->name('personnel.index');
        Route::get('/avances', [ComptaAvanceController::class, 'index'])->name('avances.index');
        Route::post('/avances', [ComptaAvanceController::class, 'store'])->name('avances.store');
        Route::post('/avances/{avance}/verser', [ComptaAvanceController::class, 'verser'])->name('avances.verser');

        // Paie mensuelle : génération, envoi au directeur, annonce des salaires
        Route::get('/paie', [ComptaPaieController::class, 'index'])->name('paie.index');
        Route::post('/paie', [ComptaPaieController::class, 'store'])->name('paie.store');
        Route::get('/paie/{periode}', [ComptaPaieController::class, 'show'])->name('paie.show');
        Route::post('/paie/{periode}/recalculer', [ComptaPaieController::class, 'recalculer'])->name('paie.recalculer');
        Route::post('/paie/{periode}/soumettre', [ComptaPaieController::class, 'soumettre'])->name('paie.soumettre');
        Route::post('/paie/{periode}/annoncer', [ComptaPaieController::class, 'annoncer'])->name('paie.annoncer');
    });

    // ------------------------------------------------------------ DIRECTION (SUPER ADMIN)
    Route::middleware('role:superadmin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/journal', [AdminController::class, 'journal'])->name('journal');
        Route::get('/gardes', [AdminController::class, 'gardes'])->name('gardes');
        Route::get('/affluence', [AdminController::class, 'affluence'])->name('affluence');
        Route::get('/dossiers', [AdminController::class, 'dossiers'])->name('dossiers.index');
        Route::get('/dossiers/{dossier}', [AdminController::class, 'showDossier'])->name('dossiers.show');

        Route::get('/blocs', [BlocController::class, 'index'])->name('blocs.index');
        Route::post('/blocs', [BlocController::class, 'store'])->name('blocs.store');
        Route::get('/blocs/{bloc}', [BlocController::class, 'show'])->name('blocs.show');
        Route::patch('/blocs/{bloc}', [BlocController::class, 'update'])->name('blocs.update');
        Route::delete('/blocs/{bloc}', [BlocController::class, 'destroy'])->name('blocs.destroy');
        Route::post('/blocs/{bloc}/lits', [BlocController::class, 'storeLits'])->name('blocs.lits.store');

        Route::get('/personnel', [PersonnelController::class, 'index'])->name('personnel.index');
        Route::post('/personnel', [PersonnelController::class, 'store'])->name('personnel.store');
        Route::patch('/personnel/{user}', [PersonnelController::class, 'update'])->name('personnel.update');
        Route::post('/personnel/{user}/toggle', [PersonnelController::class, 'toggle'])->name('personnel.toggle');
        Route::post('/personnel/{user}/reinitialiser', [PersonnelController::class, 'reinitialiser'])->name('personnel.reinitialiser');

        // Grille salariale (seul le Directeur la modifie) et suggestion de l'IA
        Route::get('/salaires', [SalaireController::class, 'index'])->name('salaires.index');
        Route::patch('/salaires/{user}', [SalaireController::class, 'update'])->name('salaires.update');
        Route::post('/salaires/{user}/suggestion', [SalaireController::class, 'suggestion'])->name('salaires.suggestion');

        // Validation de la paie (primes, retenues, date de disponibilité) et décision sur les avances
        Route::get('/paie', [AdminPaieController::class, 'index'])->name('paie.index');
        Route::get('/paie/{periode}', [AdminPaieController::class, 'show'])->name('paie.show');
        Route::patch('/paie/{periode}', [AdminPaieController::class, 'update'])->name('paie.update');
        Route::post('/paie/{periode}/renvoyer', [AdminPaieController::class, 'renvoyer'])->name('paie.renvoyer');
        Route::get('/avances', [AdminAvanceController::class, 'index'])->name('avances.index');
        Route::post('/avances/{avance}/decider', [AdminAvanceController::class, 'decider'])->name('avances.decider');
        Route::get('/absences', [AdminAbsenceController::class, 'index'])->name('absences.index');
        Route::post('/absences/{demande}/decider', [AdminAbsenceController::class, 'decider'])->name('absences.decider');

        // Tarifs & réglages (Directeur seul) : hospitalisation, catalogue des examens, paramètres généraux
        Route::get('/reglages', [ReglagesController::class, 'index'])->name('reglages.index');
        Route::patch('/reglages/parametres', [ReglagesController::class, 'parametres'])->name('reglages.parametres');
        Route::delete('/reglages/parametres/{cle}', [ReglagesController::class, 'reinitialiser'])->name('reglages.parametres.reinitialiser');
        Route::post('/reglages/examens', [ReglagesController::class, 'examenStore'])->name('reglages.examens.store');
        Route::patch('/reglages/examens/{examen}', [ReglagesController::class, 'examenUpdate'])->name('reglages.examens.update');
        Route::delete('/reglages/examens/{examen}', [ReglagesController::class, 'examenDestroy'])->name('reglages.examens.destroy');
        Route::post('/reglages/hospitalisation', [ReglagesController::class, 'categorieStore'])->name('reglages.categories.store');
        Route::patch('/reglages/hospitalisation/{categorie}', [ReglagesController::class, 'categorieUpdate'])->name('reglages.categories.update');
        Route::delete('/reglages/hospitalisation/{categorie}', [ReglagesController::class, 'categorieDestroy'])->name('reglages.categories.destroy');
        Route::patch('/reglages/lits', [ReglagesController::class, 'lits'])->name('reglages.lits');
        Route::post('/reglages/assurances', [ReglagesController::class, 'mutuelleStore'])->name('reglages.mutuelles.store');
        Route::patch('/reglages/assurances/{mutuelle}', [ReglagesController::class, 'mutuelleUpdate'])->name('reglages.mutuelles.update');
        Route::delete('/reglages/assurances/{mutuelle}', [ReglagesController::class, 'mutuelleDestroy'])->name('reglages.mutuelles.destroy');
    });
});

require __DIR__.'/auth.php';
