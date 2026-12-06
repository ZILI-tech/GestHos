<x-app-layout title="Personnel & salaires" header="Personnel & salaires — grille du directeur (lecture seule)">
    @php $devise = config('gesthos.devise'); $fmt = fn ($n) => number_format((float) $n, 0, ',', ' '); @endphp
    <div x-data="{ emp: { id: null, nom: '', fonction: '', salaire: 0 }, montant: '', fmt(n) { return new Intl.NumberFormat('fr-FR').format(Math.round(n || 0)); } }"
         @avance-employe.window="emp = $event.detail; montant = ''; $dispatch('open-modal', 'avance-salaire')">

        <x-page-header title="Personnel & salaires" subtitle="Grille salariale fixée par le directeur, mise à jour en temps réel. Vous pouvez consulter les salaires et préparer les demandes d'avance.">
            <x-badge color="slate" size="md">🔒 Lecture seule</x-badge>
            <a href="{{ route('compta.paie.index') }}" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-slate-800">Paie mensuelle</a>
        </x-page-header>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat label="Employés" :value="$stats['employes']" color="brand" />
            <x-stat label="Masse salariale de base / mois" :value="$fmt($stats['masse']).' '.$devise" color="emerald" />
            <x-stat label="Salaires non fixés" :value="$stats['sans_salaire']" :color="$stats['sans_salaire'] ? 'amber' : 'slate'" hint="À fixer par le directeur" />
            <x-stat label="Dernière mise à jour du directeur" :value="$stats['derniere_modif']?->updated_at?->format('d/m/Y') ?? '—'" color="violet" :hint="$stats['derniere_modif'] ? $stats['derniere_modif']->updated_at->format('H:i:s').' · '.($stats['derniere_modif']->modifiePar?->name ?? '') : null" />
        </div>

        <div class="mt-6 flex flex-wrap items-center gap-2">
            <a href="{{ route('compta.personnel.index') }}" class="rounded-full border px-3 py-1 text-xs font-semibold {{ ! request('role') ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">Tous</a>
            @foreach($roles as $r)<a href="{{ route('compta.personnel.index', ['role' => $r->value]) }}" class="rounded-full border px-3 py-1 text-xs font-semibold {{ request('role') === $r->value ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">{{ $r->label() }}</a>@endforeach
            <form method="GET" class="ml-auto flex gap-2"><input type="hidden" name="role" value="{{ request('role') }}"><input name="search" value="{{ request('search') }}" placeholder="Rechercher un employé" class="w-56 rounded-lg border-slate-300 text-sm"><button class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-bold text-white">OK</button></form>
        </div>

        <x-card class="mt-4" :padding="false">
            @include('paie._grille', ['modifiable' => false])
        </x-card>

        {{-- Demande d'avance sur salaire : document généré automatiquement et transmis au directeur --}}
        <x-modal name="avance-salaire" focusable maxWidth="lg">
            <form method="POST" action="{{ route('compta.avances.store') }}" class="space-y-4 p-6">
                @csrf
                <input type="hidden" name="user_id" :value="emp.id">
                <div>
                    <h3 class="text-lg font-bold">Avance sur salaire</h3>
                    <p class="text-sm text-slate-600"><span class="font-semibold" x-text="emp.nom"></span> · <span x-text="emp.fonction"></span> · salaire de base <span class="font-semibold" x-text="fmt(emp.salaire)"></span> {{ $devise }}</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <x-input-label value="Montant demandé ({{ $devise }}) *" />
                        <input type="number" name="montant" x-model="montant" min="1" :max="emp.salaire" step="1" required class="mt-1 w-full rounded-lg border-slate-300 text-lg font-bold">
                        <p class="mt-1 text-[11px]" :class="montant > emp.salaire * {{ (float) config('gesthos.paie.avance_plafond_conseille', 0.5) }} ? 'text-amber-700 font-semibold' : 'text-slate-500'">
                            <span x-text="emp.salaire > 0 && montant ? Math.round(montant / emp.salaire * 100) + ' % du salaire de base' : 'Plafond : le salaire de base'"></span>
                        </p>
                    </div>
                    <div>
                        <x-input-label value="Retenue sur la paie de *" />
                        <input type="month" name="mois_retenue" value="{{ $moisRetenue->format('Y-m') }}" min="{{ $moisRetenue->format('Y-m') }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <p class="mt-1 text-[11px] text-slate-500">Défalquée en fin de mois si le directeur l'accorde.</p>
                    </div>
                </div>
                <div>
                    <x-input-label value="Motif de la demande (communiqué par l'employé)" />
                    <textarea name="motif" rows="3" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="ex. Frais de scolarité, urgence familiale…"></textarea>
                </div>
                <p class="rounded-lg bg-violet-50 px-3 py-2 text-xs text-violet-900">Un document de demande d'avance numéroté est généré automatiquement et envoyé au directeur, qui l'accorde ou la refuse.</p>
                <div class="flex justify-end gap-3">
                    <button type="button" x-on:click="$dispatch('close')" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold">Annuler</button>
                    <button class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-bold text-white hover:bg-violet-700">Générer et envoyer au directeur</button>
                </div>
            </form>
        </x-modal>
    </div>
</x-app-layout>
