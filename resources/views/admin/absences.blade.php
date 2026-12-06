<x-app-layout title="Congés & permissions" header="Congés & permissions — décision du directeur">
    <x-page-header title="Congés & permissions" subtitle="Les employés vous envoient directement leurs demandes. Les permissions urgentes (aujourd'hui ou demain) sont en rouge, en tête de page." />

    @if($urgentes->isNotEmpty())
        <div class="mb-4 flex items-center gap-3 rounded-2xl border-2 border-red-400 bg-red-600 px-5 py-3 text-white shadow-lg">
            <span class="relative flex h-3 w-3"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-white opacity-75"></span><span class="relative inline-flex h-3 w-3 rounded-full bg-white"></span></span>
            <p class="text-sm font-bold">{{ $urgentes->count() }} demande(s) de permission urgente(s) à traiter immédiatement.</p>
        </div>
    @endif

    <div class="space-y-4">
        @foreach($urgentes->concat($normales) as $d)
            @php $conflit = $conflits[$d->id] ?? collect(); @endphp
            <section id="demande-{{ $d->id }}" class="rounded-2xl border bg-white shadow-card {{ $d->urgente ? 'border-red-300 border-l-8 border-l-red-600 ring-1 ring-red-200' : 'border-slate-200 border-t-4 border-t-amber-500' }} {{ $selection === $d->id ? 'ring-2 ring-brand-400' : '' }}">
                <div class="grid gap-5 p-5 lg:grid-cols-3">
                    <div class="lg:col-span-2">
                        <div class="flex flex-wrap items-center gap-2">
                            @if($d->urgente)<span class="rounded-full bg-red-600 px-2.5 py-0.5 text-[11px] font-extrabold uppercase tracking-wide text-white">Urgent · {{ $d->echeanceLibelle() }}</span>@endif
                            <span class="font-mono text-xs font-bold text-slate-500">{{ $d->numero }}</span>
                            <x-badge :color="$d->type === 'conge' ? 'teal' : 'violet'" size="xs">{{ $d->typeLabel() }}</x-badge>
                            <span class="text-xs text-slate-400">envoyée le {{ $d->created_at->format('d/m/Y à H:i') }}</span>
                        </div>
                        <h3 class="mt-2 text-lg font-extrabold text-slate-900">{{ $d->user->name }} <span class="text-sm font-semibold text-slate-500">· {{ $d->user->roleLabel() }}@if($d->user->bloc) · {{ $d->user->bloc->nom }}@endif</span></h3>
                        <dl class="mt-3 grid gap-3 sm:grid-cols-3">
                            <div class="rounded-xl {{ $d->urgente ? 'bg-red-50' : 'bg-slate-50' }} p-3"><dt class="text-[11px] font-bold uppercase text-slate-500">Période</dt><dd class="font-bold {{ $d->urgente ? 'text-red-800' : 'text-slate-900' }}">{{ ucfirst($d->periodeLibelle()) }}</dd></div>
                            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-[11px] font-bold uppercase text-slate-500">Durée</dt><dd class="font-bold">{{ $d->dureeLibelle() }}</dd></div>
                            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-[11px] font-bold uppercase text-slate-500">Nature</dt><dd class="font-semibold">{{ $d->natureLabel() }}</dd></div>
                        </dl>
                        <p class="mt-3 text-sm text-slate-700"><span class="font-semibold">Motif :</span> {{ $d->motif }}</p>
                        <p class="mt-1 text-xs text-slate-500">Remplaçant : {{ $d->interim ?: 'non précisé' }}@if($d->contact) · joignable au {{ $d->contact }}@endif</p>
                        @if($conflit->isNotEmpty())
                            <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">Déjà absents sur cette période ({{ $d->user->roleLabel() }}@if($d->user->bloc), {{ $d->user->bloc->nom }}@endif) : {{ $conflit->map(fn ($c) => $c->user->name.' ('.$c->periodeLibelle().')')->implode(', ') }}.</p>
                        @else
                            <p class="mt-2 text-xs text-emerald-700">Aucun collègue de même fonction{{ $d->user->bloc ? ' dans ce service' : '' }} n'est absent sur cette période.</p>
                        @endif
                        <a href="{{ route('absences.document', $d) }}" target="_blank" class="mt-3 inline-flex text-sm font-semibold text-brand-600 hover:underline">Ouvrir le document de demande ↗</a>
                    </div>
                    <form method="POST" action="{{ route('admin.absences.decider', $d) }}" class="space-y-3 rounded-2xl border {{ $d->urgente ? 'border-red-200 bg-red-50/40' : 'border-slate-200 bg-white' }} p-4">
                        @csrf
                        <p class="text-sm font-bold text-slate-800">Votre décision</p>
                        <textarea name="commentaire" rows="3" class="w-full rounded-lg border-slate-300 text-sm" placeholder="Commentaire (obligatoire en cas de refus)"></textarea>
                        <div class="grid grid-cols-2 gap-2">
                            <button name="decision" value="accorder" class="rounded-xl bg-emerald-600 px-3 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Accorder</button>
                            <button name="decision" value="refuser" class="rounded-xl border border-rose-300 bg-rose-50 px-3 py-2.5 text-sm font-bold text-rose-700 hover:bg-rose-100">Refuser</button>
                        </div>
                    </form>
                </div>
            </section>
        @endforeach
        @if($urgentes->isEmpty() && $normales->isEmpty())
            <x-card><x-empty title="Aucune demande en attente" text="Les demandes de congé et de permission envoyées par le personnel apparaîtront ici. Une permission urgente arrive avec une alerte rouge et un signal sonore." /></x-card>
        @endif
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <x-card title="Absents aujourd'hui et dans les 15 jours" subtitle="Absences accordées" :padding="false">
            <ul class="divide-y divide-slate-100">
                @forelse($absents as $a)
                    <li class="px-5 py-3 text-sm">
                        <p class="font-semibold text-slate-900">{{ $a->user->name }} <span class="text-xs font-normal text-slate-500">· {{ $a->user->roleLabel() }}@if($a->user->bloc) · {{ $a->user->bloc->nom }}@endif</span></p>
                        <p class="text-xs text-slate-500">{{ $a->natureLabel() }} · {{ $a->periodeLibelle() }}@if($a->date_debut->lte(today()) && $a->date_fin->gte(today())) <x-badge color="teal" size="xs">absent aujourd'hui</x-badge>@endif</p>
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-sm text-slate-500">Personne n'est absent dans les 15 prochains jours.</li>
                @endforelse
            </ul>
        </x-card>

        <x-card title="Décisions et demandes annulées" :padding="false" class="xl:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">N°</th><th class="px-5 py-3">Employé</th><th class="px-5 py-3">Demande</th><th class="px-5 py-3">Décision</th><th class="px-5 py-3"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($traitees as $d)
                            <tr class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-mono text-xs">{{ $d->numero }}</td>
                                <td class="px-5 py-3 font-medium">{{ $d->user->name }}</td>
                                <td class="px-5 py-3 text-xs">{{ $d->natureLabel() }}<span class="block text-slate-500">{{ $d->periodeLibelle() }} · {{ $d->dureeLibelle() }}</span></td>
                                <td class="px-5 py-3 text-xs"><x-badge :color="$d->statutColor()" size="xs">{{ $d->statutLabel() }}</x-badge>
                                    <span class="block text-slate-500">{{ ($d->decision_at ?? $d->annulee_at)?->format('d/m/Y H:i') }}@if($d->decideur) · {{ $d->decideur->name }}@endif</span>
                                    @if($d->decision_commentaire)<span class="block italic text-slate-500">« {{ $d->decision_commentaire }} »</span>@endif</td>
                                <td class="px-5 py-3 text-right"><a href="{{ route('absences.document', $d) }}" target="_blank" class="text-xs font-semibold text-brand-600 hover:underline">Document</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-8 text-center text-slate-500">Aucune décision pour l'instant.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($traitees->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $traitees->links() }}</div>@endif
        </x-card>
    </div>
</x-app-layout>
