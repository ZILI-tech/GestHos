@php
    // Coordonnées de contact (config/gesthos.php › contact)
    $contact = config('gesthos.contact', []);
    $email = $contact['email'] ?? 'tchakalaz@gmail.com';
    $telephones = $contact['telephones'] ?? ['(+228) 92 69 79 70', '(+228) 97 36 58 70'];
    $whatsapp = preg_replace('/\D/', '', (string) ($contact['whatsapp'] ?? '22892697970'));
    $tel = fn (string $numero) => 'tel:+'.preg_replace('/\D/', '', $numero);
    $messageDemo = "Bonjour, je souhaite une démonstration de GestHos pour mon établissement.";
    $lienWhatsapp = 'https://wa.me/'.$whatsapp.'?text='.rawurlencode($messageDemo);
    $lienEmail = 'mailto:'.$email.'?subject='.rawurlencode('Demande de démonstration GestHos');
    $espaceRoute = auth()->check() ? route(auth()->user()->dashboardRoute()) : null;

    $espaces = [
        ['Patient', 'M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z',
            "Pré-enregistrement en ligne, symptômes écrits ou dictés, pass d'accès (QR code et PIN), suivi du parcours en temps réel et rappels de rendez-vous."],
        ['Secrétariat', 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z',
            "Alerte dès qu'un patient se pré-enregistre, admission par code ou directe, orientation vers les blocs, remise du dossier de sortie et rendez-vous à communiquer."],
        ['Médecins', 'M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z',
            "File d'attente classée par gravité, constantes, observations datées et dictées, diagnostic CIM-11, examens, ordonnances avec contrôle des allergies, rendez-vous de suivi."],
        ['Pharmacie', 'M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23-.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5',
            "Ordonnances reçues en direct, délivrance par lots (premier périmé, premier sorti), stocks et péremptions, vente au comptoir, remboursements par mutuelle."],
        ['Laboratoire & imagerie', 'M3.75 3v11.25A2.25 2.25 0 006 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-2.25m-7.5 0h7.5m-7.5 0l-1 3m8.5-3l1 3m0 0l.5 1.5m-.5-1.5h-9.5m0 0l-.5 1.5M9 11.25v1.5M12 9v3.75m3-6v6',
            "Demandes d'examens reçues des médecins, prise en charge, tarif des examens hors catalogue, résultats publiés et notifiés au médecin traitant."],
        ['Caisse & assurances', 'M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z',
            "Une seule facture par dossier, mutuelles avec un taux par type d'acte, espèces, Mobile Money ou carte, reçus signés, sessions de caisse avec alerte d'écart."],
        ['Comptabilité', 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z',
            "Recettes consolidées, factures et sessions de caisse, solde par moyen de paiement, avances sur salaire et préparation de la paie."],
        ['Direction', 'M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z',
            "Supervision en temps réel, blocs et lits, personnel et accès, tarifs et réglages, journal d'activité, prévision d'affluence, grille salariale et validation de la paie."],
        ['Personnel', 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5',
            "Congés et permissions (une permission urgente arrive en alerte rouge chez le Directeur), pointage des gardes, avances, bulletins de paie signés."],
    ];

    $parcours = [
        ['Pré-enregistrement', "Le patient décrit ou dicte ses symptômes depuis son téléphone et reçoit son code d'accès. Le secrétariat est prévenu aussitôt."],
        ['Accueil & orientation', "Admission par code ou directe. La gravité est évaluée et l'IA suggère un bloc : le secrétariat garde la décision."],
        ['Prise en charge', "Le médecin note constantes et observations datées, pose le diagnostic, demande des examens et prescrit."],
        ['Examens & pharmacie', "Le laboratoire publie les résultats au médecin ; la pharmacie délivre l'ordonnance sans jamais sortir un lot périmé."],
        ['Caisse', "Chaque acte s'ajoute à la facture unique du dossier, avec la part de l'assurance et celle du patient. Reçus signés."],
        ['Sortie & suivi', "Le dossier de sortie signé est remis une fois tout réglé. Le rendez-vous de suivi est rappelé au médecin et au patient."],
    ];

    $apercus = [
        ['secretariat', 'Secrétariat', "Patients à orienter, dossiers à remettre, pré-enregistrements du jour et occupation des blocs."],
        ['medecin', 'Médecin', "Le dossier du patient : symptômes, allergies, observations datées sur calendrier, prise en charge."],
        ['pharmacie', 'Pharmacie', "Ordonnances à délivrer, ruptures, lots expirants, ventes au comptoir et valeur du stock."],
        ['laboratoire', 'Laboratoire', "Demandes en attente, examens en cours d'analyse et résultats publiés dans la journée."],
        ['caisse', 'Caisse', "Encaissé du jour, dossiers à facturer, ventes de la pharmacie et session de caisse ouverte."],
        ['direction', 'Direction', "Supervision globale : patients, recettes, délais, ruptures, et les demandes urgentes en rouge."],
        ['patient', 'Patient', "Le parcours suivi étape par étape, le pass d'accès avec QR code et la prise en charge en cours."],
    ];

    $garanties = [
        ['Journal immuable', "Chaque action importante est enregistrée avec son auteur et son heure. Rien ne s'efface, rien ne se modifie."],
        ['Signatures électroniques', "Reçus, dossiers de sortie, bulletins et décisions signés à l'écran : horodatés, définitifs, vérifiables."],
        ['Accès contrôlés', "Un code unique par membre du personnel ; le dossier d'un patient s'ouvre avec son code ou son PIN chiffré."],
        ['Soins plus sûrs', "Alerte si un médicament touche une allergie déclarée (même molécule, même famille ou allergie croisée)."],
        ["L'humain décide", "L'IA conseille (gravité, bloc, affluence, salaires) mais ne remplace jamais le choix du soignant ou du Directeur."],
        ['Installé chez vous', "Sur l'ordinateur de votre établissement, utilisé depuis les PC et les téléphones, avec démarrage automatique."],
    ];
@endphp
<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>GestHos — Logiciel de gestion hospitalière</title>
        <meta name="description" content="GestHos relie patient, secrétariat, médecins, pharmacie, laboratoire, caisse, comptabilité et direction autour d'un dossier patient unique. Demandez une démonstration : {{ $telephones[0] ?? '' }} · {{ $email }}.">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />

        @include('partials.icones')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            body { font-family: 'Inter', ui-sans-serif, system-ui, sans-serif; }
            [x-cloak] { display: none !important; }
            .gh-grad { background: linear-gradient(135deg, #1d4ed8 0%, #0891b2 100%); }
            .gh-grad-texte { background: linear-gradient(135deg, #1d4ed8 0%, #0891b2 100%); -webkit-background-clip: text; background-clip: text; color: transparent; }
            .gh-nuit { background: radial-gradient(ellipse at top left, #1e3a8a 0%, #0f172a 55%, #082f49 100%); }
        </style>
        <script>
            // Formulaire de contact : compose le message et l'ouvre dans WhatsApp ou la messagerie (rien n'est enregistré).
            window.contactGesthos = (cfg) => ({
                nom: '', etablissement: '', telephone: '', message: '',
                texte() {
                    const l = ['Bonjour, je souhaite une démonstration de GestHos.'];
                    if (this.nom.trim()) l.push('Nom : ' + this.nom.trim());
                    if (this.etablissement.trim()) l.push('Établissement : ' + this.etablissement.trim());
                    if (this.telephone.trim()) l.push('Téléphone : ' + this.telephone.trim());
                    if (this.message.trim()) l.push('', this.message.trim());
                    return l.join('\n');
                },
                whatsapp() { window.open('https://wa.me/' + cfg.whatsapp + '?text=' + encodeURIComponent(this.texte()), '_blank', 'noopener'); },
                email() { window.location.href = 'mailto:' + cfg.email + '?subject=' + encodeURIComponent('Demande de démonstration GestHos') + '&body=' + encodeURIComponent(this.texte()); },
            });
        </script>
    </head>
    <body class="antialiased bg-white text-slate-800" x-data="{ menu: false }">

        {{-- =========================== BANDEAU CONTACT =========================== --}}
        <div class="bg-slate-900 text-slate-300 text-xs sm:text-sm">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2 flex items-center justify-between gap-4">
                <p class="hidden md:block">Vous souhaitez GestHos pour votre établissement ? Parlons-en.</p>
                <div class="flex flex-wrap items-center gap-x-5 gap-y-1 w-full md:w-auto justify-center md:justify-end">
                    @foreach ($telephones as $numero)
                        <a href="{{ $tel($numero) }}" class="inline-flex items-center gap-1.5 hover:text-white transition">
                            <svg class="w-3.5 h-3.5 text-cyan-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z"/></svg>
                            {{ $numero }}
                        </a>
                    @endforeach
                    <a href="{{ $lienEmail }}" class="inline-flex items-center gap-1.5 hover:text-white transition">
                        <svg class="w-3.5 h-3.5 text-cyan-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/></svg>
                        {{ $email }}
                    </a>
                </div>
            </div>
        </div>

        {{-- =========================== EN-TÊTE =========================== --}}
        <header class="sticky top-0 z-50 bg-white/90 backdrop-blur border-b border-slate-100">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between h-16 lg:h-20">
                    <a href="{{ url('/') }}" class="shrink-0"><x-application-logo mention class="h-10 lg:h-12" /></a>

                    <nav class="hidden xl:flex items-center gap-8 text-sm font-semibold text-slate-600">
                        <a href="#fonctionnalites" class="hover:text-slate-900 transition">Fonctionnalités</a>
                        <a href="#parcours" class="hover:text-slate-900 transition">Parcours patient</a>
                        <a href="#apercu" class="hover:text-slate-900 transition">Aperçu</a>
                        <a href="#contact" class="hover:text-slate-900 transition">Contact</a>
                    </nav>

                    <div class="hidden xl:flex items-center gap-5">
                        @auth
                            <a href="{{ $espaceRoute }}" class="gh-grad inline-flex items-center px-5 py-2.5 rounded-lg text-sm font-semibold text-white shadow-sm hover:opacity-90 transition">Accéder à mon espace</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="text-sm font-semibold text-slate-500 hover:text-slate-800 transition px-2">Déconnexion</button>
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="text-sm font-semibold text-slate-600 hover:text-slate-900 transition">Espace patient</a>
                            <a href="{{ route('hopital.login') }}" class="text-sm font-semibold text-slate-600 hover:text-slate-900 transition">Espace professionnel</a>
                            <a href="#contact" class="gh-grad inline-flex items-center px-5 py-2.5 rounded-lg text-sm font-semibold text-white shadow-sm hover:opacity-90 transition">Demander une démo</a>
                        @endauth
                    </div>

                    <button type="button" class="xl:hidden p-2 -mr-2 text-slate-700" @click="menu = !menu" :aria-expanded="menu" aria-label="Menu">
                        <svg x-show="!menu" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
                        <svg x-show="menu" x-cloak class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                <div x-show="menu" x-cloak @click="menu = false" class="xl:hidden pb-5 flex flex-col gap-1 border-t border-slate-100 pt-3">
                    <a href="#fonctionnalites" class="text-sm font-semibold text-slate-700 py-2">Fonctionnalités</a>
                    <a href="#parcours" class="text-sm font-semibold text-slate-700 py-2">Parcours patient</a>
                    <a href="#apercu" class="text-sm font-semibold text-slate-700 py-2">Aperçu</a>
                    <a href="#contact" class="text-sm font-semibold text-slate-700 py-2">Contact</a>
                    <div class="grid sm:grid-cols-2 gap-3 pt-3">
                        @auth
                            <a href="{{ $espaceRoute }}" class="gh-grad sm:col-span-2 text-center px-4 py-2.5 rounded-lg text-sm font-semibold text-white">Accéder à mon espace</a>
                        @else
                            <a href="{{ route('login') }}" class="text-center px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-700 border border-slate-200">Espace patient</a>
                            <a href="{{ route('hopital.login') }}" class="text-center px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-700 border border-slate-200">Espace professionnel</a>
                            <a href="#contact" class="gh-grad sm:col-span-2 text-center px-4 py-2.5 rounded-lg text-sm font-semibold text-white">Demander une démo</a>
                        @endauth
                    </div>
                </div>
            </div>
        </header>

        <main>
            {{-- =========================== ACCROCHE =========================== --}}
            <section class="relative overflow-hidden" style="background: radial-gradient(ellipse at top right, #e0f2fe 0%, #eff6ff 25%, #ffffff 60%);">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-12 pb-16 lg:pt-20 lg:pb-24">
                    <div class="grid lg:grid-cols-12 gap-12 lg:gap-10 items-center">
                        <div class="lg:col-span-6">
                            <p class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider text-blue-700 bg-blue-50 border border-blue-100">
                                <span class="w-1.5 h-1.5 rounded-full bg-cyan-500"></span>Logiciel de gestion hospitalière
                            </p>
                            <h1 class="mt-5 text-4xl sm:text-5xl font-extrabold tracking-tight text-slate-900 leading-[1.08]">
                                Du premier symptôme à la sortie, <span class="gh-grad-texte">tout votre hôpital sur une seule plateforme.</span>
                            </h1>
                            <p class="mt-6 text-lg text-slate-600 leading-relaxed">
                                GestHos relie le patient, le secrétariat, les médecins, la pharmacie, le laboratoire, la caisse,
                                la comptabilité et la direction autour d'un dossier patient unique. Chaque acte est tracé, facturé et signé.
                            </p>
                            <div class="mt-8 flex flex-col sm:flex-row gap-3">
                                <a href="#contact" class="gh-grad inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl text-white font-semibold whitespace-nowrap shadow-lg shadow-blue-900/10 hover:opacity-90 transition">
                                    Demander une démonstration
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                                </a>
                                <a href="{{ $lienWhatsapp }}" target="_blank" rel="noopener" class="inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl font-semibold whitespace-nowrap border-2 border-emerald-200 text-emerald-700 bg-white hover:bg-emerald-50 transition">
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 01-2.555-.337A5.972 5.972 0 015.41 20.97a5.969 5.969 0 01-.474-.065 4.48 4.48 0 00.978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z"/></svg>
                                    Écrire sur WhatsApp
                                </a>
                            </div>
                            <p class="mt-6 text-sm text-slate-500">
                                Déjà inscrit ?
                                <a href="{{ route('login') }}" class="font-semibold text-blue-700 hover:underline">Espace patient</a>
                                <span class="text-slate-300 mx-1">·</span>
                                <a href="{{ route('hopital.login') }}" class="font-semibold text-blue-700 hover:underline">Espace professionnel</a>
                            </p>
                        </div>

                        <div class="lg:col-span-6 relative">
                            {{-- Fenêtre de navigateur avec une vraie capture de GestHos --}}
                            <div class="rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-300/60 overflow-hidden xl:ml-10">
                                <div class="flex items-center gap-1.5 px-4 py-2.5 bg-slate-100 border-b border-slate-200">
                                    <span class="w-2.5 h-2.5 rounded-full bg-rose-400"></span>
                                    <span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>
                                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                                    <span class="ml-3 flex-1 max-w-xs rounded-md bg-white px-3 py-0.5 text-[11px] text-slate-400 truncate">GestHos — Dossier patient</span>
                                </div>
                                <img src="{{ asset('images/accueil/medecin.webp') }}" width="1400" height="940" alt="Dossier patient dans l'espace médecin de GestHos" class="w-full h-auto block" fetchpriority="high">
                            </div>
                            {{-- Téléphone : espace patient --}}
                            <div class="hidden sm:block lg:hidden xl:block absolute -bottom-10 -left-2 xl:-left-6 w-36 xl:w-44 rounded-[1.75rem] border-[6px] border-slate-900 bg-slate-900 shadow-2xl overflow-hidden">
                                <img src="{{ asset('images/accueil/patient-mobile.webp') }}" width="540" height="1107" alt="Espace patient de GestHos sur téléphone" class="w-full h-auto block rounded-[1.25rem]">
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- =========================== POINTS CLÉS =========================== --}}
            <section class="border-y border-slate-100 bg-slate-50">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 grid grid-cols-2 lg:grid-cols-4 gap-6 lg:gap-10">
                    @foreach ([
                        ['8', 'espaces métiers', 'reliés au même dossier patient'],
                        ['6', 'étapes suivies', 'par le patient, en temps réel'],
                        ['1', 'facture par dossier', "avec la part de l'assurance par type d'acte"],
                        ['PC', '& téléphone', "s'installe sur l'écran d'accueil"],
                    ] as [$chiffre, $titre, $detail])
                        <div>
                            <p class="text-3xl lg:text-4xl font-extrabold gh-grad-texte">{{ $chiffre }}</p>
                            <p class="mt-1 font-bold text-slate-900">{{ $titre }}</p>
                            <p class="text-sm text-slate-500">{{ $detail }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- =========================== FONCTIONNALITÉS =========================== --}}
            <section id="fonctionnalites" class="scroll-mt-24 py-20 lg:py-24">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div class="max-w-2xl">
                        <p class="text-sm font-bold uppercase tracking-wider text-cyan-700">Fonctionnalités</p>
                        <h2 class="mt-2 text-3xl sm:text-4xl font-extrabold text-slate-900">Chaque service a son espace, tous travaillent sur le même dossier.</h2>
                        <p class="mt-4 text-slate-500 text-lg">Une information saisie une fois suit le patient partout : du secrétariat au médecin, du laboratoire à la pharmacie, jusqu'à la caisse.</p>
                    </div>
                    <div class="mt-12 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
                        @foreach ($espaces as [$titre, $icone, $texte])
                            <div class="rounded-2xl p-6 border border-slate-200/80 bg-white hover:shadow-lg hover:border-slate-200 transition">
                                <div class="gh-grad w-11 h-11 rounded-xl flex items-center justify-center text-white">
                                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icone }}"/></svg>
                                </div>
                                <h3 class="mt-4 text-lg font-bold text-slate-900">{{ $titre }}</h3>
                                <p class="mt-2 text-sm text-slate-500 leading-relaxed">{{ $texte }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            {{-- =========================== PARCOURS =========================== --}}
            <section id="parcours" class="scroll-mt-24 py-20 lg:py-24 bg-slate-50 border-y border-slate-100">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div class="max-w-2xl mx-auto text-center">
                        <p class="text-sm font-bold uppercase tracking-wider text-cyan-700">Parcours patient</p>
                        <h2 class="mt-2 text-3xl sm:text-4xl font-extrabold text-slate-900">Six étapes, sans papier perdu.</h2>
                        <p class="mt-4 text-slate-500 text-lg">Le patient suit lui-même chaque étape depuis son téléphone.</p>
                    </div>
                    <ol class="mt-14 grid md:grid-cols-2 lg:grid-cols-3 gap-5">
                        @foreach ($parcours as $i => [$titre, $texte])
                            <li class="relative rounded-2xl bg-white border border-slate-200/80 p-6 pl-20">
                                <span class="gh-grad absolute left-6 top-6 w-10 h-10 rounded-full flex items-center justify-center text-white font-extrabold">{{ $i + 1 }}</span>
                                <h3 class="font-bold text-slate-900">{{ $titre }}</h3>
                                <p class="mt-1.5 text-sm text-slate-500 leading-relaxed">{{ $texte }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            {{-- =========================== APERÇU =========================== --}}
            <section id="apercu" class="scroll-mt-24 py-20 lg:py-24" x-data="{ onglet: 'secretariat' }">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div class="max-w-2xl mx-auto text-center">
                        <p class="text-sm font-bold uppercase tracking-wider text-cyan-700">Aperçu</p>
                        <h2 class="mt-2 text-3xl sm:text-4xl font-extrabold text-slate-900">Les vrais écrans de GestHos.</h2>
                        <p class="mt-4 text-slate-500 text-lg">Captures de l'application avec des données de démonstration.</p>
                    </div>

                    <div class="mt-10 -mx-4 px-4 overflow-x-auto">
                        <div class="flex sm:justify-center gap-2 min-w-max" role="tablist">
                            @foreach ($apercus as [$cle, $titre])
                                <button type="button" role="tab" @click="onglet = '{{ $cle }}'" :aria-selected="onglet === '{{ $cle }}'"
                                        :class="onglet === '{{ $cle }}' ? 'gh-grad text-white shadow-md' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                                        class="px-4 py-2 rounded-full text-sm font-semibold transition whitespace-nowrap">{{ $titre }}</button>
                            @endforeach
                        </div>
                    </div>

                    <div class="mt-8 max-w-5xl mx-auto">
                        @foreach ($apercus as $n => [$cle, $titre, $legende])
                            <figure x-show="onglet === '{{ $cle }}'" @if ($n > 0) x-cloak @endif>
                                <div class="rounded-2xl border border-slate-200 bg-white shadow-xl shadow-slate-200 overflow-hidden">
                                    <img src="{{ asset('images/accueil/'.$cle.'.webp') }}" alt="Espace {{ $titre }} de GestHos" class="w-full h-auto block" loading="lazy">
                                </div>
                                <figcaption class="mt-4 text-center text-sm text-slate-500"><span class="font-semibold text-slate-800">{{ $titre }} —</span> {{ $legende }}</figcaption>
                            </figure>
                        @endforeach
                    </div>
                </div>
            </section>

            {{-- =========================== GARANTIES =========================== --}}
            <section class="gh-nuit py-20 lg:py-24 text-white">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div class="max-w-2xl">
                        <p class="text-sm font-bold uppercase tracking-wider text-cyan-300">Fiabilité</p>
                        <h2 class="mt-2 text-3xl sm:text-4xl font-extrabold">Conçu pour la réalité d'un hôpital.</h2>
                    </div>
                    <div class="mt-12 grid sm:grid-cols-2 lg:grid-cols-3 gap-x-10 gap-y-9">
                        @foreach ($garanties as [$titre, $texte])
                            <div class="border-l-2 border-cyan-400/60 pl-5">
                                <h3 class="font-bold text-lg">{{ $titre }}</h3>
                                <p class="mt-2 text-sm text-slate-300 leading-relaxed">{{ $texte }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            {{-- =========================== ACCÈS =========================== --}}
            <section id="acces" class="scroll-mt-24 py-20 bg-slate-50 border-b border-slate-100">
                <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 grid md:grid-cols-2 gap-6">
                    <div class="rounded-2xl bg-white border border-slate-200/80 p-7 flex flex-col">
                        <h3 class="text-xl font-bold text-slate-900">Vous êtes patient</h3>
                        <p class="mt-2 text-sm text-slate-500 flex-1 leading-relaxed">Créez votre compte, déclarez vos symptômes au clavier ou à la voix et présentez votre code d'accès au secrétariat.</p>
                        <div class="mt-6 grid sm:grid-cols-2 gap-3">
                            <a href="{{ route('login') }}" class="text-center px-4 py-3 rounded-xl font-semibold text-white bg-blue-700 hover:bg-blue-800 transition">Se connecter</a>
                            <a href="{{ route('register') }}" class="text-center px-4 py-3 rounded-xl font-semibold text-slate-700 border border-slate-200 hover:bg-slate-50 transition">Créer un compte</a>
                        </div>
                    </div>
                    <div class="rounded-2xl bg-white border border-slate-200/80 p-7 flex flex-col">
                        <h3 class="text-xl font-bold text-slate-900">Vous travaillez à l'hôpital</h3>
                        <p class="mt-2 text-sm text-slate-500 flex-1 leading-relaxed">Médecins, secrétariat, pharmacie, laboratoire, caisse, comptabilité : connectez-vous avec votre e-mail et votre code unique d'accès, créés par le Directeur.</p>
                        <div class="mt-6">
                            <a href="{{ route('hopital.login') }}" class="block text-center px-4 py-3 rounded-xl font-semibold text-white bg-cyan-700 hover:bg-cyan-800 transition">Espace professionnel</a>
                        </div>
                    </div>
                </div>
            </section>

            {{-- =========================== CONTACT =========================== --}}
            <section id="contact" class="scroll-mt-24 py-20 lg:py-24">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid lg:grid-cols-2 gap-12 lg:gap-16">
                    <div>
                        <p class="text-sm font-bold uppercase tracking-wider text-cyan-700">Contact</p>
                        <h2 class="mt-2 text-3xl sm:text-4xl font-extrabold text-slate-900">Équipez votre établissement avec GestHos.</h2>
                        <p class="mt-4 text-lg text-slate-500 leading-relaxed">
                            Clinique, centre de santé ou hôpital : demandez une démonstration. Nous vous présentons GestHos
                            sur vos propres cas et répondons à toutes vos questions. Guide d'utilisation et vidéos de présentation disponibles.
                        </p>

                        <div class="mt-8 space-y-3">
                            <div class="flex items-start gap-4 rounded-2xl border border-slate-200/80 p-5">
                                <span class="gh-grad w-11 h-11 shrink-0 rounded-xl flex items-center justify-center text-white">
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z"/></svg>
                                </span>
                                <div>
                                    <p class="text-sm font-semibold text-slate-500">Téléphone</p>
                                    @foreach ($telephones as $numero)
                                        <a href="{{ $tel($numero) }}" class="block text-lg font-bold text-slate-900 hover:text-blue-700 transition">{{ $numero }}</a>
                                    @endforeach
                                </div>
                            </div>
                            <a href="{{ $lienWhatsapp }}" target="_blank" rel="noopener" class="flex items-start gap-4 rounded-2xl border border-slate-200/80 p-5 hover:border-emerald-300 hover:bg-emerald-50/40 transition">
                                <span class="w-11 h-11 shrink-0 rounded-xl flex items-center justify-center text-white bg-emerald-600">
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 01-2.555-.337A5.972 5.972 0 015.41 20.97a5.969 5.969 0 01-.474-.065 4.48 4.48 0 00.978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z"/></svg>
                                </span>
                                <div>
                                    <p class="text-sm font-semibold text-slate-500">WhatsApp</p>
                                    <p class="text-lg font-bold text-slate-900">{{ $telephones[0] ?? '' }}</p>
                                </div>
                            </a>
                            <a href="{{ $lienEmail }}" class="flex items-start gap-4 rounded-2xl border border-slate-200/80 p-5 hover:border-blue-300 hover:bg-blue-50/40 transition">
                                <span class="gh-grad w-11 h-11 shrink-0 rounded-xl flex items-center justify-center text-white">
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/></svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-500">E-mail</p>
                                    <p class="text-lg font-bold text-slate-900 break-all">{{ $email }}</p>
                                </div>
                            </a>
                        </div>
                    </div>

                    <form x-data="contactGesthos(@js(['whatsapp' => $whatsapp, 'email' => $email]))" @submit.prevent="whatsapp()"
                          class="rounded-3xl bg-slate-50 border border-slate-200/80 p-6 sm:p-8 self-start">
                        <h3 class="text-xl font-bold text-slate-900">Demande de démonstration</h3>
                        <p class="mt-1 text-sm text-slate-500">Votre message s'ouvre dans WhatsApp ou dans votre messagerie, prêt à envoyer.</p>
                        <div class="mt-6 grid sm:grid-cols-2 gap-4">
                            <label class="block">
                                <span class="text-sm font-semibold text-slate-700">Nom</span>
                                <input type="text" x-model="nom" autocomplete="name" class="mt-1 w-full rounded-xl border-slate-300 focus:border-blue-600 focus:ring-blue-600">
                            </label>
                            <label class="block">
                                <span class="text-sm font-semibold text-slate-700">Téléphone</span>
                                <input type="tel" x-model="telephone" autocomplete="tel" class="mt-1 w-full rounded-xl border-slate-300 focus:border-blue-600 focus:ring-blue-600">
                            </label>
                            <label class="block sm:col-span-2">
                                <span class="text-sm font-semibold text-slate-700">Établissement</span>
                                <input type="text" x-model="etablissement" autocomplete="organization" placeholder="Clinique, centre de santé, hôpital…" class="mt-1 w-full rounded-xl border-slate-300 focus:border-blue-600 focus:ring-blue-600">
                            </label>
                            <label class="block sm:col-span-2">
                                <span class="text-sm font-semibold text-slate-700">Message</span>
                                <textarea x-model="message" rows="4" placeholder="Nombre de lits, services, questions…" class="mt-1 w-full rounded-xl border-slate-300 focus:border-blue-600 focus:ring-blue-600"></textarea>
                            </label>
                        </div>
                        <div class="mt-6 grid sm:grid-cols-2 gap-3">
                            <button type="submit" class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition">Envoyer sur WhatsApp</button>
                            <button type="button" @click="email()" class="gh-grad inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl font-semibold text-white hover:opacity-90 transition">Envoyer par e-mail</button>
                        </div>
                    </form>
                </div>
            </section>
        </main>

        {{-- =========================== PIED DE PAGE =========================== --}}
        <footer class="bg-slate-900 text-slate-400">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 grid sm:grid-cols-2 lg:grid-cols-4 gap-10">
                <div class="lg:col-span-1">
                    <span class="inline-flex rounded-xl bg-white px-3 py-2"><x-application-logo mention class="h-10" /></span>
                    <p class="mt-4 text-sm leading-relaxed">Logiciel de gestion hospitalière : dossier patient unique, de l'accueil à la sortie.</p>
                </div>
                <div>
                    <p class="text-sm font-bold text-white">GestHos</p>
                    <ul class="mt-4 space-y-2 text-sm">
                        <li><a href="#fonctionnalites" class="hover:text-white transition">Fonctionnalités</a></li>
                        <li><a href="#parcours" class="hover:text-white transition">Parcours patient</a></li>
                        <li><a href="#apercu" class="hover:text-white transition">Aperçu</a></li>
                    </ul>
                </div>
                <div>
                    <p class="text-sm font-bold text-white">Accès</p>
                    <ul class="mt-4 space-y-2 text-sm">
                        <li><a href="{{ route('login') }}" class="hover:text-white transition">Espace patient</a></li>
                        <li><a href="{{ route('register') }}" class="hover:text-white transition">Créer un compte patient</a></li>
                        <li><a href="{{ route('hopital.login') }}" class="hover:text-white transition">Espace professionnel</a></li>
                    </ul>
                </div>
                <div>
                    <p class="text-sm font-bold text-white">Contact</p>
                    <ul class="mt-4 space-y-2 text-sm">
                        @foreach ($telephones as $numero)
                            <li><a href="{{ $tel($numero) }}" class="hover:text-white transition">{{ $numero }}</a></li>
                        @endforeach
                        <li><a href="{{ $lienWhatsapp }}" target="_blank" rel="noopener" class="hover:text-white transition">WhatsApp</a></li>
                        <li><a href="{{ $lienEmail }}" class="hover:text-white transition break-all">{{ $email }}</a></li>
                    </ul>
                </div>
            </div>
            <div class="border-t border-slate-800">
                <p class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 text-xs text-slate-500">© {{ date('Y') }} GestHos. Tous droits réservés.</p>
            </div>
        </footer>
    </body>
</html>
