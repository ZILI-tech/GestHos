<?php

namespace App\Http\Controllers;

use App\Services\SignatureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Apposer une signature tracée à l'écran sur un document ; gérer sa signature mémorisée. */
class SignatureController extends Controller
{
    public function __construct(protected SignatureService $signatures) {}

    public function store(Request $request, string $type, int $id, string $role): RedirectResponse
    {
        $classe = SignatureService::DOCUMENTS[$type] ?? abort(404);
        $document = $classe::findOrFail($id);
        $data = $request->validate([
            'image' => ['nullable', 'string', 'max:'.(int) (SignatureService::TAILLE_MAX * 1.4)],
            'nom' => ['nullable', 'string', 'max:150'],
            'memoriser' => ['nullable', 'boolean'],
            'enregistree' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        // Au secrétariat, un dossier patient ne se signe qu'une fois ouvert avec le code d'accès ou le PIN
        if ($document instanceof \App\Models\Dossier && $user->hasRole('secretaire')
            && ! app(\App\Services\AccesDossierSecretariat::class)->estDeverrouille($document)) {
            return back()->withErrors(['signature_'.$role => 'Ouvrez d\'abord le dossier avec le code d\'accès ou le PIN du patient.']);
        }
        $image = $request->boolean('enregistree') ? $user->signature_image : ($data['image'] ?? null);

        try {
            $this->signatures->signer($document, $role, $user, (string) $image, $data['nom'] ?? null, $request->boolean('memoriser'), $request->ip());
        } catch (RuntimeException $e) {
            return back()->withErrors(['signature_'.$role => $e->getMessage()]);
        }

        return back()->with('success', 'Document signé.');
    }

    public function oublier(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['signature_image' => null, 'signature_enregistree_at' => null])->save();

        return back()->with('success', 'Votre signature mémorisée a été supprimée. Les documents déjà signés ne changent pas.');
    }
}
