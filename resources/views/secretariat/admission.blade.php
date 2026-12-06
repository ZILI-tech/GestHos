<x-app-layout title="Admission" header="Admission par code d'accès">
    <div class="mx-auto max-w-2xl">
        <x-page-header title="Admission avec code" subtitle="Scannez le QR code du patient (le lecteur saisit le code) ou tapez-le. Recherche possible par nom ou téléphone." />
        <x-card accent="brand">
            <form method="POST" action="{{ route('secretariat.admission.rechercher') }}" class="space-y-4">
                @csrf
                <label for="code" class="block text-sm font-bold text-slate-800">Code d'accès patient</label>
                <input id="code" name="code" value="{{ old('code') }}" autofocus autocomplete="off" required
                       class="w-full rounded-2xl border-2 border-slate-200 px-5 py-4 text-center font-mono text-3xl font-extrabold uppercase tracking-[0.25em] text-slate-900 focus:border-brand-500 focus:ring-brand-500"
                       placeholder="PAT-XXXXXX">
                @error('code')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                <button class="w-full rounded-xl bg-gradient-to-r from-brand-600 to-accent-600 px-5 py-3.5 text-sm font-bold text-white shadow hover:opacity-95">Ouvrir le dossier</button>
            </form>
            <div class="mt-6 border-t border-slate-100 pt-5 text-center text-sm text-slate-500">
                Patient sans code ? <a href="{{ route('secretariat.admission.directe') }}" class="font-semibold text-brand-600 hover:underline">Admission directe / urgence</a>
            </div>
        </x-card>
    </div>
</x-app-layout>
