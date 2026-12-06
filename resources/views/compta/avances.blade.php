<x-app-layout title="Avances sur salaire" header="Avances sur salaire — comptabilité">
    @php $devise = config('gesthos.devise'); $fmt = fn ($n) => number_format((float) $n, 0, ',', ' '); @endphp
    <x-page-header title="Avances sur salaire" subtitle="Demandes transmises au directeur, décisions et versements. Une avance accordée est défalquée automatiquement à la paie du mois de retenue.">
        <a href="{{ route('compta.personnel.index') }}" class="rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-violet-700">+ Nouvelle demande (choisir l'employé)</a>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat label="En attente du directeur" :value="$stats['en_attente']" color="amber" />
        <x-stat label="Accordées à verser" :value="$stats['a_verser']" color="brand" />
        <x-stat label="À retenir sur les prochaines paies" :value="$fmt($stats['a_retenir']).' '.$devise" color="violet" />
    </div>

    <x-card class="mt-6" :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">N°</th><th class="px-5 py-3">Employé</th><th class="px-5 py-3 text-right">Montant</th><th class="px-5 py-3">Retenue sur</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3">Décision</th><th class="px-5 py-3">Versement</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($avances as $a)
                        <tr class="align-top hover:bg-slate-50">
                            <td class="px-5 py-3 font-mono text-xs">{{ $a->numero }}<span class="block text-[11px] text-slate-400">{{ $a->created_at->format('d/m/Y H:i') }}</span></td>
                            <td class="px-5 py-3 font-medium">{{ $a->user->name }}<span class="block text-xs text-slate-500">{{ $a->user->roleLabel() }}</span></td>
                            <td class="whitespace-nowrap px-5 py-3 text-right font-bold tabular-nums">{{ $fmt($a->montant) }}</td>
                            <td class="px-5 py-3 text-xs">{{ $a->moisRetenueLibelle() }}@if($a->bulletin)<span class="block text-slate-400">bulletin {{ $a->bulletin->periode?->libelle() }}</span>@endif</td>
                            <td class="px-5 py-3"><x-badge :color="$a->statutColor()" size="xs" dot>{{ $a->statutLabel() }}</x-badge></td>
                            <td class="px-5 py-3 text-xs text-slate-500">@if($a->decision_at){{ $a->decision_at->format('d/m/Y H:i') }} · {{ $a->decideur?->name }}@if($a->decision_commentaire)<span class="block italic">« {{ $a->decision_commentaire }} »</span>@endif @else — @endif</td>
                            <td class="px-5 py-3 text-xs">
                                @if($a->versee_at)
                                    <span class="text-emerald-700">Versée le {{ $a->versee_at->format('d/m/Y') }}</span><span class="block text-slate-400">{{ $modes[$a->mode_versement] ?? $a->mode_versement }}</span>
                                @elseif(in_array($a->statut, ['approuvee', 'deduite'], true))
                                    <form method="POST" action="{{ route('compta.avances.verser', $a) }}" class="flex items-center gap-1">
                                        @csrf
                                        <select name="mode_versement" class="rounded-lg border-slate-300 py-1 text-xs">@foreach($modes as $k => $v)<option value="{{ $k }}" @selected(($a->user->profilSalarial?->mode_versement ?? 'especes') === $k)>{{ $v }}</option>@endforeach</select>
                                        <button class="rounded-lg bg-slate-900 px-2 py-1.5 text-[11px] font-bold text-white">Marquer versée</button>
                                    </form>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-right"><a href="{{ route('paie.avances.document', $a) }}" target="_blank" class="text-xs font-semibold text-brand-600 hover:underline">Document</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-10 text-center text-slate-500">Aucune demande. Utilisez le bouton « Avance sur salaire » devant l'employé dans « Personnel & salaires ».</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($avances->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $avances->links() }}</div>@endif
    </x-card>
</x-app-layout>
