<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - dossiers.rdv_rappel_jour_at / rdv_rappel_heure_at : rappels du rendez-vous déjà envoyés (le jour J, puis 1 h avant) ;
 *   remis à vide quand le médecin change la date du rendez-vous.
 * - observations_medicales : observations cliniques et diagnostics datés (suivi au fil des consultations).
 *   Les observations déjà saisies sur les dossiers deviennent la première entrée datée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dossiers', function (Blueprint $table) {
            $table->timestamp('rdv_rappel_jour_at')->nullable()->after('prochain_rdv');
            $table->timestamp('rdv_rappel_heure_at')->nullable()->after('rdv_rappel_jour_at');
        });

        Schema::create('observations_medicales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medecin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('date_observation');
            $table->text('observations')->nullable();
            $table->text('diagnostic')->nullable();
            $table->string('code_cim', 20)->nullable();
            $table->string('libelle_cim')->nullable();
            $table->timestamps();
            $table->index(['dossier_id', 'date_observation']);
        });

        $now = now();
        DB::table('dossiers')->where(fn ($q) => $q->whereNotNull('observations')->where('observations', '!=', '')
            ->orWhere(fn ($q) => $q->whereNotNull('diagnostic')->where('diagnostic', '!=', '')))
            ->orderBy('id')->each(function ($d) use ($now) {
                DB::table('observations_medicales')->insert([
                    'dossier_id' => $d->id, 'medecin_id' => $d->medecin_id,
                    'date_observation' => $d->taken_at ?? $d->statut_medical_at ?? $d->created_at ?? $now,
                    'observations' => $d->observations, 'diagnostic' => $d->diagnostic, 'code_cim' => $d->code_cim, 'libelle_cim' => $d->libelle_cim,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('observations_medicales');
        Schema::table('dossiers', function (Blueprint $table) {
            $table->dropColumn(['rdv_rappel_jour_at', 'rdv_rappel_heure_at']);
        });
    }
};
