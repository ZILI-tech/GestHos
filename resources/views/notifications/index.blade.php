<x-app-layout title="Notifications" header="Notifications">
    <x-page-header title="Notifications" subtitle="Événements qui vous concernent : orientations, ordonnances, résultats, dossiers à traiter.">
        @if(auth()->user()->unreadNotifications()->count())
            <form method="POST" action="{{ route('notifications.tout-lire') }}">@csrf<button class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Tout marquer comme lu</button></form>
        @endif
    </x-page-header>
    <x-card :padding="false">
        @php $niveaux = ['info' => 'sky', 'success' => 'emerald', 'warning' => 'amber', 'danger' => 'red']; @endphp
        <ul class="divide-y divide-slate-100">
            @forelse($notifications as $n)
                <li class="flex items-start gap-4 px-5 py-4 {{ $n->read_at ? 'opacity-70' : 'bg-brand-50/30' }}">
                    <span class="mt-1.5 h-2.5 w-2.5 flex-shrink-0 rounded-full bg-{{ $niveaux[$n->data['niveau'] ?? 'info'] }}-500"></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-slate-800">{{ $n->data['titre'] ?? 'Notification' }}</p>
                        <p class="text-sm text-slate-600">{{ $n->data['message'] ?? '' }}</p>
                        <p class="mt-1 text-xs text-slate-400">{{ $n->created_at->diffForHumans() }} · {{ $n->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <form method="POST" action="{{ route('notifications.lire', $n->id) }}">@csrf
                        <button class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">{{ ($n->data['url'] ?? null) ? 'Ouvrir' : 'Marquer lu' }}</button>
                    </form>
                </li>
            @empty
                <li class="px-5 py-10 text-center text-sm text-slate-500">Aucune notification.</li>
            @endforelse
        </ul>
        @if($notifications->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $notifications->links() }}</div>@endif
    </x-card>
</x-app-layout>
