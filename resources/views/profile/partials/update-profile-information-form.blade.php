<section>
    <p class="text-sm text-slate-500">Nom affiché et adresse e-mail de connexion.@if(auth()->user()->isStaff()) Votre rôle, votre bloc et votre code unique d'accès sont gérés par la direction.@endif</p>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">@csrf</form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-5 space-y-5">
        @csrf @method('patch')
        <div>
            <x-input-label for="name" value="Nom complet" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>
        <div>
            <x-input-label for="email" value="Adresse e-mail" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />
        </div>
        @if($user->isStaff())
            <div class="grid gap-3 sm:grid-cols-3 rounded-xl bg-slate-50 p-4 text-sm">
                <div><p class="text-xs font-bold uppercase text-slate-500">Rôle</p><p class="font-semibold">{{ $user->roleLabel() }}</p></div>
                <div><p class="text-xs font-bold uppercase text-slate-500">Bloc</p><p class="font-semibold">{{ $user->bloc?->nom ?? '—' }}</p></div>
                <div><p class="text-xs font-bold uppercase text-slate-500">Code unique d'accès</p><p class="font-mono font-semibold">{{ $user->code_unique_acces }}</p></div>
            </div>
        @endif
        <div class="flex items-center gap-4">
            <x-primary-button>Enregistrer</x-primary-button>
            @if (session('status') === 'profile-updated')
                <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 2000)" class="text-sm text-emerald-600">Enregistré.</p>
            @endif
        </div>
    </form>
</section>
