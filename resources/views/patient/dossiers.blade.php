<x-app-layout title="Mes dossiers" header="Mes dossiers">
    <x-page-header title="Historique de mes dossiers" subtitle="Chaque venue à l'hôpital correspond à un dossier avec son code d'accès." />
    <x-card :padding="false">
        @if($dossiers->isEmpty())
            <div class="p-5"><x-empty title="Aucun dossier pour le moment" text="Déclarez vos symptômes avant votre venue : un dossier et un code d'accès sont créés pour vous." /></div>
        @else
            {{-- Téléphone : une carte par dossier (le tableau déborderait de l'écran) --}}
            <ul class="divide-y divide-slate-100 sm:hidden">
                @foreach($dossiers as $d)
                    <li>
                        <a href="{{ route('patient.dossiers.show', $d) }}" class="block px-4 py-3 active:bg-slate-50">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-mono text-sm font-bold text-slate-900">{{ $d->code_acces }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">{{ $d->created_at->format('d/m/Y à H:i') }}</p>
                                </div>
                                <x-badge :color="$d->statut->color()" size="xs">{{ $d->statut->label() }}</x-badge>
                            </div>
                            <p class="mt-1.5 text-xs text-slate-600">{{ $d->bloc?->nom ?? 'Bloc non attribué' }}@if($d->medecin) · Dr {{ $d->medecin->name }}@endif</p>
                            <p class="mt-1 text-xs font-semibold text-brand-600">Consulter le dossier →</p>
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="hidden overflow-x-auto sm:block">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500">
                        <tr><th class="px-5 py-3">Code</th><th class="px-5 py-3">Date</th><th class="px-5 py-3">Bloc</th><th class="px-5 py-3">Médecin</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3"></th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($dossiers as $d)
                            <tr class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-mono font-semibold">{{ $d->code_acces }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $d->created_at->format('d/m/Y H:i') }}</td>
                                <td class="px-5 py-3">{{ $d->bloc?->nom ?? '—' }}</td>
                                <td class="px-5 py-3">{{ $d->medecin ? 'Dr '.$d->medecin->name : '—' }}</td>
                                <td class="px-5 py-3"><x-badge :color="$d->statut->color()">{{ $d->statut->label() }}</x-badge></td>
                                <td class="px-5 py-3 text-right"><a href="{{ route('patient.dossiers.show', $d) }}" class="font-semibold text-brand-600 hover:underline">Consulter</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if($dossiers->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $dossiers->links() }}</div>@endif
    </x-card>
</x-app-layout>
