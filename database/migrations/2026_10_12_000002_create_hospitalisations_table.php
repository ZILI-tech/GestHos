<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Séjours d'hospitalisation : chaque occupation de lit est conservée (entrée, sortie, tarif de la nuitée),
     * pour que les nuitées restent facturables même après la libération du lit.
     */
    public function up(): void
    {
        Schema::create('hospitalisations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->foreignId('lit_id')->nullable()->constrained('lits')->nullOnDelete();
            $table->foreignId('bloc_id')->nullable()->constrained('blocs')->nullOnDelete();
            $table->string('lit_numero', 20);
            // Défaut explicite : sans lui, MySQL 5.7 / MariaDB < 10.10 (explicit_defaults_for_timestamp=OFF)
            // ajouteraient ON UPDATE CURRENT_TIMESTAMP et la date d'entrée changerait à la sortie du patient.
            $table->timestamp('debut_at')->useCurrent();
            $table->timestamp('fin_at')->nullable();
            $table->decimal('tarif_nuitee', 12, 2);
            $table->timestamps();
            $table->index(['dossier_id', 'fin_at']);
        });

        // Reprise des lits actuellement occupés : ouverture du séjour en cours.
        $tarif = (int) config('gesthos.tarif_nuitee', 15000);
        $lits = DB::table('lits')->whereNotNull('dossier_id')->whereNotNull('occupe_depuis')->get();
        foreach ($lits as $lit) {
            DB::table('hospitalisations')->insert([
                'dossier_id' => $lit->dossier_id,
                'lit_id' => $lit->id,
                'bloc_id' => $lit->bloc_id,
                'lit_numero' => $lit->numero,
                'debut_at' => $lit->occupe_depuis,
                'fin_at' => null,
                'tarif_nuitee' => $tarif,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hospitalisations');
    }
};
