<x-app-layout title="Mon pass de consultation" header="Mon pass de consultation">
    <div class="mx-auto max-w-lg">
        <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card print:shadow-none">
            <div class="bg-gradient-to-r from-brand-600 to-accent-600 px-6 py-5 text-white">
                <span class="mb-3 inline-flex rounded-xl bg-white px-3 py-1.5"><img src="{{ asset('images/gesthos-logo.png') }}" alt="GestHos" class="h-8 w-auto"></span>
                <p class="text-xs font-bold uppercase tracking-widest text-white/70">{{ config('gesthos.etablissement') }}</p>
                <h2 class="mt-1 text-xl font-extrabold">Pass de consultation</h2>
                <p class="text-sm text-white/80">{{ $dossier->patient->name }}</p>
            </div>
            <div class="px-6 py-8 text-center">
                <canvas x-data="qr('{{ $dossier->code_acces }}')" class="mx-auto rounded-2xl border border-slate-100 p-2"></canvas>
                <p class="mt-6 text-xs font-bold uppercase tracking-widest text-slate-500">Code d'accès unique</p>
                <p class="mt-1 font-mono text-4xl font-extrabold tracking-[0.2em] text-slate-900">{{ $dossier->code_acces }}</p>
                <div class="mt-6 inline-flex items-center gap-3 rounded-2xl bg-slate-50 px-5 py-3">
                    <span class="text-xs font-bold uppercase tracking-wide text-slate-500">Code PIN</span>
                    <span class="font-mono text-2xl font-extrabold tracking-widest text-slate-900">{{ $dossier->pin }}</span>
                </div>
                <p class="mt-6 text-sm text-slate-600">Présentez ce pass (écran ou impression) au secrétariat à votre arrivée. Le personnel scanne le QR code ou saisit le code : votre dossier et vos symptômes s'ouvrent instantanément.</p>
                <p class="mt-2 text-xs text-slate-400">Émis le {{ $dossier->created_at->format('d/m/Y à H:i') }} · Statut : {{ $dossier->statut->label() }}</p>
            </div>
        </div>
        <div class="mt-6 flex items-center justify-center gap-3 print:hidden">
            <button onclick="window.print()" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-slate-800">Imprimer / Enregistrer en PDF</button>
            <a href="{{ route('patient.dashboard') }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Retour à mon espace</a>
        </div>
    </div>
</x-app-layout>
