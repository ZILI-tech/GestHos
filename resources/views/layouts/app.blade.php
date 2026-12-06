@php
    $user = auth()->user();
    $role = $user?->roleEnum();
    $roleValue = $role?->value ?? 'patient';
    $unread = $user ? $user->unreadNotifications()->count() : 0;
    $garde = ($user && $user->isStaff() && ! $user->isSuperAdmin()) ? $user->gardeEnCours() : null;

    // Compteurs d'actions en attente affichés dans le menu (paie et avances)
    $aTraiter = ['paie_a_valider' => 0, 'avances_a_decider' => 0, 'salaires_a_annoncer' => 0, 'absences' => 0, 'absences_urgentes' => 0, 'rdv_a_prevenir' => 0, 'ventes_a_remettre' => 0];
    if ($role === \App\Enums\Role::SuperAdmin) {
        $aTraiter['absences'] = \App\Models\DemandeAbsence::where('statut', 'en_attente')->count();
        $aTraiter['absences_urgentes'] = \App\Models\DemandeAbsence::where('statut', 'en_attente')->where('urgente', true)->count();
        $aTraiter['paie_a_valider'] = \App\Models\PeriodePaie::where('statut', 'soumise')->count();
        $aTraiter['avances_a_decider'] = \App\Models\AvanceSalaire::where('statut', 'en_attente')->count();
    } elseif ($role === \App\Enums\Role::Secretaire) {
        $aTraiter['rdv_a_prevenir'] = \App\Models\RendezVous::where('statut', 'prevu')->where('reprogrammation', '>', 0)->whereNull('communique_at')->count();
    } elseif ($role === \App\Enums\Role::Pharmacien) {
        $aTraiter['ventes_a_remettre'] = \App\Models\VenteComptoir::where('statut', 'payee')->count();
    } elseif ($role === \App\Enums\Role::Comptable) {
        $aTraiter['salaires_a_annoncer'] = \App\Models\BulletinPaie::where('statut', 'valide')->whereDate('date_disponibilite', '<=', today())->count();
    }

    $menus = [
        'patient' => [
            ['route' => 'patient.dashboard', 'label' => 'Mon espace', 'icon' => 'home'],
            ['route' => 'patient.symptomes.create', 'label' => 'Déclarer des symptômes', 'icon' => 'plus'],
            ['route' => 'patient.dossiers.index', 'label' => 'Mes dossiers', 'icon' => 'folder'],
            ['route' => 'patient.profil.edit', 'label' => 'Mon profil médical', 'icon' => 'user'],
        ],
        'secretaire' => [
            ['route' => 'secretariat.dashboard', 'label' => 'Tableau de bord', 'icon' => 'home'],
            ['route' => 'secretariat.admission', 'label' => 'Admission (code / QR)', 'icon' => 'qr'],
            ['route' => 'secretariat.admission.directe', 'label' => 'Admission directe', 'icon' => 'plus'],
            ['route' => 'secretariat.blocs', 'label' => 'Cartographie des blocs', 'icon' => 'grid'],
            ['route' => 'secretariat.dossiers.index', 'label' => 'Tous les dossiers', 'icon' => 'folder'],
            ['route' => 'secretariat.rendez-vous.index', 'label' => 'Rendez-vous', 'icon' => 'calendar', 'badge' => $aTraiter['rdv_a_prevenir'], 'urgent' => $aTraiter['rdv_a_prevenir'] > 0],
        ],
        'medecin' => [
            ['route' => 'medecin.dashboard', 'label' => 'File d\'attente du bloc', 'icon' => 'home'],
            ['route' => 'medecin.patients', 'label' => 'Mes patients', 'icon' => 'folder'],
        ],
        'pharmacien' => [
            ['route' => 'pharmacie.dashboard', 'label' => 'Tableau de bord', 'icon' => 'home'],
            ['route' => 'pharmacie.ordonnances.index', 'label' => 'Ordonnances', 'icon' => 'rx'],
            ['route' => 'pharmacie.ventes.index', 'label' => 'Ventes au comptoir', 'icon' => 'cart', 'badge' => $aTraiter['ventes_a_remettre'], 'actif' => 'pharmacie.ventes.*'],
            ['route' => 'pharmacie.stocks.index', 'label' => 'Stocks & lots', 'icon' => 'box'],
            ['route' => 'pharmacie.peremptions', 'label' => 'Péremptions', 'icon' => 'alert'],
            ['route' => 'pharmacie.remboursements', 'label' => 'Remboursements', 'icon' => 'check'],
            ['route' => 'pharmacie.mouvements.index', 'label' => 'Mouvements', 'icon' => 'list'],
        ],
        'laborantin' => [
            ['route' => 'labo.dashboard', 'label' => 'Tableau de bord', 'icon' => 'home'],
            ['route' => 'labo.demandes.index', 'label' => 'Toutes les demandes', 'icon' => 'list'],
        ],
        'caissier' => [
            ['route' => 'caisse.dashboard', 'label' => 'Ma caisse', 'icon' => 'home'],
            ['route' => 'caisse.a-facturer', 'label' => 'Dossiers à facturer', 'icon' => 'plus'],
            ['route' => 'caisse.factures.index', 'label' => 'Factures', 'icon' => 'doc'],
            ['route' => 'caisse.suivi', 'label' => 'Suivi des paiements', 'icon' => 'check'],
            ['route' => 'caisse.sessions.index', 'label' => 'Sessions de caisse', 'icon' => 'list'],
        ],
        'comptable' => [
            ['route' => 'compta.dashboard', 'label' => 'Consolidation', 'icon' => 'home'],
            ['route' => 'compta.factures.index', 'label' => 'Factures', 'icon' => 'doc'],
            ['route' => 'compta.suivi', 'label' => 'Suivi des paiements', 'icon' => 'check'],
            ['route' => 'compta.sessions.index', 'label' => 'Sessions de caisse', 'icon' => 'list'],
            ['section' => 'Salaires'],
            ['route' => 'compta.personnel.index', 'label' => 'Personnel & salaires', 'icon' => 'users'],
            ['route' => 'compta.paie.index', 'label' => 'Paie mensuelle', 'icon' => 'money', 'badge' => $aTraiter['salaires_a_annoncer'], 'actif' => 'compta.paie.*'],
            ['route' => 'compta.avances.index', 'label' => 'Avances sur salaire', 'icon' => 'hand'],
        ],
        'superadmin' => [
            ['route' => 'admin.dashboard', 'label' => 'Supervision', 'icon' => 'home'],
            ['route' => 'admin.blocs.index', 'label' => 'Blocs & lits', 'icon' => 'grid'],
            ['route' => 'admin.personnel.index', 'label' => 'Personnel & accès', 'icon' => 'users'],
            ['route' => 'admin.dossiers.index', 'label' => 'Dossiers patients', 'icon' => 'folder'],
            ['route' => 'admin.journal', 'label' => 'Journal d\'activité', 'icon' => 'list'],
            ['route' => 'admin.gardes', 'label' => 'Suivi des gardes', 'icon' => 'clock'],
            ['route' => 'admin.affluence', 'label' => 'Prédiction d\'affluence', 'icon' => 'chart'],
            ['route' => 'admin.reglages.index', 'label' => 'Tarifs & réglages', 'icon' => 'cog'],
            ['section' => 'Salaires'],
            ['route' => 'admin.salaires.index', 'label' => 'Grille salariale & IA', 'icon' => 'sparkle'],
            ['route' => 'admin.paie.index', 'label' => 'Validation de la paie', 'icon' => 'money', 'badge' => $aTraiter['paie_a_valider'], 'actif' => 'admin.paie.*'],
            ['route' => 'admin.avances.index', 'label' => 'Avances sur salaire', 'icon' => 'hand', 'badge' => $aTraiter['avances_a_decider']],
            ['route' => 'admin.absences.index', 'label' => 'Congés & permissions', 'icon' => 'calendar', 'badge' => $aTraiter['absences'], 'urgent' => $aTraiter['absences_urgentes'] > 0],
        ],
    ];
    $menu = $menus[$roleValue] ?? [];
    if ($role === \App\Enums\Role::SuperAdmin) {
        $supervision = [
            ['route' => 'secretariat.dashboard', 'label' => 'Vue secrétariat', 'icon' => 'eye'],
            ['route' => 'medecin.dashboard', 'label' => 'Vue médecin', 'icon' => 'eye'],
            ['route' => 'pharmacie.dashboard', 'label' => 'Vue pharmacie', 'icon' => 'eye'],
            ['route' => 'labo.dashboard', 'label' => 'Vue laboratoire', 'icon' => 'eye'],
            ['route' => 'caisse.dashboard', 'label' => 'Vue caisse', 'icon' => 'eye'],
            ['route' => 'compta.dashboard', 'label' => 'Vue comptabilité', 'icon' => 'eye'],
        ];
    }

    $icons = [
        'home' => 'M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75',
        'plus' => 'M12 4.5v15m7.5-7.5h-15',
        'folder' => 'M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z',
        'user' => 'M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z',
        'users' => 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z',
        'qr' => 'M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 013.75 9.375v-4.5zM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 01-1.125-1.125v-4.5zM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0113.5 9.375v-4.5zM6.75 6.75h.75v.75h-.75v-.75zM6.75 16.5h.75v.75h-.75v-.75zM16.5 6.75h.75v.75h-.75v-.75zM13.5 13.5h.75v.75h-.75v-.75zM13.5 19.5h.75v.75h-.75v-.75zM19.5 13.5h.75v.75h-.75v-.75zM19.5 19.5h.75v.75h-.75v-.75zM16.5 16.5h.75v.75h-.75v-.75z',
        'grid' => 'M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z',
        'rx' => 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z',
        'cart' => 'M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z',
        'box' => 'M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z',
        'alert' => 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z',
        'list' => 'M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM3.75 12h.007v.008H3.75V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm-.375 5.25h.007v.008H3.75v-.008zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z',
        'doc' => 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z',
        'clock' => 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
        'chart' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z',
        'eye' => 'M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
        'bell' => 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0',
        'check' => 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'money' => 'M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z',
        'sparkle' => 'M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z',
        'calendar' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5',
        'cog' => 'M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 010 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 010-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
        'hand' => 'M10.05 4.575a1.575 1.575 0 10-3.15 0v3m3.15-3v-1.5a1.575 1.575 0 013.15 0v1.5m-3.15 0l.075 5.925m3.075.75V4.575m0 0a1.575 1.575 0 013.15 0V15M6.9 7.575a1.575 1.575 0 10-3.15 0v8.175a6.75 6.75 0 006.75 6.75h2.018a5.25 5.25 0 003.712-1.538l1.732-1.732a5.25 5.25 0 001.538-3.712l.003-2.024a.668.668 0 01.198-.471 1.575 1.575 0 10-2.228-2.228 3.818 3.818 0 00-1.12 2.687M6.9 7.575V12m6.27 4.318A4.49 4.49 0 0116.35 15m.002 0h-.002',
    ];
@endphp
<!DOCTYPE html>
<html lang="fr" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' — ' : '' }}{{ config('app.name', 'GestHos') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />
    @include('partials.icones')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full font-sans text-slate-800 antialiased" x-data="{ sidebar: false }">
<div class="min-h-full lg:flex">

    {{-- ===================== SIDEBAR ===================== --}}
    <div x-show="sidebar" x-cloak class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden" @click="sidebar = false"></div>
    <aside class="fixed inset-y-0 left-0 z-50 w-72 transform bg-slate-900 text-slate-200 transition-transform lg:static lg:translate-x-0 lg:flex-shrink-0 flex flex-col"
           :class="sidebar ? 'translate-x-0' : '-translate-x-full'">
        <div class="flex h-16 items-center gap-3 border-b border-white/10 px-5">
            <a href="{{ route('home') }}" class="flex items-center rounded-xl bg-white px-3 py-1.5 shadow-sm" title="GestHos — Hospital Management Software">
                <x-application-logo class="h-7" />
            </a>
            <button class="ml-auto lg:hidden text-slate-400" @click="sidebar = false" aria-label="Fermer">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="px-5 py-4 border-b border-white/10">
            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">{{ $user?->isPatient() ? 'Portail patient' : 'Intranet hôpital' }}</p>
            <p class="mt-1 truncate font-semibold text-white">{{ $user?->name }}</p>
            <p class="truncate text-xs text-slate-400">{{ $user?->roleLabel() }}@if($user?->bloc) · {{ $user->bloc->nom }}@endif</p>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1">
            @foreach($menu as $item)
                @if(isset($item['section']))
                    <p class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-widest text-slate-500">{{ $item['section'] }}</p>
                    @continue
                @endif
                @php $active = request()->routeIs($item['route']) || (isset($item['actif']) && request()->routeIs($item['actif'])); @endphp
                <a href="{{ route($item['route']) }}"
                   class="group flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ $active ? 'bg-white/10 text-white' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                    <svg class="h-5 w-5 flex-shrink-0 {{ $active ? 'text-accent-500' : 'text-slate-500 group-hover:text-slate-300' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$item['icon']] ?? $icons['list'] }}"/></svg>
                    <span class="flex-1">{{ $item['label'] }}</span>
                    @if(! empty($item['badge']))
                        @if(! empty($item['urgent']))<span class="animate-pulse rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] font-extrabold text-white" title="Demande urgente">{{ $item['badge'] }}</span>
                        @else<span class="rounded-full bg-amber-400 px-1.5 py-0.5 text-[10px] font-extrabold text-slate-900">{{ $item['badge'] }}</span>@endif
                    @endif
                </a>
            @endforeach

            @isset($supervision)
                <p class="px-3 pt-5 pb-1 text-[10px] font-bold uppercase tracking-widest text-slate-500">Supervision des espaces</p>
                @foreach($supervision as $item)
                    <a href="{{ route($item['route']) }}" class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-slate-400 hover:bg-white/5 hover:text-white transition">
                        <svg class="h-4 w-4 text-slate-600 group-hover:text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['eye'] }}"/></svg>
                        {{ $item['label'] }}
                    </a>
                @endforeach
            @endisset
        </nav>

        <div class="border-t border-white/10 p-4 space-y-2">
            @if($user && $user->isStaff() && ! $user->isSuperAdmin())
                <form method="POST" action="{{ route('garde.pointer') }}">
                    @csrf
                    @if($garde)
                        <button class="w-full flex items-center justify-between rounded-lg bg-emerald-500/15 px-3 py-2 text-xs font-semibold text-emerald-300 hover:bg-emerald-500/25 transition">
                            <span class="flex items-center gap-2"><span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>En garde depuis {{ $garde->arrivee_at->format('H:i') }}</span>
                            <span class="underline">Terminer</span>
                        </button>
                    @else
                        <button class="w-full rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-slate-300 hover:bg-white/10 transition">Pointer ma prise de garde</button>
                    @endif
                </form>
            @endif
            @if($user && $user->isStaff())
                <a href="{{ route('salaire.mon') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-xs {{ request()->routeIs('salaire.mon') ? 'bg-white/10 text-white' : 'text-slate-300 hover:text-white' }}">
                    <svg class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['money'] }}"/></svg>Mon salaire
                </a>
                @unless($user->isSuperAdmin())
                    <a href="{{ route('absences.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-xs {{ request()->routeIs('absences.*') ? 'bg-white/10 text-white' : 'text-slate-300 hover:text-white' }}">
                        <svg class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['calendar'] }}"/></svg>Congés & permissions
                    </a>
                @endunless
            @endif
            <a href="{{ route('profile.edit') }}" class="block rounded-lg px-3 py-2 text-xs text-slate-400 hover:text-white">Mon compte & mot de passe</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="w-full rounded-lg px-3 py-2 text-left text-xs font-semibold text-rose-300 hover:bg-rose-500/10 transition">Se déconnecter</button>
            </form>
        </div>
    </aside>

    {{-- ===================== MAIN ===================== --}}
    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-30 flex h-16 items-center gap-4 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
            <button class="lg:hidden text-slate-600" @click="sidebar = true" aria-label="Menu">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-base font-bold text-slate-900 sm:text-lg">{{ $header ?? ($title ?? '') }}</h1>
            </div>
            <div class="hidden sm:block text-right text-xs text-slate-500" x-data="horloge">
                <div class="font-semibold text-slate-700 tabular-nums" x-text="heure"></div>
                <div x-text="date"></div>
            </div>
            {{-- Notifications en temps réel : compteur, alertes et son --}}
            <div class="flex items-center gap-1"
                 x-data="notificationsLive({ url: @js(route('notifications.flux')), lireUrl: @js(route('notifications.lire', '__ID__')), intervalle: {{ (int) config('gesthos.notifications_intervalle', 15) }}, utilisateur: {{ (int) $user?->id }}, nonLues: {{ (int) $unread }} })">
                <button type="button" @click="basculerSon()" class="relative rounded-full p-2 transition hover:bg-slate-100"
                        :class="sonActif ? (sonBloque ? 'text-amber-500' : 'text-slate-500 hover:text-slate-800') : 'text-slate-300 hover:text-slate-500'"
                        :title="sonActif ? (sonBloque ? 'Son activé — cliquez sur la page pour autoriser le son du navigateur' : 'Son des notifications activé (cliquer pour couper)') : 'Son des notifications coupé (cliquer pour activer)'">
                    <svg x-show="sonActif" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M19.114 5.636a9 9 0 010 12.728M16.463 8.288a5.25 5.25 0 010 7.424M6.75 8.25l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75z"/></svg>
                    <svg x-show="! sonActif" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75L19.5 12m0 0l2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6l4.72-4.72a.75.75 0 011.28.531V19.94a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.506-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.395C2.806 8.757 3.63 8.25 4.51 8.25H6.75z"/></svg>
                    <span x-show="sonActif && sonBloque" x-cloak class="absolute right-1 top-1 h-2 w-2 rounded-full bg-amber-400"></span>
                </button>
                <a href="{{ route('notifications.index') }}" class="relative rounded-full p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-800 transition" title="Notifications">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['bell'] }}"/></svg>
                    <span x-show="nonLues > 0" x-text="nonLues > 99 ? '99+' : nonLues" @if(! $unread) style="display: none" @endif
                          class="absolute -top-0.5 -right-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white">{{ $unread > 99 ? '99+' : $unread }}</span>
                </a>

                {{-- Alertes (toasts) des nouvelles notifications --}}
                <div class="pointer-events-none fixed right-4 top-20 z-[60] flex w-[22rem] max-w-[calc(100vw-2rem)] flex-col gap-3" aria-live="polite">
                    <template x-for="t in toasts" :key="t.cle">
                        <div x-transition.opacity.duration.300ms class="pointer-events-auto overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
                            <div class="flex gap-3 p-4">
                                <span class="mt-1 h-2.5 w-2.5 flex-shrink-0 rounded-full" :class="couleur(t.niveau)"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-bold text-slate-900" x-text="t.titre"></p>
                                    <p class="mt-0.5 text-sm text-slate-600" x-text="t.message"></p>
                                    <div class="mt-2 flex gap-3 text-xs font-semibold">
                                        <button type="button" x-show="t.url" @click="ouvrir(t)" class="text-brand-600 hover:underline">Ouvrir</button>
                                        <button type="button" @click="fermer(t.cle)" class="text-slate-500 hover:underline">Fermer</button>
                                    </div>
                                </div>
                            </div>
                            <div class="h-1" :class="couleur(t.niveau)"></div>
                        </div>
                    </template>
                </div>
            </div>
            <div class="hidden sm:flex h-9 w-9 items-center justify-center rounded-full bg-gradient-to-br from-brand-600 to-accent-600 text-sm font-bold text-white">
                {{ Str::upper(Str::substr($user?->name ?? '?', 0, 1)) }}
            </div>
        </header>

        <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
            <x-flash />
            {{ $slot }}
        </main>

        <footer class="px-6 py-4 text-center text-xs text-slate-400">
            {{ config('gesthos.etablissement') }} · GestHos SIH-IA · {{ date('Y') }}
        </footer>
    </div>
</div>
</body>
</html>
