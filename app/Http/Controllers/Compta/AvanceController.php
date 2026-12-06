<?php

namespace App\Http\Controllers\Compta;

use App\Http\Controllers\Controller;
use App\Models\AvanceSalaire;
use App\Models\ProfilSalarial;
use App\Models\User;
use App\Services\PaieService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Avances sur salaire (comptable) : transmission de la demande au Directeur (document généré automatiquement),
 * suivi de la décision et du versement. L'avance accordée est défalquée de la paie du mois de retenue.
 */
class AvanceController extends Controller
{
    public function __construct(protected PaieService $paie) {}

    public function index(): View
    {
        $avances = AvanceSalaire::with('user', 'decideur', 'verseePar', 'bulletin.periode')->latest()->paginate(25);
        $stats = [
            'en_attente' => AvanceSalaire::where('statut', 'en_attente')->count(),
            'a_verser' => AvanceSalaire::whereIn('statut', ['approuvee', 'deduite'])->whereNull('versee_at')->count(),
            'a_retenir' => (float) AvanceSalaire::where('statut', 'approuvee')->sum('montant'),
        ];

        return view('compta.avances', ['avances' => $avances, 'stats' => $stats, 'modes' => ProfilSalarial::MODES_VERSEMENT]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'montant' => ['required', 'numeric', 'min:1'],
            'mois_retenue' => ['required', 'date_format:Y-m'],
            'motif' => ['nullable', 'string', 'max:1000'],
        ]);
        $employe = User::with('profilSalarial')->findOrFail($data['user_id']);

        try {
            $avance = $this->paie->demanderAvance($employe, (float) $data['montant'], $data['motif'] ?? null,
                Carbon::createFromFormat('Y-m-d', $data['mois_retenue'].'-01'), $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['montant' => $e->getMessage()])->withInput();
        }

        return redirect()->route('paie.avances.document', $avance)
            ->with('success', 'Demande '.$avance->numero.' générée et transmise au directeur pour décision.');
    }

    public function verser(Request $request, AvanceSalaire $avance): RedirectResponse
    {
        $data = $request->validate(['mode_versement' => ['required', Rule::in(array_keys(ProfilSalarial::MODES_VERSEMENT))]]);
        try {
            $this->paie->verserAvance($avance, $data['mode_versement'], $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['mode_versement' => $e->getMessage()]);
        }

        return back()->with('success', 'Versement de l\'avance '.$avance->numero.' enregistré.');
    }
}
