<x-app-layout title="Avances sur salaire" header="Avances sur salaire — décision du directeur">
    @php $devise = config('gesthos.devise'); $fmt = fn ($n) => number_format((float) $n, 0, ',', ' '); $plafond = (float) config('gesthos.paie.avance_plafond_conseille', 0.5); @endphp
    <x-page-header title="Avances sur salaire" subtitle="Demandes transmises par le comptable. Une avance accordée est défalquée automatiquement du salaire du mois de retenue." />

    <div class="space-y-4">
        @forelse($enAttente as $a)
            @php $pct = $a->pourcentageSalaire(); $deja = (float) ($encours[$a->user_id] ?? 0); @endphp
            <x-card accent="amber" id="avance-{{ $a->id }}" class="{{ $selection === $a->id ? 'ring-2 ring-amber-400' : '' }}">
                <div class="grid gap-5 lg:grid-cols-3">
                    <div class="lg:col-span-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold text-slate-500">{{ $a->numero }}</span>
                            <x-badge :color="$a->statutColor()" size="xs" dot>{{ $a->statutLabel() }}</x-badge>
                            <span class="text-xs text-slate-400">transmise le {{ $a->created_at->format('d/m/Y à H:i') }} par {{ $a->demandeur?->name ?? '—' }}</span>
                        </div>
                        <h3 class="mt-2 text-lg font-extrabold text-slate-900">{{ $a->user->name }} <span class="text-sm font-semibold text-slate-500">· {{ $a->user->roleLabel() }}</span></h3>
                        <dl class="mt-3 grid gap-3 sm:grid-cols-4">
                            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-[11px] font-bold uppercase text-slate-500">Montant demandé</dt><dd class="text-xl font-extrabold tabular-nums">{{ $fmt($a->montant) }}</dd></div>
                            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-[11px] font-bold uppercase text-slate-500">Salaire de base</dt><dd class="font-bold tabular-nums">{{ $fmt($a->salaire_reference) }}</dd></div>
                            <div class="rounded-xl {{ $pct !== null && $pct > $plafond * 100 ? 'bg-amber-50' : 'bg-slate-50' }} p-3"><dt class="text-[11px] font-bold uppercase text-slate-500">Part du salaire</dt><dd class="font-bold tabular-nums {{ $pct !== null && $pct > $plafond * 100 ? 'text-amber-700' : '' }}">{{ $pct !== null ? $pct.' %' : '—' }}</dd></div>
                            <div class="rounded-xl bg-slate-50 p-3"><dt class="text-[11px] font-bold uppercase text-slate-500">Retenue sur</dt><dd class="font-bold">{{ $a->moisRetenueLibelle() }}</dd></div>
                        </dl>
                        @if($a->motif)<p class="mt-3 text-sm text-slate-700"><span class="font-semibold">Motif :</span> {{ $a->motif }}</p>@endif
                        @if($deja > 0)<p class="mt-2 text-xs font-semibold text-amber-700">Avances déjà accordées non encore retenues : {{ $fmt($deja) }} {{ $devise }}.</p>@endif
                        <a href="{{ route('paie.avances.document', $a) }}" target="_blank" class="mt-3 inline-flex text-sm font-semibold text-brand-600 hover:underline">Ouvrir le document de demande ↗</a>
                    </div>
                    <form method="POST" action="{{ route('admin.avances.decider', $a) }}" class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4">
                        @csrf
                        <p class="text-sm font-bold text-slate-800">Votre décision</p>
                        <textarea name="commentaire" rows="3" class="w-full rounded-lg border-slate-300 text-sm" placeholder="Commentaire (obligatoire en cas de refus)"></textarea>
                        <div class="grid grid-cols-2 gap-2">
                            <button name="decision" value="accorder" class="rounded-xl bg-emerald-600 px-3 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Accorder</button>
                            <button name="decision" value="refuser" class="rounded-xl border border-rose-300 bg-rose-50 px-3 py-2.5 text-sm font-bold text-rose-700 hover:bg-rose-100">Refuser</button>
                        </div>
                    </form>
                </div>
            </x-card>
        @empty
            <x-card><x-empty title="Aucune demande en attente" text="Les demandes d'avance préparées par le comptable apparaîtront ici avec leur document." /></x-card>
        @endforelse
    </div>

    <x-card title="Décisions prises" class="mt-6" :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">N°</th><th class="px-5 py-3">Employé</th><th class="px-5 py-3 text-right">Montant</th><th class="px-5 py-3">Retenue</th><th class="px-5 py-3">Décision</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($traitees as $a)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 font-mono text-xs">{{ $a->numero }}</td>
                            <td class="px-5 py-3 font-medium">{{ $a->user->name }}</td>
                            <td class="px-5 py-3 text-right tabular-nums">{{ $fmt($a->montant) }}</td>
                            <td class="px-5 py-3 text-xs">{{ $a->moisRetenueLibelle() }}</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $a->decision_at?->format('d/m/Y H:i') }} · {{ $a->decideur?->name }}@if($a->decision_commentaire)<span class="block italic">« {{ $a->decision_commentaire }} »</span>@endif</td>
                            <td class="px-5 py-3"><x-badge :color="$a->statutColor()" size="xs">{{ $a->statutLabel() }}</x-badge></td>
                            <td class="px-5 py-3 text-right"><a href="{{ route('paie.avances.document', $a) }}" target="_blank" class="text-xs font-semibold text-brand-600 hover:underline">Document</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-8 text-center text-slate-500">Aucune décision pour l'instant.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($traitees->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $traitees->links() }}</div>@endif
    </x-card>
</x-app-layout>
