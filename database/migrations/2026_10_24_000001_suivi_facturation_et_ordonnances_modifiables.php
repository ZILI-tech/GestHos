<?php

use App\Models\Dossier;
use App\Services\FacturationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - dossiers.a_facturer_depuis : de nouveaux actes facturables (médicaments délivrés, examen réalisé, nuitées…) attendent
 *   la caisse. Posé à chaque acte facturable, remis à vide quand la caisse facture.
 * - ordonnances.modifiee_at / modifiee_par : dernière modification de l'ordonnance par le médecin après sa validation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dossiers', function (Blueprint $table) {
            $table->timestamp('a_facturer_depuis')->nullable()->after('closed_at');
        });
        Schema::table('ordonnances', function (Blueprint $table) {
            $table->timestamp('modifiee_at')->nullable()->after('delivree_at');
            $table->foreignId('modifiee_par')->nullable()->after('modifiee_at')->constrained('users')->nullOnDelete();
        });

        // Rattrapage : dossiers déjà facturés (et payés) dont des actes ont été ajoutés depuis — ex. médicaments délivrés
        // après l'encaissement. Ils réapparaissent dans « Dossiers à facturer ».
        try {
            $service = app(FacturationService::class);
            Dossier::whereHas('factures', fn ($q) => $q->where('statut', '!=', 'annulee'))->each(function (Dossier $d) use ($service) {
                if ($service->resteAFacturer($d) !== []) {
                    $d->forceFill(['a_facturer_depuis' => now()])->saveQuietly();
                }
            });
        } catch (Throwable $e) {
            // Sans conséquence sur le schéma : les prochains actes signaleront les dossiers à la caisse.
        }
    }

    public function down(): void
    {
        Schema::table('ordonnances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('modifiee_par');
            $table->dropColumn('modifiee_at');
        });
        Schema::table('dossiers', function (Blueprint $table) {
            $table->dropColumn('a_facturer_depuis');
        });
    }
};
