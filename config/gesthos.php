<?php

return [

    // Nom affiché de l'établissement
    'etablissement' => env('GESTHOS_ETABLISSEMENT', 'Centre Hospitalier GestHos'),

    // Coordonnées affichées sur la page d'accueil publique (demande de démonstration, contact).
    // whatsapp : indicatif + numéro, chiffres seuls (lien https://wa.me/…).
    'contact' => [
        'email' => env('GESTHOS_CONTACT_EMAIL', 'tchakalaz@gmail.com'),
        'telephones' => ['(+228) 92 69 79 70', '(+228) 97 36 58 70'],
        'whatsapp' => env('GESTHOS_CONTACT_WHATSAPP', '22892697970'),
    ],

    // Devise utilisée pour la facturation
    'devise' => env('GESTHOS_DEVISE', 'FCFA'),

    // Tarif forfaitaire d'une consultation (facturé à la clôture médicale du dossier)
    'tarif_consultation' => (int) env('GESTHOS_TARIF_CONSULTATION', 5000),
    // Consultation de suivi (patient reçu à son rendez-vous) ; 0 = gratuite
    // Durée minimale (heures) d'une journée de garde pour qu'elle soit payée ; 0 = toute journée pointée compte
    'garde_heures_minimum' => (int) env('GESTHOS_GARDE_HEURES_MINIMUM', 0),
    'tarif_consultation_suivi' => (int) env('GESTHOS_TARIF_CONSULTATION_SUIVI', env('GESTHOS_TARIF_CONSULTATION', 5000)),

    // Tarif d'une nuitée d'hospitalisation (lit occupé) : facturation au nombre de nuits. Valeur de départ de la
    // catégorie « Hospitalisation standard » ; ensuite, le Directeur gère les tarifs dans « Tarifs & réglages ».
    'tarif_nuitee' => (int) env('GESTHOS_TARIF_NUITEE', 15000),

    // Nombre de nuitées facturées au minimum par hospitalisation (0 = aucun minimum)
    'hospitalisation_minimum_nuitees' => (int) env('GESTHOS_HOSPITALISATION_MINIMUM_NUITEES', 1),

    // Seuils d'alerte de péremption (jours)
    'peremption_alerte_jours' => 90,
    'peremption_critique_jours' => 30,

    // Longueur du code d'accès patient (hors préfixe PAT-)
    'code_acces_longueur' => 6,

    // Seuil d'occupation (en %) au-delà duquel un bloc est considéré saturé par le triage
    'bloc_saturation' => 90,

    // Secrétariat : durée (minutes) pendant laquelle un dossier reste ouvert après saisie du code ou du PIN
    'secretariat_acces_minutes' => (int) env('GESTHOS_SECRETARIAT_ACCES_MINUTES', 60),

    // Notifications : intervalle (secondes) de vérification des nouvelles notifications (son + alerte)
    'notifications_intervalle' => (int) env('GESTHOS_NOTIFICATIONS_INTERVALLE', 15),

    /*
    |--------------------------------------------------------------------------
    | Paie : référentiel utilisé par l'assistant IA de suggestion de salaire
    |--------------------------------------------------------------------------
    | Montants mensuels bruts en devise locale. Le Directeur reste seul décideur : l'IA ne fait que
    | proposer un montant justifié, qu'il applique ou non. Ajustez ces valeurs à la politique de
    | l'établissement ; l'IA se recale aussi automatiquement sur les salaires déjà fixés.
    */
    'paie' => [
        // Salaire de référence par fonction, pour le niveau d'études habituel du poste, débutant, CDI, temps plein
        'reference_fonction' => [
            'secretaire' => 120000,
            'caissier' => 130000,
            'laborantin' => 180000,
            'comptable' => 220000,
            'pharmacien' => 350000,
            'medecin' => 450000,
            'superadmin' => 800000,
        ],
        // Niveau d'études habituel du poste (sert de point de comparaison)
        'niveau_habituel' => [
            'secretaire' => 'bac2',
            'caissier' => 'bac',
            'laborantin' => 'licence',
            'comptable' => 'licence',
            'pharmacien' => 'doctorat',
            'medecin' => 'doctorat',
            'superadmin' => 'master',
        ],
        // Écart par niveau d'études au-dessus / en dessous du niveau habituel
        'pas_niveau_etude' => 0.07,
        // Expérience dans le métier : % par année jusqu'à 10 ans, puis % par année au-delà, plafond
        'experience_pct_10_ans' => 0.03,
        'experience_pct_au_dela' => 0.015,
        'experience_plafond' => 0.45,
        // Ancienneté dans l'établissement : % par année, plafond
        'anciennete_pct' => 0.01,
        'anciennete_plafond' => 0.15,
        // Diplômes / certifications complémentaires : % par diplôme au-delà du premier, plafond
        'diplome_pct' => 0.02,
        'diplome_plafond' => 0.10,
        // Coefficient selon le statut d'emploi
        'coef_statut' => [
            'stagiaire' => 0.50,
            'vacataire' => 0.75,
            'cdd' => 0.95,
            'cdi' => 1.00,
            'fonctionnaire' => 1.05,
        ],
        // Majoration selon les responsabilités
        'majoration_responsabilite' => [
            'aucune' => 0.00,
            'encadrement' => 0.10,
            'chef_service' => 0.20,
            'direction' => 0.35,
        ],
        // Arrondi de la suggestion
        'arrondi' => 5000,
        // Prime par jour de garde suggérée par défaut (modifiable employé par employé)
        'prime_garde_defaut' => 5000,
        // Plafond conseillé d'une avance sur salaire (en % du salaire de base) : au-delà, alerte dans le document
        'avance_plafond_conseille' => 0.50,
    ],
];
