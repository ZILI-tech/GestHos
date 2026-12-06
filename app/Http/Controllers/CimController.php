<?php

namespace App\Http\Controllers;

use App\Models\CimCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recherche dans le référentiel CIM-11 (autocomplétion du diagnostic).
 */
class CimController extends Controller
{
    public function recherche(Request $request): JsonResponse
    {
        $terme = trim((string) $request->query('q', ''));
        if (mb_strlen($terme) < 2) {
            return response()->json([]);
        }

        $resultats = CimCode::recherche($terme)
            ->ordonnePour($terme)
            ->limit(12)
            ->get(['code', 'libelle', 'chapitre']);

        return response()->json($resultats);
    }
}
