<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ticket d'accès {{ $dossier->code_acces }}</title>
    @include('partials.icones')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>@media print { .noprint { display: none !important; } body { background: #fff !important; } }</style>
</head>
<body class="bg-slate-100 font-sans text-slate-900 antialiased">
    <div class="noprint mx-auto flex max-w-sm justify-between gap-2 px-4 pt-6">
        <button onclick="window.print()" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Imprimer le ticket</button>
        <button onclick="window.close()" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Fermer</button>
    </div>
    <div class="mx-auto my-6 max-w-sm rounded-3xl border border-slate-200 bg-white p-6 text-center shadow-sm">
        <img src="{{ asset('images/gesthos-logo.png') }}" alt="GestHos" class="mx-auto h-10 w-auto">
        <p class="mt-3 text-xs font-bold uppercase tracking-widest text-slate-500">{{ config('gesthos.etablissement') }}</p>
        <h1 class="mt-1 text-lg font-extrabold">Ticket d'accès à votre dossier</h1>
        <p class="mt-1 text-sm text-slate-600">{{ $dossier->patient->name }}</p>
        <canvas x-data="qr('{{ $dossier->code_acces }}')" class="mx-auto mt-4 rounded-xl border border-slate-100"></canvas>
        <p class="mt-4 text-xs font-bold uppercase tracking-widest text-slate-500">Code d'accès</p>
        <p class="font-mono text-3xl font-extrabold tracking-[0.2em]">{{ $dossier->code_acces }}</p>
        <p class="mt-4 text-xs font-bold uppercase tracking-widest text-slate-500">PIN confidentiel</p>
        <p class="font-mono text-3xl font-extrabold tracking-[0.4em]">{{ $dossier->pin }}</p>
        <p class="mt-5 text-xs text-slate-500">Présentez ce code (ou le PIN) au secrétariat à chaque passage, notamment à la sortie pour récupérer votre dossier. Ne communiquez pas votre PIN.</p>
        <p class="mt-3 text-[11px] text-slate-400">Émis le {{ now()->format('d/m/Y à H:i') }}</p>
    </div>
</body>
</html>
