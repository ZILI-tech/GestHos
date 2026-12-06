<x-guest-layout title="Créer mon compte" variant="patient">
    <div class="mb-6">
        <p class="text-xs font-bold uppercase tracking-widest text-brand-600">Espace patient</p>
        <h1 class="mt-1 text-2xl font-extrabold text-slate-900">Créer mon compte</h1>
        <p class="mt-1 text-sm text-slate-500">En 2 minutes : vous pourrez ensuite décrire vos symptômes et recevoir votre code d'accès.</p>
    </div>

    <form method="POST" action="{{ route('register') }}" class="space-y-4">
        @csrf
        <div>
            <x-input-label for="name" value="Nom et prénom(s)" />
            <x-text-input id="name" class="mt-1 block w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="email" value="Adresse e-mail" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="telephone" value="Téléphone" />
                <x-text-input id="telephone" class="mt-1 block w-full" type="tel" name="telephone" :value="old('telephone')" placeholder="+228 90 00 00 00" />
                <x-input-error :messages="$errors->get('telephone')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="date_naissance" value="Date de naissance" />
                <x-text-input id="date_naissance" class="mt-1 block w-full" type="date" name="date_naissance" :value="old('date_naissance')" max="{{ date('Y-m-d') }}" />
                <x-input-error :messages="$errors->get('date_naissance')" class="mt-2" />
            </div>
        </div>
        <div>
            <x-input-label value="Sexe" />
            <div class="mt-1 flex gap-4 text-sm">
                <label class="inline-flex items-center gap-2"><input type="radio" name="sexe" value="M" class="text-brand-600" @checked(old('sexe') === 'M')> Masculin</label>
                <label class="inline-flex items-center gap-2"><input type="radio" name="sexe" value="F" class="text-brand-600" @checked(old('sexe') === 'F')> Féminin</label>
            </div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="password" value="Mot de passe" />
                <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="new-password" />
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="password_confirmation" value="Confirmation" />
                <x-text-input id="password_confirmation" class="mt-1 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
            </div>
        </div>
        <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-brand-600 to-accent-600 px-4 py-3 text-sm font-bold text-white shadow-md hover:opacity-95 transition">
            Créer mon compte et décrire mes symptômes
        </button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-500">Déjà inscrit ? <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:underline">Se connecter</a></p>
</x-guest-layout>
