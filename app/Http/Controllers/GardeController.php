<?php

namespace App\Http\Controllers;

use App\Services\JournalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Pointage de garde : arrivée / départ du personnel (Module 8 — suivi du personnel).
 */
class GardeController extends Controller
{
    public function __construct(protected JournalService $journal) {}

    public function pointer(Request $request): RedirectResponse
    {
        $user = $request->user();
        $garde = $user->gardeEnCours();

        if ($garde) {
            $data = $request->validate(['taches' => ['nullable', 'string', 'max:2000']]);
            $garde->update(['depart_at' => now(), 'taches' => $data['taches'] ?? $garde->taches]);
            $this->journal->log('garde.depart', $user->name.' a terminé sa garde ('.$garde->dureeHumaine().')', null, $user, [], $user->bloc_id);

            $minimum = (int) config('gesthos.garde_heures_minimum', 0);
            $jour = $user->gardes()->whereDate('arrivee_at', $garde->arrivee_at->toDateString())->whereNotNull('depart_at')->get()->sum(fn ($g) => $g->dureeMinutes());
            $info = $minimum > 0
                ? ($jour >= $minimum * 60
                    ? ' Cette journée compte comme une garde payée (minimum '.$minimum.' h atteint).'
                    : ' Attention : '.intdiv($jour, 60).'h'.str_pad((string) ($jour % 60), 2, '0', STR_PAD_LEFT).' pointées ce jour, il faut au moins '.$minimum.' h pour qu\'une garde soit payée.')
                : '';

            return back()->with('success', 'Fin de garde enregistrée ('.$garde->dureeHumaine().').'.$info);
        }

        $user->gardes()->create(['bloc_id' => $user->bloc_id, 'arrivee_at' => now()]);
        $this->journal->log('garde.arrivee', $user->name.' a pris sa garde', null, $user, [], $user->bloc_id);

        return back()->with('success', 'Prise de garde enregistrée. Bonne garde !');
    }
}
