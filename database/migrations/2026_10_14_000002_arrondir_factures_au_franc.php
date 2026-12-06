<?php

use App\Models\Facture;
use App\Services\FacturationService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Factures ouvertes émises avant l'arrondi au franc : une part d'assurance en pourcentage pouvait laisser des
     * centimes (ex. 45 % de 5 050 F = 2 272,50 F) et donc un reste dû de 0,50 F impossible à régler à la caisse.
     * Chaque facture concernée est ramenée au franc entier (inscrit au journal d'activité « facture.arrondi »).
     */
    public function up(): void
    {
        $service = app(FacturationService::class);

        Facture::whereIn('statut', ['emise', 'partielle'])
            ->with('lignes', 'dossier.patient', 'dossier.medecin')
            ->orderBy('id')
            ->each(fn (Facture $facture) => $service->arrondirAuFranc($facture));
    }

    public function down(): void
    {
        // Correction de données : rien à défaire (les montants d'origine restent lisibles dans le journal).
    }
};
