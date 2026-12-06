<x-app-layout title="Personnel & accès" header="Personnel & accès">
    <x-page-header title="Comptes du personnel" subtitle="Seul le Directeur crée les comptes : e-mail, code unique d'accès et mot de passe sont générés puis transmis au collaborateur.">
        <button x-data @click="$dispatch('open-modal', 'nouveau-compte')" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-700">+ Créer un compte</button>
    </x-page-header>

    @if(session('identifiants'))
        @php $id = session('identifiants'); @endphp
        <div class="mb-6 rounded-2xl border-2 border-emerald-300 bg-emerald-50 p-5">
            <p class="text-sm font-bold text-emerald-900">Identifiants à transmettre à {{ $id['nom'] }} ({{ $id['role'] }}) — affichés une seule fois</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-3 text-sm">
                <div class="rounded-xl bg-white p-3"><p class="text-xs font-bold uppercase text-slate-500">E-mail</p><p class="font-mono">{{ $id['email'] }}</p></div>
                <div class="rounded-xl bg-white p-3"><p class="text-xs font-bold uppercase text-slate-500">Code unique d'accès</p><p class="font-mono text-lg font-extrabold tracking-widest">{{ $id['code'] }}</p></div>
                <div class="rounded-xl bg-white p-3"><p class="text-xs font-bold uppercase text-slate-500">Mot de passe provisoire</p><p class="font-mono text-lg font-extrabold">{{ $id['password'] }}</p></div>
            </div>
            <p class="mt-2 text-xs text-emerald-800">Connexion via <strong>{{ route('hopital.login') }}</strong>. Le collaborateur pourra changer son mot de passe depuis « Mon compte ».</p>
        </div>
    @endif

    <div class="mb-6 flex flex-wrap gap-2">
        @foreach($roles as $r)<a href="{{ route('admin.personnel.index', ['role' => $r->value]) }}" class="rounded-full border px-3 py-1 text-xs font-semibold {{ request('role') === $r->value ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">{{ $r->label() }} <span class="opacity-60">{{ $compteurs[$r->value] ?? 0 }}</span></a>@endforeach
        <a href="{{ route('admin.personnel.index', ['role' => 'superadmin']) }}" class="rounded-full border px-3 py-1 text-xs font-semibold {{ request('role') === 'superadmin' ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">Direction <span class="opacity-60">{{ $compteurs['superadmin'] ?? 0 }}</span></a>
    </div>

    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <input type="hidden" name="role" value="{{ request('role') }}">
            <input name="search" value="{{ request('search') }}" placeholder="Nom, e-mail ou code" class="w-64 rounded-lg border-slate-300 text-sm">
            <select name="bloc_id" class="rounded-lg border-slate-300 text-sm"><option value="">Tous les blocs</option>@foreach($blocs as $b)<option value="{{ $b->id }}" @selected(request('bloc_id') == $b->id)>{{ $b->nom }}</option>@endforeach</select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Nom</th><th class="px-5 py-3">Rôle</th><th class="px-5 py-3">Bloc</th><th class="px-5 py-3">E-mail</th><th class="px-5 py-3">Code d'accès</th><th class="px-5 py-3">Dernière connexion</th><th class="px-5 py-3">État</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($personnel as $u)
                        <tr class="hover:bg-slate-50 {{ $u->actif ? '' : 'opacity-60' }}" x-data="{ edit: false }">
                            <td class="px-5 py-3 font-semibold">{{ $u->name }}</td>
                            <td class="px-5 py-3"><x-badge :color="$u->roleEnum()?->color() ?? 'slate'" size="xs">{{ $u->roleLabel() }}</x-badge></td>
                            <td class="px-5 py-3 text-slate-600">{{ $u->bloc?->nom ?? '—' }}</td>
                            <td class="px-5 py-3 text-xs text-slate-600">{{ $u->email }}</td>
                            <td class="px-5 py-3 font-mono text-xs">{{ $u->code_unique_acces }}</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $u->derniere_connexion_at?->diffForHumans() ?? 'jamais' }}</td>
                            <td class="px-5 py-3">@if($u->gardeEnCours())<x-badge color="emerald" size="xs" dot>En garde</x-badge>@elseif($u->actif)<x-badge color="sky" size="xs">Actif</x-badge>@else<x-badge color="slate" size="xs">Désactivé</x-badge>@endif</td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-2 text-xs">
                                    <button type="button" @click="edit = !edit" class="font-semibold text-brand-600 hover:underline">Modifier</button>
                                    @if($u->id !== auth()->id())
                                        <form method="POST" action="{{ route('admin.personnel.reinitialiser', $u) }}" onsubmit="return confirm('Régénérer le code d\'accès et le mot de passe de {{ $u->name }} ?')">@csrf<button class="font-semibold text-amber-600 hover:underline">Réinitialiser</button></form>
                                        <form method="POST" action="{{ route('admin.personnel.toggle', $u) }}">@csrf<button class="font-semibold {{ $u->actif ? 'text-rose-600' : 'text-emerald-600' }} hover:underline">{{ $u->actif ? 'Désactiver' : 'Réactiver' }}</button></form>
                                    @endif
                                </div>
                                <form x-show="edit" x-cloak method="POST" action="{{ route('admin.personnel.update', $u) }}" class="mt-3 grid gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-2">
                                    @csrf @method('PATCH')
                                    <input name="name" value="{{ $u->name }}" class="rounded-lg border-slate-300 text-xs" required>
                                    <input name="email" type="email" value="{{ $u->email }}" class="rounded-lg border-slate-300 text-xs" required>
                                    <select name="role" class="rounded-lg border-slate-300 text-xs">@foreach(\App\Enums\Role::staff() as $r)<option value="{{ $r->value }}" @selected($u->roleEnum() === $r)>{{ $r->label() }}</option>@endforeach</select>
                                    <select name="bloc_id" class="rounded-lg border-slate-300 text-xs"><option value="">Aucun bloc</option>@foreach($blocs as $b)<option value="{{ $b->id }}" @selected($u->bloc_id === $b->id)>{{ $b->nom }}</option>@endforeach</select>
                                    <input name="telephone" value="{{ $u->telephone }}" placeholder="Téléphone" class="rounded-lg border-slate-300 text-xs">
                                    <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-bold text-white">Enregistrer</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-8 text-center text-slate-500">Aucun compte.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($personnel->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $personnel->links() }}</div>@endif
    </x-card>

    <x-modal name="nouveau-compte" focusable>
        <form method="POST" action="{{ route('admin.personnel.store') }}" class="p-6 space-y-4" x-data="{ role: '{{ old('role', 'medecin') }}' }">
            @csrf
            <h3 class="text-lg font-bold">Créer un compte professionnel</h3>
            <p class="text-xs text-slate-500">Le code unique d'accès est généré automatiquement. Laissez le mot de passe vide pour en générer un provisoire.</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2"><x-input-label value="Nom complet *" /><x-text-input name="name" class="mt-1 w-full" :value="old('name')" required /></div>
                <div class="sm:col-span-2"><x-input-label value="E-mail professionnel *" /><x-text-input name="email" type="email" class="mt-1 w-full" :value="old('email')" required /></div>
                <div><x-input-label value="Rôle *" /><select name="role" x-model="role" class="mt-1 w-full rounded-md border-slate-300 text-sm" required>@foreach($roles as $r)<option value="{{ $r->value }}">{{ $r->label() }}</option>@endforeach</select></div>
                <div><x-input-label value="Bloc de rattachement" /><select name="bloc_id" class="mt-1 w-full rounded-md border-slate-300 text-sm" :required="role === 'medecin'"><option value="">—</option>@foreach($blocs as $b)<option value="{{ $b->id }}" @selected(old('bloc_id') == $b->id)>{{ $b->nom }}</option>@endforeach</select><p x-show="role === 'medecin'" class="mt-1 text-[11px] text-slate-500">Obligatoire pour un médecin.</p></div>
                <div><x-input-label value="Téléphone" /><x-text-input name="telephone" class="mt-1 w-full" :value="old('telephone')" /></div>
                <div><x-input-label value="Mot de passe (optionnel)" /><x-text-input name="password" type="text" class="mt-1 w-full" placeholder="généré si vide" /></div>
            </div>
            <div class="flex justify-end gap-3"><button type="button" x-on:click="$dispatch('close')" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold">Annuler</button><button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-bold text-white">Créer le compte</button></div>
        </form>
    </x-modal>
</x-app-layout>
