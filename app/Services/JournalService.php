<?php

namespace App\Services;

use App\Models\Dossier;
use App\Models\JournalActivite;
use App\Models\User;

/**
 * Journalisation immuable des événements (Module 7).
 */
class JournalService
{
    public function log(string $action, string $description, ?Dossier $dossier = null, ?User $acteur = null, array $meta = [], ?int $blocId = null): JournalActivite
    {
        $acteur ??= auth()->user();
        $dossier?->loadMissing('patient', 'medecin');

        return JournalActivite::create([
            'bloc_id' => $blocId ?? $dossier?->bloc_id,
            'dossier_id' => $dossier?->id,
            'user_id' => $acteur?->id,
            'action' => $action,
            'description' => mb_strimwidth($description, 0, 2000, '…'),
            'patient_nom' => $dossier?->patient?->name,
            'medecin_nom' => $dossier?->medecin?->name ?? ($acteur?->hasRole('medecin') ? $acteur->name : null),
            'statut_patient' => $dossier?->statut?->value,
            'meta' => $meta ?: null,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
