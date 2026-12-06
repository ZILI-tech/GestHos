<x-app-layout title="Mon compte" header="Mon compte & mot de passe">
    <x-page-header title="Mon compte" subtitle="Informations de connexion et sécurité de votre compte." />
    <div class="mx-auto max-w-3xl space-y-6">
        <x-card title="Informations du compte">
            @include('profile.partials.update-profile-information-form')
        </x-card>
        <x-card title="Mot de passe">
            @include('profile.partials.update-password-form')
        </x-card>
        @if(auth()->user()->isStaff())
            <x-card title="Ma signature mémorisée" subtitle="Cochez « Mémoriser » en signant un document pour la réutiliser ensuite en un clic.">
                @if(auth()->user()->signature_image)
                    <div class="flex flex-wrap items-center gap-6">
                        <img src="{{ auth()->user()->signature_image }}" alt="Ma signature" class="h-20 max-w-xs rounded-lg border border-slate-200 bg-white object-contain p-2">
                        <div class="text-sm text-slate-600">
                            <p>Mémorisée le {{ auth()->user()->signature_enregistree_at?->format('d/m/Y à H:i') }}.</p>
                            <form method="POST" action="{{ route('signatures.oublier') }}" class="mt-2" onsubmit="return confirm('Supprimer votre signature mémorisée ?')">@csrf @method('DELETE')
                                <button class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50">Supprimer</button>
                            </form>
                        </div>
                    </div>
                @else
                    <p class="text-sm text-slate-500">Aucune signature mémorisée.</p>
                @endif
            </x-card>
        @endif
        @if(auth()->user()->isPatient())
            <x-card title="Supprimer mon compte" accent="red">
                @include('profile.partials.delete-user-form')
            </x-card>
        @endif
    </div>
</x-app-layout>
