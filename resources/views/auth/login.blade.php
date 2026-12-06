<x-guest-layout title="Connexion patient" variant="patient">
    <div class="mb-6">
        <p class="text-xs font-bold uppercase tracking-widest text-brand-600">Espace patient</p>
        <h1 class="mt-1 text-2xl font-extrabold text-slate-900">Connexion</h1>
        <p class="mt-1 text-sm text-slate-500">Accédez à votre dossier, votre code d'accès et vos rendez-vous.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf
        <div>
            <x-input-label for="email" value="Adresse e-mail" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <div>
            <div class="flex items-center justify-between">
                <x-input-label for="password" value="Mot de passe" />
                @if (Route::has('password.request'))
                    <a class="text-xs font-semibold text-brand-600 hover:underline" href="{{ route('password.request') }}">Mot de passe oublié ?</a>
                @endif
            </div>
            <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <label for="remember_me" class="inline-flex items-center gap-2 text-sm text-slate-600">
            <input id="remember_me" type="checkbox" class="rounded border-slate-300 text-brand-600 shadow-sm focus:ring-brand-500" name="remember">
            Se souvenir de moi
        </label>
        <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-brand-600 to-accent-600 px-4 py-3 text-sm font-bold text-white shadow-md hover:opacity-95 transition">
            Se connecter
        </button>
    </form>

    <div class="mt-6 space-y-3 text-center text-sm">
        <p class="text-slate-500">Pas encore de compte ? <a href="{{ route('register') }}" class="font-semibold text-brand-600 hover:underline">Créer mon compte patient</a></p>
        <p class="text-xs text-slate-400">Personnel hospitalier : <a href="{{ route('hopital.login') }}" class="font-semibold text-slate-600 hover:underline">accéder à l'intranet</a></p>
    </div>
</x-guest-layout>
