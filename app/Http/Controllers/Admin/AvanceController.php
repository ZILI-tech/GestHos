<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AvanceSalaire;
use App\Services\PaieService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Avances sur salaire (Super Admin) : étude de la demande transmise par le comptable, accord ou refus.
 */
class AvanceController extends Controller
{
    public function __construct(protected PaieService $paie) {}

    public function index(Request $request): View
    {
        $enAttente = AvanceSalaire::with('user.profilSalarial', 'demandeur')->where('statut', 'en_attente')->oldest()->get();
        $traitees = AvanceSalaire::with('user', 'decideur')->where('statut', '!=', 'en_attente')->latest('decision_at')->paginate(20);
        // Avances déjà accordées et non encore retenues, par employé (pour éclairer la décision)
        $encours = AvanceSalaire::whereIn('user_id', $enAttente->pluck('user_id'))->where('statut', 'approuvee')
            ->selectRaw('user_id, SUM(montant) as total')->groupBy('user_id')->pluck('total', 'user_id');

        return view('admin.avances', ['enAttente' => $enAttente, 'traitees' => $traitees, 'encours' => $encours, 'selection' => (int) $request->input('avance')]);
    }

    public function decider(Request $request, AvanceSalaire $avance): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accorder,refuser'],
            'commentaire' => ['nullable', 'string', 'max:1000', 'required_if:decision,refuser'],
        ], ['commentaire.required_if' => 'Indiquez le motif du refus.']);

        try {
            $this->paie->deciderAvance($avance, $data['decision'] === 'accorder', $data['commentaire'] ?? null, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['decision' => $e->getMessage()]);
        }

        return back()->with('success', 'Avance '.$avance->numero.' '.($data['decision'] === 'accorder' ? 'accordée : elle sera défalquée du salaire '.$avance->fresh()->moisRetenueDe().'.' : 'refusée.'));
    }
}
