@props(['title' => null, 'variant' => 'patient'])
<!DOCTYPE html>
<html lang="fr" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' — ' : '' }}{{ config('app.name', 'GestHos') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />
    @include('partials.icones')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full font-sans antialiased text-slate-800">
<div class="min-h-full lg:grid lg:grid-cols-2">
    {{-- Panneau de marque --}}
    <div class="relative hidden lg:flex flex-col justify-between overflow-hidden p-12 text-white {{ $variant === 'hopital' ? 'bg-slate-900' : 'bg-gradient-to-br from-brand-700 via-brand-600 to-accent-600' }}">
        <div class="absolute -right-24 -top-24 h-96 w-96 rounded-full bg-white/10 blur-3xl"></div>
        <div class="absolute -left-16 bottom-0 h-72 w-72 rounded-full bg-accent-500/20 blur-3xl"></div>
        <a href="{{ route('home') }}" class="relative inline-flex self-start rounded-2xl bg-white px-5 py-3 shadow-lg">
            <x-application-logo mention class="h-14" />
        </a>
        <div class="relative max-w-md">
            @if($variant === 'hopital')
                <p class="text-xs font-bold uppercase tracking-widest text-accent-500">Intranet hôpital</p>
                <h2 class="mt-3 text-3xl font-extrabold leading-tight">Un dossier patient unique, partagé en continu par tous les services.</h2>
                <p class="mt-4 text-slate-300">Secrétariat, blocs médicaux, pharmacie, laboratoire, caisse et direction travaillent sur la même information, horodatée et tracée.</p>
            @else
                <p class="text-xs font-bold uppercase tracking-widest text-white/70">Portail patient</p>
                <h2 class="mt-3 text-3xl font-extrabold leading-tight">Déclarez vos symptômes avant de venir, gagnez du temps à l'accueil.</h2>
                <p class="mt-4 text-white/80">Vous recevez un code d'accès unique (QR code + PIN). Au secrétariat, il suffit de le présenter : votre dossier s'ouvre instantanément.</p>
            @endif
        </div>
        <p class="relative text-xs text-white/60">© {{ date('Y') }} GestHos — Système d'Information Hospitalier Intelligent</p>
    </div>

    {{-- Formulaire --}}
    <div class="flex min-h-full flex-col justify-center bg-slate-50 px-6 py-12 lg:px-16">
        <div class="mx-auto w-full max-w-md">
            <a href="{{ route('home') }}" class="mb-8 flex lg:hidden">
                <x-application-logo mention class="h-11" />
            </a>
            <div class="rounded-2xl border border-slate-200 bg-white p-8 shadow-card">
                {{ $slot }}
            </div>
        </div>
    </div>
</div>
</body>
</html>
