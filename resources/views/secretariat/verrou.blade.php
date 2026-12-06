<x-app-layout title="Dossier protégé" header="Dossier protégé — code d'accès ou PIN requis">
    <div class="mx-auto max-w-xl">
        <x-card accent="violet">
            <div class="flex flex-col items-center text-center">
                <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-violet-100 text-violet-700">
                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>
                </span>
                <h2 class="mt-4 text-xl font-extrabold text-slate-900">{{ $dossier->patient->name }}</h2>
                <p class="mt-1 font-mono text-sm text-slate-500">{{ $dossier->codeMasque() }}</p>
                <div class="mt-2 flex flex-wrap justify-center gap-2">
                    <x-badge :color="$dossier->statut->color()" dot>{{ $dossier->statut->label() }}</x-badge>
                    @if($dossier->gravite())<x-badge :color="$dossier->gravite()->color()" dot>{{ $dossier->gravite()->label() }}</x-badge>@endif
                </div>
                <p class="mt-4 max-w-sm text-sm text-slate-600">Ce dossier est protégé. Demandez au patient son <strong>code d'accès</strong> (ou scannez son QR code) ou son <strong>PIN à 4 chiffres</strong>.</p>
            </div>

            <form method="POST" action="{{ route('secretariat.dossiers.deverrouiller', $dossier) }}" class="mt-6 space-y-3">
                @csrf
                <label for="code" class="sr-only">Code d'accès ou PIN</label>
                <input id="code" name="code" autofocus autocomplete="off" required maxlength="30"
                       class="w-full rounded-2xl border-2 border-slate-200 px-5 py-4 text-center font-mono text-2xl font-extrabold uppercase tracking-[0.2em] text-slate-900 focus:border-violet-500 focus:ring-violet-500"
                       placeholder="PAT-XXXXXX ou PIN">
                @error('code')<p class="text-center text-sm text-rose-600">{{ $message }}</p>@enderror
                <button class="w-full rounded-xl bg-violet-600 px-5 py-3.5 text-sm font-bold text-white shadow hover:bg-violet-700">Ouvrir le dossier</button>
            </form>

            <p class="mt-5 text-center text-xs text-slate-400">L'accès reste ouvert {{ $duree }} minutes pour votre session. Chaque ouverture est enregistrée dans le journal d'activité ; 5 erreurs bloquent la saisie 10 minutes.</p>
        </x-card>
        <p class="mt-4 text-center text-sm"><a href="{{ route('secretariat.dashboard') }}" class="font-semibold text-slate-500 hover:text-slate-800">← Retour au tableau de bord</a></p>
    </div>
</x-app-layout>
