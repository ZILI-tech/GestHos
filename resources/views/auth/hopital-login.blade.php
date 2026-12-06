<x-guest-layout title="Connexion intranet" variant="hopital">
    <div class="mb-6">
        <p class="text-xs font-bold uppercase tracking-widest text-accent-600">Intranet hôpital</p>
        <h1 class="mt-1 text-2xl font-extrabold text-slate-900">Espace professionnel</h1>
        <p class="mt-1 text-sm text-slate-500">Réservé au personnel : médecins, secrétariat, pharmacie, laboratoire, caisse, comptabilité et direction.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('hopital.login.store') }}" class="space-y-5">
        @csrf
        <div>
            <x-input-label for="email" value="Adresse e-mail professionnelle" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="code_unique_acces" value="Code unique d'accès (badge / matricule)" />
            <x-text-input id="code_unique_acces" class="mt-1 block w-full uppercase tracking-widest font-mono" type="text" name="code_unique_acces" placeholder="MED-XXXXXX" required autocomplete="off" />
            <x-input-error :messages="$errors->get('code_unique_acces')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="password" value="Mot de passe" />
            <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <label for="remember_me" class="inline-flex items-center gap-2 text-sm text-slate-600">
            <input id="remember_me" type="checkbox" class="rounded border-slate-300 text-accent-600 shadow-sm focus:ring-accent-500" name="remember">
            Se souvenir de moi sur ce poste
        </label>
        <button type="submit" class="w-full rounded-xl bg-slate-900 px-4 py-3 text-sm font-bold text-white shadow-md hover:bg-slate-800 transition">
            Connexion intranet
        </button>
    </form>

    <div class="mt-6 rounded-xl bg-slate-50 p-4 text-xs text-slate-500">
        Les comptes professionnels sont créés exclusivement par le Directeur (Super Admin). En cas de perte de votre code d'accès, adressez-vous à la direction.
    </div>
    <p class="mt-4 text-center text-xs text-slate-400">Vous êtes patient ? <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:underline">Portail patient</a></p>
</x-guest-layout>
