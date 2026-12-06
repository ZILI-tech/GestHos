<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'GestHos') }} — Système d'Information Hospitalier Intelligent</title>
        <meta name="description" content="GestHos SIH-IA Enterprise : pré-enregistrement patient, triage assisté par IA, dossier médical, pharmacie, laboratoire, imagerie et facturation, dans une seule plateforme hospitalière.">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800|figtree:400,500,600&display=swap" rel="stylesheet" />

        @include('partials.icones')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>body{font-family:'Inter',ui-sans-serif,system-ui,sans-serif;} [x-cloak]{display:none !important;}</style>
    </head>
    <body class="antialiased bg-white text-slate-800" x-data="{ mobileOpen: false }">

        {{-- =========================== HEADER =========================== --}}
        <header class="sticky top-0 z-50 bg-white/90 backdrop-blur border-b border-slate-100">
            <div class="max-w-7xl mx-auto px-6 lg:px-8">
                <div class="flex items-center justify-between h-20">
                    <a href="{{ url('/') }}">
                        <x-application-logo mention class="h-12" />
                    </a>

                    <nav class="hidden lg:flex items-center gap-8 text-sm font-semibold text-slate-600">
                        <a href="#parcours" class="hover:text-slate-900 transition">Parcours patient</a>
                        <a href="#fonctionnalites" class="hover:text-slate-900 transition">Fonctionnalités</a>
                        <a href="#espaces" class="hover:text-slate-900 transition">Espaces d'accès</a>
                    </nav>

                    <div class="hidden lg:flex items-center gap-3">
                        @auth
                            @php $espaceRoute = route(auth()->user()->dashboardRoute()); @endphp
                            <a href="{{ $espaceRoute }}" class="inline-flex items-center px-5 py-2.5 rounded-lg text-sm font-semibold text-white shadow-sm hover:opacity-90 transition" style="background: linear-gradient(135deg, #1d4ed8 0%, #0891b2 100%);">
                                Accéder à mon espace
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="text-sm font-semibold text-slate-500 hover:text-slate-800 transition px-2">Déconnexion</button>
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="text-sm font-semibold text-slate-600 hover:text-slate-900 transition">Espace Patient</a>
                            <a href="{{ route('hopital.login') }}" class="inline-flex items-center px-5 py-2.5 rounded-lg text-sm font-semibold text-white shadow-sm hover:opacity-90 transition" style="background: linear-gradient(135deg, #1d4ed8 0%, #0891b2 100%);">
                                Espace Professionnel
                            </a>
                        @endauth
                    </div>

                    <button class="lg:hidden text-slate-700" @click="mobileOpen = !mobileOpen">
                        <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                </div>

                <div x-show="mobileOpen" x-cloak class="lg:hidden pb-6 flex flex-col gap-3">
                    <a href="#parcours" class="text-sm font-semibold text-slate-600 py-2">Parcours patient</a>
                    <a href="#fonctionnalites" class="text-sm font-semibold text-slate-600 py-2">Fonctionnalités</a>
                    @auth
                        <a href="{{ $espaceRoute }}" class="text-center px-5 py-2.5 rounded-lg text-sm font-semibold text-white" style="background:#1d4ed8;">Accéder à mon espace</a>
                    @else
                        <a href="{{ route('login') }}" class="text-center px-5 py-2.5 rounded-lg text-sm font-semibold text-slate-700 border border-slate-200">Espace Patient</a>
                        <a href="{{ route('hopital.login') }}" class="text-center px-5 py-2.5 rounded-lg text-sm font-semibold text-white" style="background:#1d4ed8;">Espace Professionnel</a>
                    @endauth
                </div>
            </div>
        </header>

        {{-- =========================== HERO =========================== --}}
        <section class="relative overflow-hidden" style="background: radial-gradient(ellipse at top right, #eff6ff 0%, #ffffff 55%);">
            <div class="max-w-7xl mx-auto px-6 lg:px-8 pt-16 pb-20 lg:pt-24 lg:pb-28">
                <div class="grid lg:grid-cols-2 gap-16 items-center">
                    <div>
                        <!-- <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider text-blue-700 bg-blue-50 border border-blue-100">
                            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path d="M11 3a1 1 0 10-2 0v1.07A7.002 7.002 0 003.07 11H2a1 1 0 100 2h1.07A7.002 7.002 0 0011 19.93V21a1 1 0 102 0v-1.07A7.002 7.002 0 0019.93 13H21a1 1 0 100-2h-1.07A7.002 7.002 0 0013 4.07V3zm-6 8a5 5 0 1110 0 5 5 0 01-10 0z"/></svg>
                            SIH-IA Enterprise
                        </span> -->
                        <h1 class="mt-6 text-4xl sm:text-5xl font-extrabold tracking-tight text-slate-900 leading-[1.1]">
                            La gestion hospitalière,<br class="hidden sm:block">
                            <span style="background: linear-gradient(135deg, #1d4ed8 0%, #0891b2 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">guidée par l'intelligence artificielle.</span>
                        </h1>
                        <p class="mt-6 text-lg text-slate-600 leading-relaxed max-w-xl">
                            Du pré-enregistrement en ligne à la sortie du patient : déclaration des symptômes, code d'accès unique,
                            triage intelligent, dossier médical, pharmacie, laboratoire, imagerie et facturation — sur une seule plateforme.
                        </p>
                        <div class="mt-9 flex flex-col sm:flex-row gap-4">
                            <a href="{{ route('login') }}" class="inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl text-white font-semibold shadow-lg shadow-blue-900/10 hover:opacity-90 transition" style="background: linear-gradient(135deg, #1d4ed8 0%, #0891b2 100%);">
                                Je suis un patient
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                            </a>
                            <a href="{{ route('hopital.login') }}" class="inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl font-semibold border-2 border-slate-200 text-slate-700 hover:border-slate-300 hover:bg-slate-50 transition">
                                Personnel de l'hôpital
                            </a>
                        </div>
                        <p class="mt-5 text-sm text-slate-400">Pas encore de dossier ? <a href="{{ route('register') }}" class="font-semibold text-blue-700 hover:underline">Créez votre compte patient</a> en quelques secondes.</p>
                    </div>

                    <div class="relative">
                        <div class="rounded-3xl border border-slate-100 bg-white shadow-2xl shadow-slate-200 p-6 lg:p-8">
                            <div class="flex items-center justify-between mb-6">
                                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Aperçu du parcours</span>
                                <span class="flex items-center gap-1.5 text-xs font-semibold text-emerald-600"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>En direct</span>
                            </div>
                            <div class="space-y-4">
                                <div class="flex items-start gap-4 p-4 rounded-xl bg-blue-50/60 border border-blue-100">
                                    <div class="w-9 h-9 rounded-lg flex items-center justify-center text-white font-bold text-sm shrink-0" style="background:#1d4ed8;">1</div>
                                    <div>
                                        <p class="text-sm font-bold text-slate-800">Symptômes déclarés en ligne</p>
                                        <p class="text-xs text-slate-500 mt-0.5">Saisie guidée ou dictée vocale, avant le déplacement.</p>
                                    </div>
                                </div>
                                <div class="flex items-start gap-4 p-4 rounded-xl bg-cyan-50/60 border border-cyan-100">
                                    <div class="w-9 h-9 rounded-lg flex items-center justify-center text-white font-bold text-sm shrink-0" style="background:#0891b2;">2</div>
                                    <div>
                                        <p class="text-sm font-bold text-slate-800">Code unique généré — <span class="font-mono">PAT-4X7K2</span></p>
                                        <p class="text-xs text-slate-500 mt-0.5">Envoyé par e-mail/SMS, à présenter au secrétariat.</p>
                                    </div>
                                </div>
                                <div class="flex items-start gap-4 p-4 rounded-xl bg-amber-50/60 border border-amber-100">
                                    <div class="w-9 h-9 rounded-lg flex items-center justify-center text-white font-bold text-sm shrink-0" style="background:#d97706;">3</div>
                                    <div>
                                        <p class="text-sm font-bold text-slate-800">Triage IA → Bloc Urgences A</p>
                                        <p class="text-xs text-slate-500 mt-0.5">L'IA suggère le bloc optimal selon la gravité et les disponibilités.</p>
                                    </div>
                                </div>
                                <div class="flex items-start gap-4 p-4 rounded-xl bg-emerald-50/60 border border-emerald-100">
                                    <div class="w-9 h-9 rounded-lg flex items-center justify-center text-white font-bold text-sm shrink-0" style="background:#059669;">4</div>
                                    <div>
                                        <p class="text-sm font-bold text-slate-800">Prise en charge médicale</p>
                                        <p class="text-xs text-slate-500 mt-0.5">Un médecin du bloc ouvre le dossier et débute les soins.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- =========================== PARCOURS =========================== --}}
        <section id="parcours" class="py-20 bg-slate-50 border-y border-slate-100">
            <div class="max-w-7xl mx-auto px-6 lg:px-8">
                <div class="max-w-2xl mx-auto text-center mb-16">
                    <h2 class="text-3xl font-extrabold text-slate-900">Le parcours patient, de bout en bout</h2>
                    <p class="mt-3 text-slate-500">Un circuit continu entre le patient, le secrétariat, les blocs médicaux, la pharmacie et le laboratoire.</p>
                </div>
                <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-6">
                    @foreach([
                        ['1', 'Pré-enregistrement', "Le patient se connecte, décrit (ou dicte) ses symptômes et reçoit un code d'accès unique (QR Code + PIN)."],
                        ['2', 'Accueil & Triage IA', "Le secrétariat saisit le code, ouvre le dossier et l'IA recommande le bloc le plus adapté selon la gravité et les disponibilités."],
                        ['3', 'Prise en charge', "Le bloc reçoit une notification, un médecin traite le patient, dicte ses observations et met à jour son statut médical."],
                        ['4', 'Sortie & suivi', "Dossier, ordonnance et compte-rendu remis au secrétariat. Prescriptions transmises à la pharmacie ou au laboratoire si besoin."],
                    ] as [$num, $title, $desc])
                        <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm hover:shadow-md transition">
                            <span class="inline-flex items-center justify-center w-10 h-10 rounded-full text-sm font-extrabold text-white mb-4" style="background: linear-gradient(135deg, #1d4ed8 0%, #0891b2 100%);">{{ $num }}</span>
                            <h3 class="font-bold text-slate-900">{{ $title }}</h3>
                            <p class="mt-2 text-sm text-slate-500 leading-relaxed">{{ $desc }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- =========================== FONCTIONNALITES =========================== --}}
        <section id="fonctionnalites" class="py-20">
            <div class="max-w-7xl mx-auto px-6 lg:px-8">
                <div class="max-w-2xl mx-auto text-center mb-16">
                    <h2 class="text-3xl font-extrabold text-slate-900">Un plateau technique complet</h2>
                    <p class="mt-3 text-slate-500">Chaque métier de l'hôpital dispose de son espace, relié au même dossier patient.</p>
                </div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    @foreach([
                        ['M12 4.5l7.5 4.33v6.34L12 19.5l-7.5-4.33V8.83L12 4.5z', 'Portail Patient', "Pré-enregistrement, dictée vocale des symptômes, code unique, rappels SMS/WhatsApp et téléconsultation."],
                        ['M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'Secrétariat & Cartographie', "Admission par code ou en direct, vue synoptique des blocs en temps réel et orientation assistée par IA."],
                        ['M12 2a5 5 0 00-5 5v2a5 5 0 0010 0V7a5 5 0 00-5-5zM6 21v-2a6 6 0 0112 0v2', 'Espace Médecin', "File d'attente priorisée, aide au diagnostic IA, contrôle des interactions médicamenteuses, dictée vocale globale."],
                        ['M4 7h16M4 12h16M4 17h10', 'Hospitalisation & Lits', "Vue en grille des chambres et lits, transferts inter-services, carnet de soins infirmiers et constantes vitales."],
                        ['M9 3v2m6-2v2M5 8h14M5 8a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2M5 8V6a2 2 0 012-2h10a2 2 0 012 2v2', 'Pharmacie, Labo & Imagerie', "Déstockage automatique, alertes de péremption, circuit d'examens et intégration DICOM."],
                        ['M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V6m0 10v2', 'Caisse & Tiers-Payant', "Facturation consolidée, calcul automatique de la prise en charge assurance et multi-paiements."],
                    ] as [$icon, $title, $desc])
                        <div class="group rounded-2xl p-7 border border-slate-100 hover:border-transparent hover:shadow-xl transition bg-white">
                            <div class="w-12 h-12 rounded-xl flex items-center justify-center mb-5 text-white" style="background: linear-gradient(135deg, #1d4ed8 0%, #0891b2 100%);">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                            </div>
                            <h3 class="font-bold text-slate-900">{{ $title }}</h3>
                            <p class="mt-2 text-sm text-slate-500 leading-relaxed">{{ $desc }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- =========================== ESPACES D'ACCES =========================== --}}
        <section id="espaces" class="py-20 bg-slate-50 border-y border-slate-100">
            <div class="max-w-7xl mx-auto px-6 lg:px-8">
                <div class="max-w-2xl mx-auto text-center mb-16">
                    <h2 class="text-3xl font-extrabold text-slate-900">Deux portails, un seul système</h2>
                    <p class="mt-3 text-slate-500">Choisissez votre espace pour continuer.</p>
                </div>
                <div class="grid md:grid-cols-2 gap-8 max-w-4xl mx-auto">
                    {{-- Espace Patient --}}
                    <div class="rounded-3xl bg-white border border-slate-100 shadow-sm p-8 flex flex-col">
                        <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white mb-6" style="background:#1d4ed8;">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/></svg>
                        </div>
                        <h3 class="text-xl font-bold text-slate-900">Espace Patient</h3>
                        <p class="mt-2 text-sm text-slate-500 flex-1 leading-relaxed">
                            Créez un compte, déclarez vos symptômes (au clavier ou à la voix) et obtenez votre code d'accès unique
                            à présenter au secrétariat lors de votre arrivée.
                        </p>
                        <div class="mt-6 flex flex-col gap-3">
                            <a href="{{ route('login') }}" class="text-center px-5 py-3 rounded-xl font-semibold text-white shadow-sm hover:opacity-90 transition" style="background:#1d4ed8;">Se connecter</a>
                            <a href="{{ route('register') }}" class="text-center px-5 py-3 rounded-xl font-semibold text-slate-700 border border-slate-200 hover:bg-slate-50 transition">Créer un compte</a>
                        </div>
                    </div>

                    {{-- Espace Professionnel --}}
                    <div class="rounded-3xl bg-white border border-slate-100 shadow-sm p-8 flex flex-col">
                        <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white mb-6" style="background:#0891b2;">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21"/></svg>
                        </div>
                        <h3 class="text-xl font-bold text-slate-900">Espace Professionnel</h3>
                        <p class="mt-2 text-sm text-slate-500 flex-1 leading-relaxed">
                            Réservé au personnel de l'hôpital : médecins, secrétariat, caissiers, pharmaciens, laborantins et comptables.
                            Les accès sont exclusivement créés par le directeur (super admin).
                        </p>
                        <div class="mt-6 flex flex-col gap-3">
                            <a href="{{ route('hopital.login') }}" class="text-center px-5 py-3 rounded-xl font-semibold text-white shadow-sm hover:opacity-90 transition" style="background:#0891b2;">Connexion Intranet</a>
                            <span class="text-center px-5 py-3 rounded-xl font-semibold text-slate-400 border border-dashed border-slate-200">Accès sur invitation uniquement</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- =========================== FOOTER =========================== --}}
        <footer class="py-10 bg-white">
            <div class="max-w-7xl mx-auto px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4">
                <x-application-logo mention class="h-12" />
                <p class="text-xs text-slate-400 text-center sm:text-right">
                    © {{ date('Y') }} GestHos — Système d'Information Hospitalier Intelligent. Tous droits réservés.
                </p>
            </div>
        </footer>

    </body>
</html>